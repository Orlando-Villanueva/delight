<?php

namespace App\Console\Commands;

use App\Console\CommandOutput;
use App\Models\Announcement;
use App\Services\AnnouncementDeliveryStatusService;
use App\Services\AnnouncementEmailDeliveryService;
use App\Services\AnnualRecapService;
use App\Services\AutomatedEmailCapacityService;
use App\Services\OperationalFailureReporter;
use App\Services\RecapEmailCampaign;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class RecapEmail extends Command
{
    private const string TIMEZONE = 'America/Toronto';

    protected $signature = 'recap:email-2026
        {action=preview : preview, authorize, process, or status}
        {--credits= : Recently observed remaining Brevo credits for the preview}
        {--from= : Approved Toronto delivery start, as YYYY-MM-DD HH:MM}
        {--live-recap-verified : Confirm the live 2026 recap was verified in English and French}
        {--until= : Approved Toronto delivery deadline, as YYYY-MM-DD HH:MM}
        {--reviewed= : Copy digest from the reviewed preview, required for authorization}
        {--yes : Confirm authorization or one processing run}
        {--json : Return machine-readable JSON}';

    protected $description = 'Review or manually process the bilingual 2026 recap email campaign';

    public function handle(
        RecapEmailCampaign $campaign,
        AnnouncementEmailDeliveryService $delivery,
        AnnouncementDeliveryStatusService $status,
        AutomatedEmailCapacityService $capacity,
        AnnualRecapService $recap,
        CommandOutput $output,
    ): int {
        try {
            $result = match ($this->argument('action')) {
                'preview' => $this->preview($campaign, $capacity, $recap),
                'authorize' => $this->authorize($campaign, $recap),
                'process' => $this->process($campaign, $delivery, $recap),
                'status' => $this->status($campaign, $status),
                default => throw ValidationException::withMessages(['action' => ['Choose preview, authorize, process, or status.']]),
            };
        } catch (ValidationException $exception) {
            return $output->renderFailure($this, $exception->errors());
        }

        $output->renderSummary($this, $result);

        return self::SUCCESS;
    }

    private function preview(RecapEmailCampaign $campaign, AutomatedEmailCapacityService $capacity, AnnualRecapService $recap): array
    {
        $credits = $this->option('credits');
        if ($credits !== null && filter_var($credits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
            throw ValidationException::withMessages(['credits' => ['Supply a non-negative integer of remaining Brevo credits.']]);
        }

        $summary = $campaign->preview(now());
        $remaining = $credits === null ? null : $capacity->estimateRemainingFromProviderCredits((int) $credits);
        $deadline = $this->windowTime('until');

        return [
            'result' => 'preview',
            ...$summary,
            'recap_registered' => $this->recapRegistered($recap),
            'proposed_start' => $this->windowTime('from')?->toIso8601String(),
            'proposed_deadline' => $deadline?->toIso8601String(),
            'batch_limit' => AnnouncementEmailDeliveryService::MAX_DELIVERIES_PER_RUN,
            'minimum_processing_runs' => (int) ceil($summary['eligible_total'] / AnnouncementEmailDeliveryService::MAX_DELIVERIES_PER_RUN),
            'remaining_shared_rolling_allowance' => $capacity->remainingRollingAllowance(),
            'estimated_immediate_capacity' => $remaining,
            'fits_observed_capacity' => $remaining === null ? null : $summary['eligible_total'] <= $remaining,
            'estimated_overflow' => $remaining === null ? null : max(0, $summary['eligible_total'] - $remaining),
            'capacity_note' => 'Estimate uses supplied credits. Other mail and retries compete for capacity. No future reset is assumed.',
            'overflow_note' => 'Deferred recipients remain pending for a later manual run within the approved window. The next run after the deadline records unsent recipients as skipped.',
        ];
    }

    private function authorize(RecapEmailCampaign $campaign, AnnualRecapService $recap): array
    {
        $this->requireConfirmation('Confirm the reviewed copy and approved delivery window with --yes.');

        $start = $this->windowTime('from');
        $deadline = $this->windowTime('until');
        if ($start === null || $deadline === null || $deadline->lte($start) || $deadline->lte(now())) {
            throw ValidationException::withMessages(['window' => ['Supply an approved start and a future deadline later than the start.']]);
        }

        if (! $this->option('live-recap-verified')) {
            throw ValidationException::withMessages(['recap' => ['Verify the live 2026 recap in English and French before confirming with --live-recap-verified.']]);
        }

        $this->requireRecap($recap);
        $record = $campaign->authorize(
            now(),
            $start->setTimezone(config('app.timezone')),
            $deadline->setTimezone(config('app.timezone')),
            (string) $this->option('reviewed'),
        );

        return [
            'result' => $record->wasRecentlyCreated ? 'authorized' : 'already_authorized',
            'audience_cutoff' => $record->email_broadcast_authorized_at->toIso8601String(),
            'window_start' => $record->starts_at->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'deadline' => $record->ends_at->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'recipients' => $record->emailDeliveries()->count(),
        ];
    }

    private function status(RecapEmailCampaign $campaign, AnnouncementDeliveryStatusService $status): array
    {
        $record = $this->requireCampaign($campaign);

        return [
            'result' => 'status',
            'audience_cutoff' => $record->email_broadcast_authorized_at->toIso8601String(),
            'window_start' => $record->starts_at->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'deadline' => $record->ends_at->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            ...Arr::except($status->summarize($record), 'active'),
        ];
    }

    private function process(RecapEmailCampaign $campaign, AnnouncementEmailDeliveryService $delivery, AnnualRecapService $recap): array
    {
        $this->requireConfirmation('Confirm one recap campaign processing run with --yes.');
        $record = $this->requireCampaign($campaign);

        if ($record->starts_at?->lte(now()) !== true || $record->ends_at === null) {
            throw ValidationException::withMessages(['window' => ['The approved recap email delivery window has not opened.']]);
        }

        if ($record->ends_at->isFuture()) {
            $this->requireRecap($recap);
        }

        $lock = Cache::lock(AnnouncementEmailDeliveryService::PROCESSING_LOCK, 1200);
        if (! $lock->get()) {
            return ['result' => 'processing_already_running'];
        }

        try {
            $summary = $delivery->processDueBroadcasts($record);

            if ($summary['failed'] > 0) {
                app(OperationalFailureReporter::class)->reportAnnouncementEmailTerminalFailure();
            }

            if ($summary['uncertain'] > 0) {
                app(OperationalFailureReporter::class)->reportAnnouncementEmailUncertainOutcome();
            }

            return ['result' => 'processed', ...$summary];
        } finally {
            $lock->release();
        }
    }

    private function requireConfirmation(string $message): void
    {
        if (! $this->option('yes')) {
            throw ValidationException::withMessages(['confirmation' => [$message]]);
        }
    }

    private function requireCampaign(RecapEmailCampaign $campaign): Announcement
    {
        return $campaign->find() ?? throw ValidationException::withMessages(['campaign' => ['Authorize the recap campaign first.']]);
    }

    private function requireRecap(AnnualRecapService $recap): void
    {
        if (! $this->recapRegistered($recap)) {
            throw ValidationException::withMessages(['recap' => ['This release must register the 2026 recap before processing email.']]);
        }
    }

    private function recapRegistered(AnnualRecapService $recap): bool
    {
        $state = $recap->getDashboardCardState(Carbon::parse('2026-12-22 12:00', 'America/Toronto'));

        return $state['year'] === RecapEmailCampaign::YEAR && $state['show'];
    }

    private function windowTime(string $option): ?CarbonImmutable
    {
        $input = $this->option($option);
        if ($input === null) {
            return null;
        }

        if (CarbonImmutable::canBeCreatedFromFormat($input, 'Y-m-d H:i')) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d H:i', $input, self::TIMEZONE);
            if ($date && $date->format('Y-m-d H:i') === $input) {
                return $date;
            }
        }

        throw ValidationException::withMessages([$option => ['Use YYYY-MM-DD HH:MM in Toronto time.']]);
    }
}

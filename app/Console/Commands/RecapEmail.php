<?php

namespace App\Console\Commands;

use App\Console\CommandOutput;
use App\Models\Announcement;
use App\Services\AnnouncementEmailDeliveryService;
use App\Services\AnnualRecapService;
use App\Services\AutomatedEmailCapacityService;
use App\Services\OperationalFailureReporter;
use App\Services\RecapEmailCampaign;
use App\Services\RecapEmailSchedule;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RecapEmail extends Command
{
    private const int RUN_BUDGET_SECONDS = 120;

    protected $signature = 'recap:email-2026
        {action=preview : preview, authorize, process, scheduled, or status}
        {--scheduled : Use unattended processing and the planned Toronto window by default}
        {--credits= : Recently observed remaining Brevo credits for the preview}
        {--from= : Approved Toronto delivery start, as YYYY-MM-DD HH:MM}
        {--live-recap-verified : Confirm the live 2026 recap was verified in English and French}
        {--until= : Approved Toronto delivery deadline, as YYYY-MM-DD HH:MM}
        {--reviewed= : Copy digest from the reviewed preview, required for authorization}
        {--yes : Confirm authorization or one processing run}
        {--json : Return machine-readable JSON}';

    protected $description = 'Review or process the bilingual 2026 recap email campaign';

    public function handle(
        RecapEmailCampaign $campaign,
        AnnouncementEmailDeliveryService $delivery,
        RecapEmailSchedule $schedule,
        AutomatedEmailCapacityService $capacity,
        AnnualRecapService $recap,
        CommandOutput $output,
    ): int {
        try {
            $result = match ($this->argument('action')) {
                'preview' => $this->preview($campaign, $capacity, $recap),
                'authorize' => $this->authorize($campaign, $recap),
                'process' => $this->process($campaign, $delivery, $recap),
                'scheduled' => $this->process($campaign, $delivery, $recap, $schedule),
                'status' => $this->status($schedule),
                default => throw ValidationException::withMessages(['action' => ['Choose preview, authorize, process, scheduled, or status.']]),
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
            'minimum_batches' => (int) ceil($summary['eligible_total'] / AnnouncementEmailDeliveryService::MAX_DELIVERIES_PER_RUN),
            'remaining_shared_rolling_allowance' => $capacity->remainingRollingAllowance(),
            'estimated_immediate_capacity' => $remaining,
            'fits_observed_capacity' => $remaining === null ? null : $summary['eligible_total'] <= $remaining,
            'estimated_overflow' => $remaining === null ? null : max(0, $summary['eligible_total'] - $remaining),
            'capacity_note' => 'Estimate uses supplied credits. Other mail and retries compete for capacity. No future reset is assumed.',
            'overflow_note' => 'Deferred recipients remain pending for a later run within the approved window. The next run after the deadline records unsent recipients as skipped.',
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

        $scheduled = (bool) $this->option('scheduled');
        if ($scheduled && $deadline->gt(RecapEmailSchedule::cutoff()->subHour())) {
            throw ValidationException::withMessages(['window' => ['The deadline must allow an hourly reconciliation run before the scheduler cutoff.']]);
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
            $scheduled,
        );

        return [
            'result' => $record->wasRecentlyCreated ? 'authorized' : 'already_authorized',
            'audience_cutoff' => $record->email_broadcast_authorized_at->toIso8601String(),
            'window_start' => $record->starts_at->copy()->setTimezone(RecapEmailCampaign::TIMEZONE)->toIso8601String(),
            'deadline' => $record->ends_at->copy()->setTimezone(RecapEmailCampaign::TIMEZONE)->toIso8601String(),
            'recipients' => $record->emailDeliveries()->count(),
            'scheduled_processing' => $record->recap_email_scheduled,
        ];
    }

    private function status(RecapEmailSchedule $schedule): array
    {
        $status = $schedule->status();
        if ($status === null) {
            throw ValidationException::withMessages(['campaign' => ['Authorize the recap campaign first.']]);
        }

        unset($status['active']);

        return ['result' => 'status', ...$status];
    }

    private function process(
        RecapEmailCampaign $campaign,
        AnnouncementEmailDeliveryService $delivery,
        AnnualRecapService $recap,
        ?RecapEmailSchedule $schedule = null,
    ): array {
        if ($schedule === null) {
            $this->requireConfirmation('Confirm one recap campaign processing run with --yes.');
        }

        $lock = Cache::lock(AnnouncementEmailDeliveryService::PROCESSING_LOCK, 1200);
        if (! $lock->get()) {
            return ['result' => 'processing_already_running'];
        }

        try {
            $record = $schedule === null ? $this->requireCampaign($campaign) : $schedule->dueCampaign();
            if ($record === null) {
                return ['result' => 'nothing_due'];
            }

            if ($record->starts_at?->lte(now()) !== true || $record->ends_at === null) {
                throw ValidationException::withMessages(['window' => ['The approved recap email delivery window has not opened.']]);
            }

            $record->forceFill(['recap_email_last_run_at' => now()])->save();
            if ($record->ends_at->isFuture() && ! $this->recapRegistered($recap)) {
                $reason = 'This release must register the 2026 recap before processing email.';
                $this->recordWait($record, $reason);
                Log::warning('2026 recap email preflight failed.', ['reason' => $reason]);
                app(OperationalFailureReporter::class)->reportRecapEmailPreflightFailure();
                throw ValidationException::withMessages(['recap' => [$reason]]);
            }

            $runUntil = $schedule === null ? null : now()->addSeconds(self::RUN_BUDGET_SECONDS);
            $totals = [];
            do {
                $batch = $delivery->processDueBroadcasts($record, $runUntil);
                $reason = $batch['capacity_reason'];
                $examined = $batch['examined'];
                unset($batch['capacity_reason'], $batch['examined']);

                foreach ($batch as $key => $count) {
                    $totals[$key] = ($totals[$key] ?? 0) + $count;
                }
            } while ($runUntil?->isFuture() && $reason === null
                && $batch['broadcasts_completed'] === 0 && $examined === AnnouncementEmailDeliveryService::MAX_DELIVERIES_PER_RUN);

            if ($reason !== null && ! AutomatedEmailCapacityService::isRoutineDeferral($reason)) {
                app(OperationalFailureReporter::class)->reportRecapEmailPreflightFailure();
            }
            $this->recordWait($record, $reason ?? ($totals['retryable'] > 0 && $totals['broadcasts_completed'] === 0
                ? 'Waiting for retryable deliveries.' : null), capacityPause: $reason !== null);
            if ($totals['failed'] > 0) {
                app(OperationalFailureReporter::class)->reportAnnouncementEmailTerminalFailure();
            }
            if ($totals['uncertain'] > 0) {
                app(OperationalFailureReporter::class)->reportAnnouncementEmailUncertainOutcome();
            }

            Log::info('2026 recap email run finished.', ['mode' => $schedule === null ? 'manual' : 'scheduled', ...$totals, 'capacity_reason' => $reason]);

            return ['result' => 'processed', ...$totals];
        } finally {
            $lock->release();
        }
    }

    private function recordWait(Announcement $record, ?string $reason, bool $capacityPause = true): void
    {
        $record->forceFill([
            'recap_email_wait_reason' => $reason,
            'recap_email_resume_at' => $reason !== null && $capacityPause ? now()->addHour()->startOfHour() : null,
        ])->save();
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
        if ($input === null && $this->option('scheduled')) {
            $input = $option === 'from' ? RecapEmailSchedule::PLANNED_START : RecapEmailSchedule::PLANNED_DEADLINE;
        }

        if ($input === null) {
            return null;
        }

        if (CarbonImmutable::canBeCreatedFromFormat($input, 'Y-m-d H:i')) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d H:i', $input, RecapEmailCampaign::TIMEZONE);
            if ($date && $date->format('Y-m-d H:i') === $input) {
                return $date;
            }
        }

        throw ValidationException::withMessages([$option => ['Use YYYY-MM-DD HH:MM in Toronto time.']]);
    }
}

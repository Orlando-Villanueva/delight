<?php

namespace App\Services;

use App\Models\Announcement;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class RecapEmailSchedule
{
    public const string PLANNED_START = '2026-12-22 10:00';

    public const string PLANNED_DEADLINE = '2026-12-27 10:00';

    public function __construct(
        private RecapEmailCampaign $campaign,
        private AnnouncementDeliveryStatusService $deliveryStatus,
    ) {}

    public static function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-28 10:00', RecapEmailCampaign::TIMEZONE);
    }

    public function dueCampaign(): ?Announcement
    {
        $now = now();
        if ($now->gte(self::cutoff())) {
            return null;
        }

        $record = $this->campaign->find();
        if (! $record?->recap_email_scheduled
            || $record->email_broadcast_authorized_at === null
            || $record->email_audience_finalized_at === null
            || $record->starts_at?->lte($now) !== true
            || $record->ends_at === null
            || $record->email_broadcast_completed_at !== null) {
            return null;
        }

        if ($record->ends_at->lte($now)) {
            return $record;
        }

        if ($record->recap_email_resume_at?->gt($now)) {
            return null;
        }

        $due = $this->nextWorkAt($record, $now);

        // A pass also closes a campaign with no remaining recipients.
        return $due === null || $due->lte($now) ? $record : null;
    }

    /** @return array<string, bool|int|string|null>|null */
    public function status(): ?array
    {
        $record = $this->campaign->find();
        if ($record === null) {
            return null;
        }

        return $this->statusFor($record);
    }

    /** @return array<string, bool|int|string|null> */
    public function statusFor(Announcement $record): array
    {
        $now = now();
        $summary = $this->deliveryStatus->summarize($record);
        $next = $this->nextCheckAt($record, $now);

        $state = match (true) {
            $summary['completed'] => $summary['status'],
            $now->gte(self::cutoff()) && $record->recap_email_scheduled => 'Finalization overdue · scheduler stopped',
            $record->ends_at?->lte($now) === true => 'Finalization overdue',
            $record->starts_at?->gt($now) === true => 'Scheduled',
            $record->recap_email_scheduled && $record->recap_email_last_run_at === null => 'Start overdue',
            $record->recap_email_resume_at?->gt($now) === true => 'Waiting to resume',
            default => $summary['status'],
        };

        return [
            ...$summary,
            'status' => $state,
            'audience_cutoff' => $this->formatTime($record->email_broadcast_authorized_at),
            'window_start' => $this->formatTime($record->starts_at),
            'deadline' => $this->formatTime($record->ends_at),
            'last_run' => $this->formatTime($record->recap_email_last_run_at),
            'wait_reason' => $summary['completed'] ? null : $record->recap_email_wait_reason,
            'next_run' => $this->formatTime($next),
        ];
    }

    private function nextCheckAt(Announcement $record, CarbonInterface $now): ?CarbonInterface
    {
        if (! $record->recap_email_scheduled || $record->email_broadcast_completed_at !== null
            || $record->starts_at === null || $record->ends_at === null || $now->gte(self::cutoff())) {
            return null;
        }

        $nextHour = $now->copy()->addHour()->startOfHour();
        $workAt = $this->nextWorkAt($record, $now) ?? $now;
        $ready = max($record->starts_at, $workAt, $record->recap_email_resume_at ?? $now);
        $target = min($ready, $record->ends_at);
        $hour = $target->copy()->startOfHour();
        if ($hour->lt($target)) {
            $hour = $hour->addHour();
        }

        $next = max($hour, $nextHour);

        return $next->lt(self::cutoff()) ? $next : null;
    }

    private function nextWorkAt(Announcement $record, CarbonInterface $now): ?CarbonInterface
    {
        $pending = $this->deliveryStatus->filterRecipients($record->emailDeliveries()->getQuery(), 'pending');
        if ((clone $pending)->whereNull('sending_at')->whereNull('next_attempt_at')->exists()) {
            return $now;
        }

        $retry = (clone $pending)->whereNull('sending_at')->min('next_attempt_at');
        $interrupted = $pending->whereNotNull('sending_at')->min('sending_at');
        $times = [];
        if ($retry !== null) {
            $times[] = CarbonImmutable::parse($retry, config('app.timezone'));
        }
        if ($interrupted !== null) {
            $times[] = CarbonImmutable::parse($interrupted, config('app.timezone'))
                ->addMinutes(AnnouncementEmailDeliveryService::STALE_SENDING_MINUTES);
        }

        return $times === [] ? null : min($times);
    }

    private function formatTime(?CarbonInterface $time): ?string
    {
        return $time?->copy()->setTimezone(RecapEmailCampaign::TIMEZONE)->toIso8601String();
    }
}

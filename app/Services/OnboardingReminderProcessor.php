<?php

namespace App\Services;

use App\Mail\OnboardingReminderEmail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OnboardingReminderProcessor
{
    public const MAX_REMINDER_AGE_HOURS = 48;

    public const STATUS_FAILED = 'failed';

    public const STATUS_DEFERRED = 'deferred';

    public const STATUS_SENT = 'sent';

    public const STATUS_SKIPPED = 'skipped';

    public function __construct(
        private EmailService $emailService
    ) {}

    public function process(int $userId, ?CarbonInterface $referenceTime = null): string
    {
        $status = self::STATUS_SKIPPED;
        $markerToRestore = null;
        $timezone = config('app.timezone');
        $referenceMoment = ($referenceTime ?? now())->copy();
        $now = $referenceMoment->copy()->setTimezone($timezone);

        DB::transaction(function () use ($userId, $now, $timezone, $referenceMoment, &$status, &$markerToRestore): void {
            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->first();

            if (! $user) {
                return;
            }

            $marker = $user->onboarding_reminder_requested_at;
            $rawMarker = $user->getRawOriginal('onboarding_reminder_requested_at');

            if (! $marker || $rawMarker === null) {
                return;
            }

            if ($marker->copy()->setTimezone($timezone)->toDateString() >= $now->toDateString()) {
                return;
            }

            $status = $this->ineligibleStatus($user, $marker, $referenceMoment);
            if ($status === self::STATUS_DEFERRED) {
                return;
            }

            $clearedMarker = User::query()
                ->whereKey($user->id)
                ->where('onboarding_reminder_requested_at', $rawMarker)
                ->update(['onboarding_reminder_requested_at' => null]);

            if ($clearedMarker === 1 && $status === null) {
                $markerToRestore = $rawMarker;
            }
        });

        if ($markerToRestore === null) {
            return $status ?? self::STATUS_SKIPPED;
        }

        $mailSent = false;

        try {
            $sent = $this->emailService->sendWithErrorHandling(function () use ($userId, $markerToRestore, &$mailSent, &$status): void {
                $freshUser = User::query()->whereKey($userId)->first();

                if (! $freshUser) {
                    return;
                }

                $status = $this->ineligibleStatus($freshUser, CarbonImmutable::parse($markerToRestore), now());
                if ($status !== null) {
                    return;
                }

                Mail::to($freshUser->email)->send(new OnboardingReminderEmail($freshUser));
                $mailSent = true;
            }, 'onboarding-reminder');
        } catch (Throwable $exception) {
            $this->restoreReminderMarker($userId, $markerToRestore);

            Log::error('Onboarding reminder processing failed', [
                'user_id' => $userId,
                'error' => $exception->getMessage(),
            ]);

            return self::STATUS_FAILED;
        }

        if (! $sent) {
            $this->restoreReminderMarker($userId, $markerToRestore);

            return $this->emailService->capacityDeferral !== null ? self::STATUS_DEFERRED : self::STATUS_FAILED;
        }

        if ($status === self::STATUS_DEFERRED) {
            $this->restoreReminderMarker($userId, $markerToRestore);

            return self::STATUS_DEFERRED;
        }

        return $mailSent ? self::STATUS_SENT : self::STATUS_SKIPPED;
    }

    private function ineligibleStatus(User $user, CarbonInterface $requestedAt, CarbonInterface $at): ?string
    {
        $deadline = $requestedAt->copy()->addHours(self::MAX_REMINDER_AGE_HOURS);
        if ($deadline->lte($at) || $user->marketing_emails_opted_out_at !== null
            || $user->celebrated_first_reading_at !== null || $user->readingLogs()->exists()) {
            return self::STATUS_SKIPPED;
        }

        $suppression = app(MarketingEmailSuppression::class)->activeSuppression($user->email, $at);
        if (! $suppression) {
            return null;
        }

        return $suppression->expires_at !== null && CarbonImmutable::parse($suppression->expires_at, 'UTC')->lt($deadline)
            ? self::STATUS_DEFERRED
            : self::STATUS_SKIPPED;
    }

    private function restoreReminderMarker(int $userId, string $marker): void
    {
        User::query()
            ->whereKey($userId)
            ->whereNull('onboarding_reminder_requested_at')
            ->whereNull('marketing_emails_opted_out_at')
            ->whereNull('celebrated_first_reading_at')
            ->update(['onboarding_reminder_requested_at' => $marker]);
    }
}

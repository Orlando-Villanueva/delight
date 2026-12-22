<?php

namespace App\Services;

use App\Enums\AnnouncementEmailFailureDisposition;
use App\Mail\AnnouncementEmail;
use App\Models\Announcement;
use App\Models\AnnouncementEmailDelivery;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface as MailerTransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface as HttpClientTransportException;
use Throwable;

class AnnouncementEmailDeliveryService
{
    public const int MAX_DELIVERIES_PER_RUN = 100;

    public const string PROCESSING_LOCK = 'send-published-announcement-emails';

    private const int MAX_AUTOMATIC_ATTEMPTS = 2;

    private const int RETRY_DELAY_MINUTES = 5;

    public const int STALE_SENDING_MINUTES = 15;

    /**
     * @return array{eligible_recipients: int, excluded_recipients: int}
     */
    public function estimateAudience(CarbonInterface $publishedAt): array
    {
        $eligible = $this->eligibleRecipients($publishedAt)->count();

        return [
            'eligible_recipients' => $eligible,
            'excluded_recipients' => User::query()->count() - $eligible,
        ];
    }

    /**
     * @return LazyCollection<int, User>
     */
    private function eligibleRecipients(CarbonInterface $publishedAt): LazyCollection
    {
        return User::query()
            ->where('created_at', '<=', $publishedAt)
            ->whereNull('marketing_emails_opted_out_at')
            ->select(['id', 'email'])
            ->lazyById(100)
            ->chunk(100)
            ->flatMap(function (LazyCollection $users): LazyCollection {
                $valid = $users->filter(fn (User $user): bool => is_string($user->email)
                    && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false);
                $suppressed = app(MarketingEmailSuppression::class)->suppressedHashes($valid->pluck('email')->all());

                return $valid->reject(fn (User $user): bool => isset($suppressed[MarketingEmailSuppression::emailHash($user->email)]));
            });
    }

    /**
     * @return array{
     *     audiences_finalized: int,
     *     recipients_added: int,
     *     sent: int,
     *     skipped: int,
     *     retryable: int,
     *     deferred: int,
     *     failed: int,
     *     uncertain: int,
     *     broadcasts_completed: int,
     *     examined?: int,
     *     capacity_reason?: ?string
     * }
     */
    public function processDueBroadcasts(?Announcement $recapCampaign = null, ?CarbonInterface $runUntil = null): array
    {
        $summary = [
            'audiences_finalized' => 0,
            'recipients_added' => 0,
            'sent' => 0,
            'skipped' => 0,
            'retryable' => 0,
            'deferred' => 0,
            'failed' => 0,
            'uncertain' => $this->markInterruptedDeliveriesUncertain($recapCampaign),
            'broadcasts_completed' => 0,
        ];

        if ($recapCampaign === null) {
            Announcement::query()->withoutRecapEmailCampaign()
                ->where('is_draft', false)
                ->whereNotNull('email_broadcast_authorized_at')
                ->whereNotNull('starts_at')
                ->where('starts_at', '<=', now())
                ->whereNull('email_audience_finalized_at')
                ->orderBy('id')
                ->each(function (Announcement $announcement) use (&$summary): void {
                    $summary['recipients_added'] += $this->finalizeAudience($announcement);
                    $summary['audiences_finalized']++;
                });
        }

        if ($recapCampaign !== null) {
            $summary['examined'] = 0;
            $summary['capacity_reason'] = null;
        }

        $deliveries = $this->unclaimed($this->deliveryQuery($recapCampaign))->with(['announcement', 'user']);

        if ($recapCampaign?->ends_at?->lte(now())) {
            $summary['skipped'] = $deliveries->update([
                'skipped_at' => now(),
                'next_attempt_at' => null,
                'failure_reason' => 'Recap campaign delivery window closed.',
            ]);
        }

        $deliveries
            ->where(function ($query): void {
                $query->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', now());
            })
            ->orderBy('id')
            ->limit(self::MAX_DELIVERIES_PER_RUN)
            ->get()
            ->each(function (AnnouncementEmailDelivery $delivery) use (&$summary, $recapCampaign, $runUntil): bool {
                if ($runUntil?->lte(now())) {
                    return false;
                }
                $result = $this->processDelivery($delivery);

                if (array_key_exists($result, $summary)) {
                    $summary[$result]++;
                }

                if ($recapCampaign !== null) {
                    $summary['examined']++;
                    if ($result === 'deferred') {
                        $summary['capacity_reason'] = $delivery->failure_reason;
                    }
                }

                return $recapCampaign === null || $result !== 'deferred';
            });

        $summary['broadcasts_completed'] = $this->completeFinishedBroadcasts($recapCampaign);

        return $summary;
    }

    /**
     * Deliver to the recipient address captured when the audience was finalized.
     *
     * Revalidate the snapshot against the current user email before enabling client-side profile email updates.
     */
    public function processDelivery(AnnouncementEmailDelivery $delivery): string
    {
        $delivery->loadMissing(['announcement', 'user']);

        if ($delivery->sent_at || $delivery->skipped_at || $delivery->failed_at || $delivery->uncertain_at) {
            return 'ignored';
        }

        if (! $delivery->announcement || ! $delivery->user) {
            return 'ignored';
        }

        $isRecapCampaign = $delivery->announcement->is_recap_email_campaign;
        if ($isRecapCampaign && ($delivery->announcement->email_broadcast_authorized_at === null
            || $delivery->announcement->email_audience_finalized_at === null
            || $delivery->announcement->starts_at?->lte(now()) !== true
            || $delivery->announcement->ends_at === null)) {
            return 'ignored';
        }

        if ($isRecapCampaign && $delivery->announcement->ends_at->lte(now())) {
            return $this->skipDelivery($delivery, 'Recap campaign delivery window closed.');
        }

        if ($delivery->user->marketing_emails_opted_out_at !== null) {
            return $this->skipDelivery($delivery, 'Recipient opted out before delivery.');
        }

        if (app(MarketingEmailSuppression::class)->isSuppressed($delivery->recipient_email)) {
            return $this->skipDelivery($delivery, MarketingEmailSuppression::SKIP_REASON);
        }

        $deferral = app(AutomatedEmailCapacityService::class)->reserve('announcement');

        if ($deferral !== null) {
            $deferred = $this->unclaimed(AnnouncementEmailDelivery::query()->whereKey($delivery->id))->update([
                'next_attempt_at' => now()->addHour()->startOfHour(),
                'failure_reason' => $deferral,
            ]);

            if ($deferred !== 1) {
                return 'ignored';
            }

            $delivery->failure_reason = $deferral;

            return 'deferred';
        }

        if ($isRecapCampaign && $delivery->announcement->ends_at?->isFuture() !== true) {
            return $this->skipDelivery($delivery, 'Recap campaign delivery window closed.');
        }

        // Capacity verification can take several seconds. Refresh eligibility before claiming.
        $delivery->load('user');
        if (! $delivery->user) {
            return 'ignored';
        }
        if ($delivery->user->marketing_emails_opted_out_at !== null) {
            return $this->skipDelivery($delivery, 'Recipient opted out before delivery.');
        }
        if ($isRecapCampaign && $delivery->user->email !== $delivery->recipient_email) {
            return $this->skipDelivery($delivery, 'Recipient email changed before delivery.');
        }

        if (app(MarketingEmailSuppression::class)->isSuppressed($delivery->recipient_email)) {
            return $this->skipDelivery($delivery, MarketingEmailSuppression::SKIP_REASON);
        }

        $messageId = $delivery->message_id ?: $this->messageIdFor($delivery);
        $claimedAt = now();
        $claimed = $this->unclaimed(AnnouncementEmailDelivery::query()->whereKey($delivery->id))
            ->where(fn (Builder $query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $claimedAt))
            ->increment('attempt_count', 1, [
                'message_id' => $messageId,
                'sending_at' => $claimedAt,
                'next_attempt_at' => null,
            ]);

        if ($claimed !== 1) {
            return 'ignored';
        }

        $delivery->forceFill([
            'attempt_count' => $delivery->attempt_count + 1,
            'message_id' => $messageId,
            'sending_at' => $claimedAt,
            'next_attempt_at' => null,
        ])->syncOriginal();

        try {
            $mail = new AnnouncementEmail($delivery->announcement, $delivery->user, $delivery);
            $recipient = Mail::to($delivery->recipient_email);

            if ($isRecapCampaign && $delivery->announcement->ends_at->lte(now())) {
                $delivery->forceFill([
                    'attempt_count' => $delivery->attempt_count - 1,
                    'sending_at' => null,
                    'skipped_at' => now(),
                    'failure_reason' => 'Recap campaign delivery window closed.',
                ])->save();

                return 'skipped';
            }

            $sentMessage = $recipient->send($mail);
        } catch (MailerTransportException $exception) {
            return $this->recordFailure($delivery, $exception);
        }

        $delivery->forceFill([
            'provider_message_id' => $sentMessage?->getMessageId(),
            'sending_at' => null,
            'next_attempt_at' => null,
            'sent_at' => now(),
            'failed_at' => null,
            'failure_reason' => null,
        ])->save();

        return 'sent';
    }

    public function retryFailedDelivery(AnnouncementEmailDelivery $delivery): bool
    {
        $retried = $this->deliveryQuery(null)
            ->whereKey($delivery->id)
            ->whereNotNull('failed_at')
            ->whereNull('sent_at')
            ->whereNull('skipped_at')
            ->whereNull('uncertain_at')
            ->update([
                'failed_at' => null,
                'next_attempt_at' => now(),
                'updated_at' => now(),
            ]) === 1;

        if ($retried) {
            Announcement::query()
                ->whereKey($delivery->announcement_id)
                ->update(['email_broadcast_completed_at' => null]);
        }

        return $retried;
    }

    public function retryFailedForAnnouncement(Announcement $announcement): int
    {
        return DB::transaction(function () use ($announcement): int {
            $broadcast = Announcement::query()->whereKey($announcement->id)->lockForUpdate()->first();

            if ($broadcast === null) {
                return 0;
            }

            $retriedCount = $this->retryableFailedRecipients($broadcast)->update([
                'failed_at' => null,
                'next_attempt_at' => now(),
                'updated_at' => now(),
            ]);

            if ($retriedCount > 0) {
                $broadcast->forceFill(['email_broadcast_completed_at' => null])->save();
            }

            return $retriedCount;
        });
    }

    public function countRetryableFailures(Announcement $announcement): int
    {
        return $this->retryableFailedRecipients($announcement)->count();
    }

    /**
     * @return Builder<AnnouncementEmailDelivery>
     */
    private function retryableFailedRecipients(Announcement $announcement): Builder
    {
        return AnnouncementEmailDelivery::query()
            ->where('announcement_id', $announcement->id)
            ->whereHas('announcement', fn (Builder $query): Builder => $query->published()->whereNotNull('email_broadcast_authorized_at'))
            ->whereNotNull('failed_at')
            ->whereNull('sent_at')
            ->whereNull('skipped_at')
            ->whereNull('uncertain_at');
    }

    public function completeFinishedBroadcasts(?Announcement $recapCampaign = null): int
    {
        $completedCount = 0;

        Announcement::query()
            ->when($recapCampaign === null, fn (Builder $query) => $query->withoutRecapEmailCampaign(),
                fn (Builder $query) => $query->whereKey($recapCampaign->id))
            ->whereNotNull('email_broadcast_authorized_at')
            ->whereNotNull('email_audience_finalized_at')
            ->whereNull('email_broadcast_completed_at')
            ->whereDoesntHave('emailDeliveries', function ($query): void {
                $query->whereNull('sent_at')
                    ->whereNull('skipped_at')
                    ->whereNull('failed_at')
                    ->whereNull('uncertain_at');
            })
            ->orderBy('id')
            ->each(function (Announcement $announcement) use (&$completedCount): void {
                $completedAt = now();
                $completed = Announcement::query()
                    ->whereKey($announcement->id)
                    ->whereNull('email_broadcast_completed_at')
                    ->update(['email_broadcast_completed_at' => $completedAt]);

                if ($completed !== 1) {
                    return;
                }

                $announcement->forceFill(['email_broadcast_completed_at' => $completedAt]);
                $announcement->loadCount([
                    'emailDeliveries as email_recipient_count',
                    'emailDeliveries as email_sent_count' => fn ($query) => $query->whereNotNull('sent_at'),
                    'emailDeliveries as email_skipped_count' => fn ($query) => $query->whereNotNull('skipped_at'),
                    'emailDeliveries as email_failed_count' => fn ($query) => $query->whereNotNull('failed_at'),
                    'emailDeliveries as email_uncertain_count' => fn ($query) => $query->whereNotNull('uncertain_at'),
                ]);

                Log::info('Announcement email broadcast completed.', [
                    'announcement_id' => $announcement->id,
                    'duration_seconds' => (int) round($announcement->email_audience_finalized_at->diffInSeconds(
                        $completedAt,
                        true
                    )),
                    'recipient_count' => $announcement->email_recipient_count,
                    'sent_count' => $announcement->email_sent_count,
                    'skipped_count' => $announcement->email_skipped_count,
                    'failed_count' => $announcement->email_failed_count,
                    'uncertain_count' => $announcement->email_uncertain_count,
                ]);

                $completedCount++;
            });

        return $completedCount;
    }

    private function finalizeAudience(Announcement $announcement): int
    {
        $recipientsAdded = 0;
        $publishedAt = $announcement->starts_at;

        if (! $publishedAt || $announcement->email_audience_finalized_at) {
            return 0;
        }

        $this->eligibleRecipients($publishedAt)
            ->each(function (User $user) use ($announcement, &$recipientsAdded): void {
                $delivery = AnnouncementEmailDelivery::query()->firstOrCreate(
                    [
                        'announcement_id' => $announcement->id,
                        'user_id' => $user->id,
                    ],
                    ['recipient_email' => $user->email]
                );

                if ($delivery->wasRecentlyCreated) {
                    $recipientsAdded++;
                }
            });

        Announcement::query()
            ->whereKey($announcement->id)
            ->whereNull('email_audience_finalized_at')
            ->update(['email_audience_finalized_at' => now()]);

        return $recipientsAdded;
    }

    /** @return Builder<AnnouncementEmailDelivery> */
    private function deliveryQuery(?Announcement $recapCampaign): Builder
    {
        if ($recapCampaign !== null) {
            return $recapCampaign->emailDeliveries()->getQuery();
        }

        return AnnouncementEmailDelivery::query()
            ->whereHas('announcement', fn (Builder $query) => $query->withoutRecapEmailCampaign());
    }

    private function skipDelivery(AnnouncementEmailDelivery $delivery, string $reason): string
    {
        $skipped = $this->unclaimed(AnnouncementEmailDelivery::query()->whereKey($delivery->id))->update([
            'skipped_at' => now(),
            'next_attempt_at' => null,
            'failure_reason' => $reason,
        ]);

        return $skipped === 1 ? 'skipped' : 'ignored';
    }

    /** @param Builder<AnnouncementEmailDelivery> $query
     * @return Builder<AnnouncementEmailDelivery>
     */
    private function unclaimed(Builder $query): Builder
    {
        return $query->whereNull('sending_at')->whereNull('sent_at')->whereNull('skipped_at')
            ->whereNull('failed_at')->whereNull('uncertain_at');
    }

    private function markInterruptedDeliveriesUncertain(?Announcement $recapCampaign): int
    {
        return $this->deliveryQuery($recapCampaign)
            ->whereNotNull('sending_at')
            ->where('sending_at', '<=', now()->subMinutes(self::STALE_SENDING_MINUTES))
            ->whereNull('sent_at')
            ->whereNull('skipped_at')
            ->whereNull('failed_at')
            ->whereNull('uncertain_at')
            ->update([
                'sending_at' => null,
                'uncertain_at' => now(),
                'failure_reason' => 'Delivery outcome is uncertain after an interrupted send attempt.',
                'updated_at' => now(),
            ]);
    }

    private function recordFailure(
        AnnouncementEmailDelivery $delivery,
        MailerTransportException $exception
    ): string {
        $disposition = $this->classifyFailure($exception);
        $reason = Str::limit($exception->getMessage() ?: $exception::class, 255, '');
        $attributes = [
            'sending_at' => null,
            'next_attempt_at' => null,
            'failure_reason' => $reason,
        ];
        $result = 'failed';

        if ($disposition === AnnouncementEmailFailureDisposition::Retryable
            && $delivery->attempt_count < self::MAX_AUTOMATIC_ATTEMPTS) {
            $attributes['next_attempt_at'] = now()->addMinutes(self::RETRY_DELAY_MINUTES);
            $result = 'retryable';
        } elseif ($disposition === AnnouncementEmailFailureDisposition::Uncertain) {
            $attributes['uncertain_at'] = now();
            $result = 'uncertain';
        } else {
            $attributes['failed_at'] = now();
        }

        $delivery->forceFill($attributes)->save();

        Log::warning('Announcement email delivery attempt did not succeed.', [
            'announcement_id' => $delivery->announcement_id,
            'delivery_id' => $delivery->id,
            'user_id' => $delivery->user_id,
            'attempt_count' => $delivery->attempt_count,
            'disposition' => $disposition->value,
            'reason' => $reason,
        ]);

        return $result;
    }

    private function classifyFailure(MailerTransportException $exception): AnnouncementEmailFailureDisposition
    {
        if ($exception instanceof UnexpectedResponseException) {
            return $this->classifySmtpResponse($exception->getCode());
        }

        if ($exception instanceof HttpTransportException) {
            return $this->classifyHttpResponse($exception);
        }

        return AnnouncementEmailFailureDisposition::Uncertain;
    }

    private function classifySmtpResponse(int $statusCode): AnnouncementEmailFailureDisposition
    {
        if ($statusCode >= 400 && $statusCode < 500) {
            return AnnouncementEmailFailureDisposition::Retryable;
        }

        if ($statusCode >= 500 && $statusCode < 600) {
            return AnnouncementEmailFailureDisposition::Terminal;
        }

        return AnnouncementEmailFailureDisposition::Uncertain;
    }

    private function classifyHttpResponse(HttpTransportException $exception): AnnouncementEmailFailureDisposition
    {
        if ($exception->getPrevious() instanceof HttpClientTransportException) {
            return AnnouncementEmailFailureDisposition::Uncertain;
        }

        try {
            $statusCode = $exception->getResponse()->getStatusCode();
        } catch (Throwable) {
            return AnnouncementEmailFailureDisposition::Uncertain;
        }

        return $this->classifyHttpStatus($statusCode);
    }

    private function classifyHttpStatus(int $statusCode): AnnouncementEmailFailureDisposition
    {
        if ($statusCode >= 200 && $statusCode < 300) {
            return AnnouncementEmailFailureDisposition::Uncertain;
        }

        if ($statusCode === 429 || $statusCode >= 500) {
            return AnnouncementEmailFailureDisposition::Retryable;
        }

        return AnnouncementEmailFailureDisposition::Terminal;
    }

    private function messageIdFor(AnnouncementEmailDelivery $delivery): string
    {
        $fromAddress = (string) config('mail.from.address');
        $domain = Str::after($fromAddress, '@');

        if ($domain === $fromAddress || $domain === '') {
            $domain = 'delight.local';
        }

        return "announcement-email-delivery-{$delivery->id}@{$domain}";
    }
}

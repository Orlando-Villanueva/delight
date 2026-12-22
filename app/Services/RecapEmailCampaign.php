<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\User;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecapEmailCampaign
{
    public const int YEAR = 2026;

    public const string TIMEZONE = 'America/Toronto';

    private const string SLUG = '2026-recap-email-campaign';

    private const array COPY = [
        'en' => [
            'subject' => 'Your 2026 reading recap is ready',
            'body' => 'Look back on your Bible reading in 2026. Your personal recap brings together your reading days, chapters, and streaks in Delight.',
            'cta' => 'View my recap',
            'unsubscribe' => 'Unsubscribe from marketing emails',
        ],
        'fr' => [
            'subject' => 'Votre bilan de lecture 2026 est prêt',
            'body' => 'Revenez sur vos lectures de la Bible en 2026. Votre bilan personnel rassemble vos jours de lecture, les chapitres lus et vos séries dans Delight.',
            'cta' => 'Voir mon bilan',
            'unsubscribe' => 'Se désabonner des courriels marketing',
        ],
    ];

    public function __construct(private ReadingCalendarService $calendar) {}

    public function find(): ?Announcement
    {
        return Announcement::query()->where('slug', self::SLUG)->where('is_recap_email_campaign', true)->first();
    }

    /** @return array<string, int|string> */
    public function preview(CarbonInterface $cutoff): array
    {
        $counts = array_fill_keys(['en', 'fr', 'opted_out', 'invalid_email', 'suppressed', 'account_after_cutoff', 'no_qualifying_log'], 0);

        foreach ($this->audience($cutoff) as [, $group]) {
            $counts[$group]++;
        }

        return [
            'estimated_cutoff' => $cutoff->toIso8601String(),
            'cutoff_rule' => 'Account and log recorded by authorization, with a 2026 reading date through the reader’s local day at that instant.',
            'eligible_total' => $counts['en'] + $counts['fr'],
            ...$counts,
            'locale_fallback' => 'en',
            'recap_url' => route('recap.show', ['year' => self::YEAR]),
            'subject_en' => self::COPY['en']['subject'],
            'body_en' => self::COPY['en']['body'],
            'cta_en' => self::COPY['en']['cta'],
            'unsubscribe_en' => self::COPY['en']['unsubscribe'],
            'subject_fr' => self::COPY['fr']['subject'],
            'body_fr' => self::COPY['fr']['body'],
            'cta_fr' => self::COPY['fr']['cta'],
            'unsubscribe_fr' => self::COPY['fr']['unsubscribe'],
            'copy_digest' => hash('sha256', $this->encodedCopy()),
        ];
    }

    public function authorize(CarbonInterface $cutoff, CarbonInterface $start, CarbonInterface $deadline, string $reviewedDigest, bool $scheduled = false): Announcement
    {
        $copy = $this->encodedCopy();

        if (! hash_equals(hash('sha256', $copy), $reviewedDigest)) {
            throw ValidationException::withMessages(['reviewed' => ['Supply the copy digest from the reviewed preview.']]);
        }

        return DB::transaction(function () use ($cutoff, $start, $deadline, $copy, $scheduled): Announcement {
            $campaign = Announcement::query()->firstOrCreate(['slug' => self::SLUG], [
                'title' => self::COPY['en']['subject'],
                'content' => $copy,
                'is_draft' => true,
                'is_recap_email_campaign' => true,
                'recap_email_scheduled' => $scheduled,
                'starts_at' => $start,
                'ends_at' => $deadline,
                'email_broadcast_authorized_at' => $cutoff,
            ]);

            if (! $campaign->wasRecentlyCreated) {
                if (! $campaign->is_recap_email_campaign) {
                    throw ValidationException::withMessages(['campaign' => ['The recap campaign slug is already in use.']]);
                }

                if (! $campaign->starts_at?->equalTo($start) || ! $campaign->ends_at?->equalTo($deadline)) {
                    throw ValidationException::withMessages(['window' => ['The campaign already has a different approved delivery window.']]);
                }

                if ((bool) $campaign->recap_email_scheduled !== $scheduled) {
                    throw ValidationException::withMessages(['campaign' => ['The campaign already has a different approved processing mode.']]);
                }

                if ($campaign->content !== $copy) {
                    throw ValidationException::withMessages(['reviewed' => ['The reviewed copy differs from the already authorized copy. Reauthorization leaves the saved copy in place.']]);
                }

                return $campaign;
            }

            foreach ($this->audience($cutoff) as [$user, $group]) {
                if (isset(self::COPY[$group])) {
                    $campaign->emailDeliveries()->create([
                        'user_id' => $user->id,
                        'recipient_email' => $user->email,
                        'recipient_locale' => $group,
                    ]);
                }
            }

            $campaign->forceFill(['email_audience_finalized_at' => now()])->save();

            return $campaign;
        });
    }

    /** @return Generator<int, array{User, string}> */
    private function audience(CarbonInterface $cutoff): Generator
    {
        $accounts = User::query()
            ->select(['id', 'email', 'created_at', 'marketing_emails_opted_out_at', 'preferred_locale', 'reading_timezone'])
            ->withMin(['readingLogs as first_recap_date' => fn (Builder $query): Builder => $query
                ->inRecapYear(self::YEAR)->where('reading_logs.created_at', '<=', $cutoff)], 'date_read')
            ->lazyById(200);

        foreach ($accounts->chunk(200) as $users) {
            $suppressed = app(MarketingEmailSuppression::class)->suppressedHashes($users->pluck('email')->all(), $cutoff);
            foreach ($users as $user) {
                $isSuppressed = isset($suppressed[MarketingEmailSuppression::emailHash($user->email)]);
                yield [$user, $this->audienceGroup($user, $cutoff, $isSuppressed)];
            }
        }
    }

    private function audienceGroup(User $user, CarbonInterface $cutoff, bool $suppressed): string
    {
        return match (true) {
            $user->created_at->gt($cutoff) => 'account_after_cutoff',
            $user->marketing_emails_opted_out_at !== null => 'opted_out',
            filter_var($user->email, FILTER_VALIDATE_EMAIL) === false => 'invalid_email',
            $suppressed => 'suppressed',
            $user->first_recap_date === null,
            substr($user->first_recap_date, 0, 10) > $this->calendar->nowFor($user, $cutoff)->toDateString() => 'no_qualifying_log',
            $user->preferredLocale() === 'fr' => 'fr',
            default => 'en',
        };
    }

    private function encodedCopy(): string
    {
        return json_encode(self::COPY, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}

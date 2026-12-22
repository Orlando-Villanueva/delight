<?php

namespace App\Filament\Pages;

use App\Models\Announcement;
use App\Models\AnnouncementEmailDelivery;
use App\Services\AnnouncementDeliveryStatusService;
use App\Services\AutomatedEmailCapacityService;
use App\Services\MarketingEmailSuppression;
use App\Services\RecapEmailSchedule;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;

class EmailCampaigns extends Page
{
    protected static ?string $title = 'Email campaigns';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected string $view = 'filament.pages.email-campaigns';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    protected function getViewData(): array
    {
        $campaigns = Announcement::query()
            ->where(function (Builder $query) {
                $query->whereNotNull('email_broadcast_authorized_at')
                    ->orWhereNotNull('email_audience_finalized_at')
                    ->orWhereNotNull('email_broadcast_completed_at')
                    ->orWhereNotNull('sent_via_email_at')
                    ->orWhereHas('emailDeliveries');
            })
            ->orderByDesc('is_recap_email_campaign')->latest('id')
            ->get(['id', 'title', 'is_recap_email_campaign'])->keyBy('id');

        if ($campaigns->isEmpty()) {
            return ['campaigns' => $campaigns];
        }

        $hasRecap = $campaigns->first()->is_recap_email_campaign;
        $id = request()->integer('campaign', $campaigns->keys()->first());
        abort_unless($campaigns->has($id), 404);

        $status = app(AnnouncementDeliveryStatusService::class);
        $deferred = fn (Builder $query) => $status->filterRecipients($query, 'pending')
            ->whereNull('sending_at')->where('next_attempt_at', '>', now());
        $expired = fn (Builder $query) => $query->whereNotNull('skipped_at')
            ->where('failure_reason', 'Recap campaign delivery window closed.');
        $campaign = $status->withDeliveryCounts(Announcement::query())->withCount([
            'emailDeliveries as deferred_count' => $deferred,
            'emailDeliveries as expired_count' => $expired,
        ])->findOrFail($id);

        $summary = $campaign->is_recap_email_campaign
            ? app(RecapEmailSchedule::class)->statusFor($campaign)
            : $status->summarize($campaign);

        if ($campaign->is_recap_email_campaign && ! $campaign->recap_email_scheduled && $summary['status'] === 'Scheduled') {
            $summary['status'] = 'Awaiting delivery window';
        }

        $filters = ['all' => 'All outcomes', ...$status::RECIPIENT_OUTCOMES, 'deferred' => 'Deferred'];
        if ($campaign->is_recap_email_campaign) {
            $filters['expired'] = 'Expired';
        }

        $filter = request()->query('outcome', 'all');
        abort_unless(is_string($filter) && isset($filters[$filter]), 404);
        $query = $campaign->emailDeliveries()->getQuery();
        match ($filter) {
            'deferred' => $deferred($query),
            'expired' => $expired($query),
            default => $status->filterRecipients($query, $filter),
        };

        $deliveries = $query->orderBy('id')->simplePaginate(20, [
            'id', 'attempt_count', 'sending_at', 'next_attempt_at', 'sent_at',
            'skipped_at', 'failed_at', 'uncertain_at', 'failure_reason',
        ])->appends(['campaign' => $id, 'outcome' => $filter]);

        $languages = $this->languageTotals($campaign);
        $nextRun = isset($summary['next_run']) ? CarbonImmutable::parse($summary['next_run']) : null;
        $timeline = [
            $campaign->is_recap_email_campaign ? 'Audience cutoff' : 'Authorized' => $campaign->email_broadcast_authorized_at,
            'Audience finalized' => $campaign->email_audience_finalized_at,
            'Start' => $campaign->starts_at,
            ...($campaign->is_recap_email_campaign ? [
                'Deadline' => $campaign->ends_at,
                'Last run' => $campaign->recap_email_last_run_at,
                'Scheduler cutoff' => $campaign->recap_email_scheduled ? RecapEmailSchedule::cutoff() : null,
            ] : []),
            ...($campaign->sent_via_email_at ? ['Recorded send' => $campaign->sent_via_email_at] : []),
            'Completed' => $campaign->email_broadcast_completed_at,
        ];

        $deliveries->through(fn (AnnouncementEmailDelivery $delivery): array => $this->diagnostic($delivery, $status));

        return compact('languages', 'nextRun', 'hasRecap', 'timeline', 'campaigns', 'campaign', 'summary', 'filters', 'filter', 'deliveries');
    }

    /** @return array<string, array{included: int, handled: int, submitted: int}> */
    private function languageTotals(Announcement $campaign): array
    {
        $totals = array_fill_keys(['EN', 'FR', 'Unknown'], ['included' => 0, 'handled' => 0, 'submitted' => 0]);
        $groups = $campaign->emailDeliveries()
            ->select('recipient_locale')
            ->selectRaw('COUNT(*) AS included, COUNT(sent_at) AS submitted')
            ->selectRaw('COUNT(COALESCE(sent_at, skipped_at, failed_at, uncertain_at)) AS handled')
            ->groupBy('recipient_locale')
            ->get();

        foreach ($groups as $group) {
            $language = match ($group->recipient_locale) {
                'en' => 'EN',
                'fr' => 'FR',
                default => 'Unknown',
            };

            foreach (['included', 'handled', 'submitted'] as $metric) {
                $totals[$language][$metric] += (int) $group->{$metric};
            }
        }

        return $totals;
    }

    /** @return array{id: int, attempts: int, outcome: string, detail: ?string, time: ?string, retry: bool} */
    private function diagnostic(AnnouncementEmailDelivery $delivery, AnnouncementDeliveryStatusService $status): array
    {
        $event = $delivery->sent_at ?? $delivery->skipped_at ?? $delivery->failed_at ?? $delivery->uncertain_at ?? $delivery->sending_at;
        $deferred = $event === null && $delivery->next_attempt_at?->isFuture();
        $detail = match (true) {
            $delivery->failure_reason === 'Recap campaign delivery window closed.' => 'Expired',
            $delivery->failure_reason === 'Recipient opted out before delivery.' => 'Opted out',
            $delivery->failure_reason === 'Recipient email changed before delivery.' => 'Address changed',
            $delivery->failure_reason === MarketingEmailSuppression::SKIP_REASON => 'Delivery suppression',
            $delivery->uncertain_at !== null => 'Outcome unknown',
            $event === null && AutomatedEmailCapacityService::isRoutineDeferral($delivery->failure_reason ?? '') => $deferred ? 'Capacity wait' : 'Previous capacity wait',
            $event === null && AutomatedEmailCapacityService::isCapacityCheckFailure($delivery->failure_reason ?? '') => $deferred ? 'Capacity check failed' : 'Previous capacity check failed',
            $deferred => 'Deferred',
            $delivery->sending_at !== null && ! $delivery->sent_at => 'Attempt started',
            default => null,
        };

        return [
            'id' => $delivery->id,
            'attempts' => $delivery->attempt_count,
            'outcome' => $status->recipientStatus($delivery),
            'detail' => $detail,
            'time' => ($event ?? $delivery->next_attempt_at)?->copy()->setTimezone('America/Toronto')->format('M j, Y, g:i a'),
            'retry' => $event === null && $delivery->next_attempt_at !== null,
        ];
    }
}

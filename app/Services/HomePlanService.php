<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Lang;

class HomePlanService
{
    public function __construct(
        private ReadingPlanService $plans,
        private ReadingCalendarService $calendar,
        private BibleReferenceService $bible,
    ) {}

    public function forUser(User $user): ?array
    {
        $subscription = $user->activeReadingPlan();
        if (! $subscription) {
            return null;
        }

        $plan = $subscription->plan;
        if (! $plan || ! $plan->is_active || ! $plan->isAvailableTo($user)) {
            return null;
        }

        $start = $plan->getValidDayNumber($subscription->start_day, $plan->getFirstDayNumber());
        $days = $plan->getDayNumbersFrom($start);
        if ($start === 0 || $days === []) {
            return null;
        }

        // The subscription's completion calculation treats an empty assignment as complete.
        // Decline to present a malformed plan rather than skipping that assignment.
        $trackedDays = array_fill_keys($days, true);
        if (collect($plan->days)->contains(fn (array $reading) => isset($trackedDays[$reading['day']]) && empty($reading['chapters']))) {
            return null;
        }

        $subscription->load('dayCompletions.readingLog:id,book_id,chapter,date_read');
        $displayDay = $subscription->getDayNumber();
        $finished = $subscription->isComplete();
        $today = $this->calendar->todayFor($user)->toDateString();
        $reading = $this->plans->getTodaysReadingWithStatus($subscription, $displayDay);
        if (! $reading || empty($reading['chapters'])) {
            return null;
        }

        // Only show a success for days before the first gap. The last credit can
        // finish an earlier assignment when the reader has already read ahead.
        if ($finished || $reading['completed_count'] === 0) {
            $eligible = $finished ? $trackedDays : array_flip(array_slice($days, 0, array_search($displayDay, $days, true)));
            $timezone = $this->calendar->timezoneFor($user);
            $latest = $subscription->dayCompletions
                ->filter(fn ($credit) => isset($eligible[$credit->reading_plan_day]) && $credit->readingLog !== null
                    && ($finished || $credit->created_at->copy()->setTimezone($timezone)->toDateString() === $today))
                ->sort(fn ($a, $b) => ($b->created_at <=> $a->created_at) ?: ($b->id <=> $a->id))
                ->first(function ($credit) use ($plan): bool {
                    $chapters = $plan->getDayReading($credit->reading_plan_day)['chapters'] ?? [];

                    return collect($chapters)->contains(fn (array $chapter) => (int) $chapter['book_id'] === $credit->readingLog->book_id
                        && (int) $chapter['chapter'] === $credit->readingLog->chapter);
                });
            if ($latest) {
                $displayDay = $latest->reading_plan_day;
                $reading = $this->plans->getTodaysReadingWithStatus($subscription, $displayDay);
            }
        }

        $creditedToday = $subscription->dayCompletions
            ->filter(fn ($credit) => $credit->readingLog?->date_read?->toDateString() === $today)
            ->mapWithKeys(fn ($credit) => [$credit->readingLog->book_id.'-'.$credit->readingLog->chapter => true]);
        $unlinked = $this->plans->getUnlinkedTodayChapterKeys($user, $subscription->id, $reading['chapters']);
        $chapters = array_map(function (array $chapter) use ($unlinked, $creditedToday): array {
            $bookId = (int) $chapter['book_id'];
            $number = (int) $chapter['chapter'];

            return [
                'book_id' => $bookId,
                'book_name' => $this->bible->getBibleBook($bookId, app()->getLocale(), true)['name'] ?? (string) $chapter['book_name'],
                'chapter' => $number,
                'completed' => $chapter['completed'],
                'credited_elsewhere' => ! $chapter['completed'] && $creditedToday->has($bookId.'-'.$number),
                'logged_today' => in_array($bookId.'-'.$number, $unlinked, true),
            ];
        }, $reading['chapters']);
        $nextDay = $reading['all_completed'] && ! $finished ? $subscription->getDayNumber() : null;
        $excluded = [];
        $actionDay = $nextDay ?? $displayDay;
        $excludedDays = $finished ? [] : [$actionDay, $plan->getNextDayNumber($actionDay)];
        foreach ($excludedDays as $day) {
            foreach (($plan->getDayReading($day ?? 0)['chapters'] ?? []) as $chapter) {
                $excluded[] = $chapter['book_id'].'-'.$chapter['chapter'];
            }
        }

        return [
            'name' => app()->getLocale() === 'fr' && Lang::has('reader.plans.'.$plan->slug.'.name', 'fr') ? __('reader.plans.'.$plan->slug.'.name') : $plan->getShortName(),
            'day' => $displayDay,
            'slug' => $plan->slug,
            'chapters' => $chapters,
            'complete' => $reading['all_completed'],
            'next_day' => $nextDay,
            'url' => route('plans.today', ['plan' => $plan, 'day' => $nextDay ?? $displayDay]),
            'subscription_id' => $subscription->id,
            'excluded_keys' => array_values(array_unique($excluded)),
        ];
    }
}

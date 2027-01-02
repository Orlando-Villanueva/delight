<?php

namespace App\Services;

use App\Models\ReadingLog;
use App\Models\ReadingPlan;
use App\Models\ReadingPlanDayCompletion;
use App\Models\ReadingPlanSubscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReadingPlanService
{
    public function __construct(
        private ReadingLogService $readingLogService,
        private ReadingCalendarService $readingCalendar
    ) {}

    /**
     * Get today's unlinked chapter keys for unfinished plan chapters.
     *
     * Finds reading logs from today that match the given chapters but are NOT
     * yet linked to the specified subscription (they may be linked to other
     * subscriptions or completely unlinked).
     *
     * @return array<int, string>
     */
    public function getUnlinkedTodayChapterKeys(User $user, int $subscriptionId, array $chapters): array
    {
        $chapters = array_filter($chapters, fn (array $chapter): bool => ! $chapter['completed']);
        if (empty($chapters)) {
            return [];
        }

        $query = ReadingLog::where('user_id', $user->id)
            ->whereDate('date_read', $this->readingCalendar->todayFor($user)->toMutable())
            ->whereDoesntHave('planCompletions', function ($query) use ($subscriptionId) {
                $query->where('reading_plan_subscription_id', $subscriptionId);
            })
            ->where(function ($query) use ($chapters) {
                foreach ($chapters as $chapter) {
                    $query->orWhere(function ($query) use ($chapter) {
                        $query->where('book_id', $chapter['book_id'])
                            ->where('chapter', $chapter['chapter']);
                    });
                }
            })
            ->select(['book_id', 'chapter'])
            ->distinct()
            ->get();

        return $query->map(fn ($log) => $log->book_id.'-'.$log->chapter)->unique()->values()->toArray();
    }

    public function catalogue(User $user): array
    {
        $plans = ReadingPlan::active()->availableTo($user)->get();
        $subscriptions = $user->readingPlanSubscriptions()
            ->whereIn('reading_plan_id', $plans->pluck('id'))
            ->with(['plan', 'dayCompletions.readingLog:id,book_id,chapter'])
            ->get()
            ->keyBy('reading_plan_id');

        return [$plans, $subscriptions];
    }

    /**
     * Subscribe a user to a reading plan.
     * Deactivates any other active subscriptions for the user.
     */
    public function subscribe(User $user, ReadingPlan $plan, ?Carbon $startDate = null, ?int $startDay = null): ReadingPlanSubscription
    {
        if (! $plan->isAvailableTo($user)) {
            throw new AuthorizationException('This plan is not available for your selected canon.');
        }

        return DB::transaction(function () use ($user, $plan, $startDate, $startDay) {
            $resolvedStartDay = $plan->getValidDayNumber($startDay, $plan->getFirstDayNumber());

            // Deactivate all existing subscriptions for this user
            ReadingPlanSubscription::where('user_id', $user->id)
                ->update(['is_active' => false]);

            $subscription = ReadingPlanSubscription::firstOrNew([
                'user_id' => $user->id,
                'reading_plan_id' => $plan->id,
            ]);

            if (! $subscription->exists) {
                $subscription->started_at = $startDate ?? $this->readingCalendar->todayFor($user)->toMutable();
                $subscription->start_day = $resolvedStartDay;
            }

            $subscription->is_active = true;
            $subscription->save();

            return $subscription;
        });
    }

    /**
     * Unsubscribe a user from a reading plan.
     */
    public function unsubscribe(User $user, ReadingPlan $plan): bool
    {
        $subscription = $this->getSubscription($user, $plan);
        if (! $subscription) {
            return false;
        }

        $deleted = $this->removeSubscription($subscription);
        $this->autoActivateLoneSubscription($user);

        return $deleted;
    }

    public function removeSubscription(ReadingPlanSubscription $subscription): bool
    {
        return DB::transaction(function () use ($subscription): bool {
            // A retained reading should not start an independent sequence when its plan is removed.
            $links = $subscription->dayCompletions();
            DB::table('reading_logs')->where('user_id', $subscription->user_id)
                ->whereIn('id', $links->select('reading_log_id')->toBase())
                ->update(['was_plan_reading' => true]);
            $subscription->dayCompletions()->delete();

            return (bool) $subscription->delete();
        });
    }

    /**
     * Auto-activate a user's subscription if they have exactly one and it's inactive.
     * This prevents the scenario of having a single paused plan with nothing active.
     */
    public function autoActivateLoneSubscription(User $user): ?ReadingPlanSubscription
    {
        $subscriptions = ReadingPlanSubscription::where('user_id', $user->id)
            ->with('plan')
            ->get();

        // Only auto-activate if there's exactly one subscription and it's inactive
        if ($subscriptions->count() === 1 && ! $subscriptions->first()->is_active) {
            $subscription = $subscriptions->first();

            if (! $subscription->plan || ! $subscription->plan->isAvailableTo($user)) {
                return null;
            }

            $subscription->update(['is_active' => true]);

            return $subscription->fresh();
        }

        return null;
    }

    /**
     * Pause the user's active Catholic canonical subscription when their selected canon no longer supports it.
     */
    public function pauseActiveCatholicCanonicalPlan(User $user): bool
    {
        return ReadingPlanSubscription::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereHas('plan', fn ($query) => $query->where('slug', 'catholic-canonical'))
            ->update(['is_active' => false]) > 0;
    }

    /**
     * Resolve the destination for Reading Plans navigation.
     */
    public function getSmartPlansUrl(User $user): string
    {
        $activeSubscription = $user->activeReadingPlan();

        if ($activeSubscription?->plan?->isAvailableTo($user)) {
            return route('plans.today', $activeSubscription->plan);
        }

        return route('plans.index');
    }

    /**
     * Render the OOB fragment for updating Reading Plans navigation links.
     */
    public function getPlansNavigationFragment(User $user): string
    {
        return view('partials.plans-nav-oob', [
            'smartPlansUrl' => $this->getSmartPlansUrl($user),
        ])->render();
    }

    /**
     * Get the user's subscription for a specific plan.
     */
    public function getSubscription(User $user, ReadingPlan $plan): ?ReadingPlanSubscription
    {
        return ReadingPlanSubscription::where('user_id', $user->id)
            ->where('reading_plan_id', $plan->id)
            ->first();
    }

    /**
     * Activate a subscription, deactivating any other active subscriptions for the user.
     */
    public function activate(ReadingPlanSubscription $subscription): ReadingPlanSubscription
    {
        if (! $subscription->plan->isAvailableTo($subscription->user)) {
            throw new AuthorizationException('This plan is not available for your selected canon.');
        }

        return DB::transaction(function () use ($subscription) {
            // Deactivate all subscriptions for this user
            ReadingPlanSubscription::where('user_id', $subscription->user_id)
                ->update(['is_active' => false]);

            // Activate the specified subscription
            $subscription->update(['is_active' => true]);

            return $subscription->fresh();
        });
    }

    /**
     * Get today's reading for a subscription with completion status.
     */
    public function getTodaysReadingWithStatus(
        ReadingPlanSubscription $subscription,
        ?int $dayNumber = null
    ): ?array {
        $dayNumber = $dayNumber ?? $subscription->getDayNumber();
        $reading = $subscription->getTodaysReading($dayNumber);

        if (! $reading) {
            return null;
        }

        $chapters = $reading['chapters'] ?? [];
        $completedChapters = $this->getCompletedChaptersForDay(
            $subscription,
            $chapters,
            $dayNumber
        );

        // Attach completion status to each chapter
        $chaptersWithStatus = array_map(function ($chapter) use ($completedChapters) {
            $key = $chapter['book_id'].'-'.$chapter['chapter'];

            return array_merge($chapter, [
                'completed' => in_array($key, $completedChapters),
            ]);
        }, $chapters);

        return [
            'day' => $reading['day'],
            'label' => $reading['label'],
            'chapters' => $chaptersWithStatus,
            'all_completed' => count($completedChapters) === count($chapters),
            'completed_count' => count($completedChapters),
            'total_count' => count($chapters),
        ];
    }

    /**
     * Get completed chapter keys for given chapters on a plan day.
     *
     * @return array<string> Array of "book_id-chapter" keys
     */
    public function getCompletedChaptersForDay(
        ReadingPlanSubscription $subscription,
        array $chapters,
        int $dayNumber
    ): array {
        if (empty($chapters)) {
            return [];
        }

        // Query junction table to find completed chapters for this plan day
        $completedLogs = ReadingPlanDayCompletion::where('reading_plan_subscription_id', $subscription->id)
            ->where('reading_plan_day', $dayNumber)
            ->with('readingLog:id,book_id,chapter')
            ->get()
            ->map(fn ($completion) => $completion->readingLog)
            ->filter(); // Remove any nulls from deleted logs

        $completedKeys = $completedLogs->map(fn ($log) => $log->book_id.'-'.$log->chapter)->toArray();

        // Filter to only chapters in our list
        $relevantKeys = [];
        foreach ($chapters as $chapter) {
            $key = $chapter['book_id'].'-'.$chapter['chapter'];
            if (in_array($key, $completedKeys)) {
                $relevantKeys[] = $key;
            }
        }

        return $relevantKeys;
    }

    /**
     * Log a single chapter from a reading plan.
     */
    public function logChapter(
        User $user,
        ReadingPlanSubscription $subscription,
        int $dayNumber,
        array $chapter,
        Carbon $date,
        bool $resetCache = true,
        bool $evaluateAchievements = true
    ): ReadingLogResult {
        $bookId = $chapter['book_id'];
        $chapterNum = $chapter['chapter'];

        // Find existing log for this chapter on this date
        $existingLog = ReadingLog::where('user_id', $user->id)
            ->where('book_id', $bookId)
            ->where('chapter', $chapterNum)
            ->whereDate('date_read', $date)
            ->first();

        if ($existingLog) {
            $readingLog = $existingLog;
            $result = new ReadingLogResult($readingLog, collect());
        } else {
            // Create new reading log (without plan fields on the log itself)
            $result = $this->readingLogService->logReadingWithResult($user, [
                'book_id' => $bookId,
                'chapter' => $chapterNum,
                'date_read' => $date->toDateString(),
            ], $evaluateAchievements);
            $readingLog = $result->log;
        }

        // Link to plan via junction table (updateOrCreate to avoid duplicates)
        ReadingPlanDayCompletion::updateOrCreate(
            [
                'reading_log_id' => $readingLog->id,
                'reading_plan_subscription_id' => $subscription->id,
            ],
            [
                'reading_plan_day' => $dayNumber,
            ]
        );

        if ($resetCache) {
            $subscription->resetCompletedDaysCountCache();
        }

        return $result;
    }

    /**
     * Log all chapters from a reading plan day.
     */
    public function logAllChapters(
        User $user,
        ReadingPlanSubscription $subscription,
        int $dayNumber,
        array $chapters,
        Carbon $date
    ): Collection {
        $logged = collect();

        foreach ($chapters as $chapter) {
            $result = $this->logChapter($user, $subscription, $dayNumber, $chapter, $date, resetCache: false, evaluateAchievements: false);
            $logged->push($result);
        }

        if ($logged->contains(fn (ReadingLogResult $result): bool => $result->log->wasRecentlyCreated)) {
            $achievementResult = $this->readingLogService->evaluateAchievements($user);
            $lastKey = $logged->keys()->last();
            $lastResult = $logged->get($lastKey);

            $logged->put($lastKey, new ReadingLogResult(
                $lastResult->log,
                $achievementResult['awarded_achievements'],
                $logged->contains(fn (ReadingLogResult $result): bool => $result->isFirstReadingOfDay)
            ));
        }

        $subscription->resetCompletedDaysCountCache();

        return $logged;
    }
}

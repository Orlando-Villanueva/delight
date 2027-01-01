<?php

namespace App\Services;

use App\Models\AnnualRecap;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

class AnnualRecapService
{
    public const int VUE_RECAP_YEAR = 2026;

    public function __construct(
        private BibleReferenceService $bibleService,
        private ReadingCalendarService $readingCalendar
    ) {}

    /**
     * Get the full annual recap for a user for a specific year.
     */
    public function getRecap(User $user, int $year): array
    {
        if ($year === self::VUE_RECAP_YEAR) {
            return $this->getVueRecap($user)['stats'];
        }

        return $this->recapForDate($user, $year, $this->readingCalendar->nowFor($user));
    }

    /**
     * A first visit has no snapshot row to lock. Read the account calendar under
     * the same lock as invalidation so a concurrent timezone change cannot freeze a preview.
     *
     * @return array{account: User, now: CarbonInterface, stats: array}
     */
    public function getVueRecap(User $user, bool $markSeen = false): array
    {
        return DB::transaction(function () use ($user, $markSeen): array {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            $now = $this->recapNow($account);
            $stats = $this->recapForDate($account, self::VUE_RECAP_YEAR, $now);

            if ($markSeen && $stats !== [] && $now->year > self::VUE_RECAP_YEAR
                && ! $this->usesTestDate() && ! $account->recap_2026_final_seen) {
                $user->forceFill(['recap_2026_final_seen' => true])->saveQuietly();
            }

            return ['account' => $account, 'now' => $now, 'stats' => $stats];
        }, 3);
    }

    private function recapForDate(User $user, int $year, CarbonInterface $accountNow): array
    {
        if ($year === self::VUE_RECAP_YEAR && $this->usesTestDate()) {
            return $this->normalizeRecap($this->calculateRecap($user, $year, $accountNow));
        }

        return $year >= $accountNow->year
            ? $this->getLiveRecap($user, $year, $accountNow)
            : $this->getArchivedRecap($user, $year, $accountNow);
    }

    private function getArchivedRecap(User $user, int $year, CarbonInterface $accountNow): array
    {
        $existingRecap = AnnualRecap::query()
            ->where('user_id', $user->id)
            ->where('year', $year)
            ->first();

        if ($existingRecap) {
            $snapshot = $existingRecap->snapshot ?? [];
            if ($year === self::VUE_RECAP_YEAR && $snapshot !== [] && ! isset($snapshot['bible_completion'])) {
                $logs = $user->readingLogs()->inRecapYear($year)->get(['book_id', 'chapter']);
                $snapshot['bible_completion'] = $this->bibleCompletion($user, $logs);
                AnnualRecap::query()->whereKey($existingRecap->id)
                    ->update(['snapshot->bible_completion' => $snapshot['bible_completion']]);
            }

            return $this->normalizeRecap($snapshot);
        }

        $recap = $this->calculateRecap($user, $year, $accountNow);

        if (! empty($recap)) {
            $created = AnnualRecap::query()->updateOrCreate(
                ['user_id' => $user->id, 'year' => $year],
                ['snapshot' => $recap, 'generated_at' => now()],
            );

            if ($year === self::VUE_RECAP_YEAR) {
                return $this->normalizeRecap($created->snapshot);
            }
        }

        return $this->normalizeRecap($recap);
    }

    /**
     * Invalidate derived recap data for the supplied years.
     */
    public function invalidateForYears(User $user, int ...$years): void
    {
        if ($years !== [] && min($years) < self::VUE_RECAP_YEAR
            && $this->readingCalendar->nowFor($user)->year >= self::VUE_RECAP_YEAR) {
            $years[] = self::VUE_RECAP_YEAR;
        }

        foreach (array_unique($years) as $year) {
            if ($year === self::VUE_RECAP_YEAR) {
                DB::transaction(function () use ($user, $year): void {
                    User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);
                    $this->forgetRecap($user, $year);
                }, 3);
            } else {
                $this->forgetRecap($user, $year);
            }
        }
    }

    private function forgetRecap(User $user, int $year): void
    {
        Cache::forget(self::cacheKeyFor($user, $year));
        $user->annualRecaps()->where('year', $year)->delete();
    }

    public static function cacheKeyFor(User $user, int $year): string
    {
        $key = "user_annual_recap_{$user->id}_{$year}";

        return $year === self::VUE_RECAP_YEAR ? "{$key}_dated_coverage" : $key;
    }

    public function recapNow(User $user): CarbonInterface
    {
        $now = $this->readingCalendar->nowFor($user);
        $testDate = config('app.recap_test_date');

        if ($this->usesTestDate() && is_string($testDate)) {
            return Carbon::createFromFormat('!Y-m-d', $testDate, $now->getTimezone());
        }

        return $now;
    }

    public function usesTestDate(): bool
    {
        return app()->environment('local', 'staging') && filled(config('app.recap_test_date'));
    }

    public function isVueRecapAvailable(CarbonInterface $now): bool
    {
        return $now->toDateString() >= self::VUE_RECAP_YEAR.'-12-21';
    }

    /**
     * Get the seasonal dashboard card state for the annual recap.
     */
    public function getDashboardCardState(?CarbonInterface $now = null): array
    {
        $now = $now?->copy() ?? now();
        $year = $now->year;
        $timezone = $now->getTimezone();
        $start = Carbon::create($year, 12, $year === self::VUE_RECAP_YEAR ? 21 : 1, 0, 0, 0, $timezone)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31, 0, 0, 0, $timezone)->endOfDay();
        $windowEnd = $yearEnd->copy()->addWeek();

        if (! $now->between($start, $windowEnd)) {
            $previousYear = $year - 1;
            $previousStart = Carbon::create($previousYear, 12, $previousYear === self::VUE_RECAP_YEAR ? 21 : 1, 0, 0, 0, $timezone)->startOfDay();
            $previousYearEnd = Carbon::create($previousYear, 12, 31, 0, 0, 0, $timezone)->endOfDay();
            $previousWindowEnd = $previousYearEnd->copy()->addWeek();

            if ($now->between($previousStart, $previousWindowEnd)) {
                $year = $previousYear;
                $start = $previousStart;
                $yearEnd = $previousYearEnd;
                $windowEnd = $previousWindowEnd;
            }
        }

        $isInWindow = $now->between($start, $windowEnd);
        $viewExists = $year === self::VUE_RECAP_YEAR || View::exists("annual-recap.{$year}.show");
        $labelEnd = $now->lt($yearEnd) ? $now : $yearEnd;
        $isFinal = $now->gt($yearEnd);

        return [
            'show' => $isInWindow && $viewExists,
            'year' => $year,
            'end_label' => $labelEnd->format('M j, Y'),
            'is_final' => $isFinal,
        ];
    }

    private function getLiveRecap(User $user, int $year, CarbonInterface $accountNow): array
    {
        if ($year !== $accountNow->year) {
            return $this->normalizeRecap($this->calculateRecap($user, $year, $accountNow));
        }

        $cacheKey = self::cacheKeyFor($user, $year);
        $ttl = $accountNow->endOfDay();

        return $this->normalizeRecap(
            Cache::remember($cacheKey, $ttl, fn () => $this->calculateRecap($user, $year, $accountNow))
        );
    }

    private function calculateRecap(User $user, int $year, CarbonInterface $accountNow): array
    {
        $timezone = $accountNow->getTimezone();
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, $timezone)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31, 0, 0, 0, $timezone)->endOfDay();
        $userStart = Carbon::parse($user->created_at)->setTimezone($timezone)->startOfDay();
        $today = $accountNow->copy()->startOfDay();
        $firstLogDate = $user->readingLogs()
            ->inRecapYear($year)
            ->min('date_read');

        if (! $firstLogDate) {
            return [];
        }

        $logStart = Carbon::parse($firstLogDate, $timezone)->startOfDay();
        $earliestStart = $logStart->lt($userStart) ? $logStart : $userStart;
        $effectiveStart = $earliestStart->gt($yearStart) ? $earliestStart : $yearStart;
        $effectiveEnd = $year === $today->year ? $today : $yearEnd;

        if ($effectiveEnd->lt($effectiveStart)) {
            return [];
        }

        // Get all logs for the recap window
        $logs = $user->readingLogs()
            ->where('date_read', '>=', $effectiveStart->toDateString())
            ->where('date_read', '<', $effectiveEnd->copy()->addDay()->toDateString())
            ->get();

        if ($logs->isEmpty()) {
            return [];
        }

        $recap = [
            'year' => $year,
            'total_chapters_read' => $logs->count(),
            'active_days_count' => $logs->pluck('date_read')->unique()->count(),
            'yearly_streak' => $this->calculateYearlyStreak($logs),
            'top_books' => $this->calculateTopBooks($user, $logs),
            'books_completed_count' => $year === self::VUE_RECAP_YEAR
                ? $this->calculateDatedBookCompletions($user, $logs, $effectiveStart, $effectiveEnd)
                : $this->calculateBooksCompleted($user, $year, $effectiveStart, $effectiveEnd),
            'reader_personality' => $this->determineReaderPersonality($logs, $year, $effectiveStart, $effectiveEnd),
            'heatmap_data' => $this->generateHeatmapData($logs),
            'first_reading' => $logs->sortBy('date_read')->first()?->date_read,
            'last_reading' => $logs->sortByDesc('date_read')->first()?->date_read,
        ];

        if ($year === self::VUE_RECAP_YEAR) {
            $recap['bible_completion'] = $this->bibleCompletion($user, $logs);
            $recap['books_read_count'] = $logs
                ->filter(fn ($log): bool => $this->bibleService->validateChapterNumber(
                    (int) $log->book_id,
                    (int) $log->chapter,
                    $user->includesDeuterocanonicalBooks()
                ))
                ->pluck('book_id')->unique()->count();
            $recap['through_date'] = $effectiveEnd->toDateString();
            $recap['highlight'] = $this->selectHighlight($recap, $effectiveStart, $effectiveEnd);
        }

        return $recap;
    }

    /**
     * Each dated log is unique per account, book, chapter and reading day.
     * Include unread chapters so repeats only advance the next unfinished pass.
     */
    private function bibleCompletion(User $user, Collection $logs): float
    {
        $counts = [];
        foreach ($this->bibleService->listBibleBooks(includeDeuterocanonical: $user->includesDeuterocanonicalBooks()) as $book) {
            $counts[$book['id']] = array_fill(1, $book['chapters'], 0);
        }

        foreach ($logs as $log) {
            if (isset($counts[$log->book_id][$log->chapter])) {
                $counts[$log->book_id][$log->chapter]++;
            }
        }

        $chapters = array_merge(...array_values($counts));
        $passes = min($chapters);
        $next = count(array_filter($chapters, fn (int $count): bool => $count > $passes));

        return 100 * $passes + min(99.9, round(100 * $next / count($chapters), 1));
    }

    /**
     * Count whole-book passes on the date each chapter reaches the same occurrence number.
     * Earlier readings contribute to a pass, but only completion dates in the recap window count.
     */
    private function calculateDatedBookCompletions(
        User $user,
        Collection $logs,
        CarbonInterface $start,
        CarbonInterface $end
    ): int {
        $chapterCounts = collect($this->bibleService->listBibleBooks(
            includeDeuterocanonical: $user->includesDeuterocanonicalBooks()
        ))->pluck('chapters', 'id')->only($logs->pluck('book_id')->unique()->all());
        $chapterOccurrences = [];
        $chaptersReached = [];
        $completions = 0;
        $rows = $user->readingLogs()
            ->whereIn('book_id', $chapterCounts->keys())
            ->where('date_read', '<=', $end->toDateString())
            ->orderBy('date_read')
            ->orderBy('id')
            ->cursor();

        foreach ($rows as $row) {
            $book = $row->book_id;
            $chapter = $row->chapter;
            if ($chapter < 1 || $chapter > $chapterCounts[$book]) {
                continue;
            }

            $pass = ($chapterOccurrences[$book][$chapter] ?? 0) + 1;
            $chapterOccurrences[$book][$chapter] = $pass;
            $reached = ($chaptersReached[$book][$pass] ?? 0) + 1;
            $chaptersReached[$book][$pass] = $reached;

            if ($reached === $chapterCounts[$book] && $row->date_read->toDateString() >= $start->toDateString()) {
                $completions++;
            }
        }

        return $completions;
    }

    /**
     * @return array{type: string, count: int, month?: int}
     */
    private function selectHighlight(array $recap, CarbonInterface $start, CarbonInterface $end): array
    {
        $streak = $recap['yearly_streak']['count'];
        $completions = $recap['books_completed_count'];
        $breadth = $recap['books_read_count'];
        $activeDays = $recap['active_days_count'];

        // Compare unlike achievements by milestone tier, then use a stable tie order.
        $achievements = ['streak' => $streak, 'book_completions' => $completions, 'books_read' => $breadth];
        foreach ([[180, 40, 50], [90, 20, 35]] as $tier) {
            foreach (array_combine(array_keys($achievements), $tier) as $type => $threshold) {
                if ($achievements[$type] >= $threshold) {
                    return ['type' => $type, 'count' => $achievements[$type]];
                }
            }
        }

        $monthCounts = collect(array_keys($recap['heatmap_data']))
            ->countBy(fn (string $date): int => (int) substr($date, 5, 2))
            ->sortDesc();
        $availableMonths = $end->month - $start->month + 1;

        $bestMonth = $monthCounts->first();
        $nextMonth = $monthCounts->values()->get(1, 0);

        return match (true) {
            $availableMonths >= 6 && $monthCounts->count() === $availableMonths => [
                'type' => 'reading_every_month', 'count' => $availableMonths,
            ],
            $streak >= 14 => ['type' => 'streak', 'count' => $streak],
            $completions > 0 => ['type' => 'book_completions', 'count' => $completions],
            $monthCounts->count() >= 2 && $bestMonth >= 5 && $bestMonth >= $nextMonth + 2 && $bestMonth * 4 >= $activeDays => [
                'type' => 'standout_month', 'count' => $bestMonth, 'month' => $monthCounts->keys()->first(),
            ],
            default => ['type' => 'active_days', 'count' => $activeDays],
        };
    }

    private function normalizeRecap(array $recap): array
    {
        if (empty($recap)) {
            return [];
        }

        $recap['top_books'] = collect($recap['top_books'] ?? []);

        return $recap;
    }

    /**
     * Calculate the longest streak within the given logs.
     * Assumes logs are already filtered by the target year.
     * Returns ['count' => int, 'start' => ?string, 'end' => ?string]
     */
    private function calculateYearlyStreak(Collection $logs): array
    {
        $dates = $logs->pluck('date_read')
            ->map(fn ($date) => Carbon::parse($date)->startOfDay()->format('Y-m-d'))
            ->unique()
            ->sort()
            ->values()
            ->map(fn ($date) => Carbon::parse($date));

        if ($dates->isEmpty()) {
            return [
                'count' => 0,
                'start' => null,
                'end' => null,
            ];
        }

        $maxStreak = 1;
        $currentStreak = 1;

        $currentStreakStart = $dates->first();
        $currentStreakEnd = $dates->first();

        $bestStreakStart = $dates->first();
        $bestStreakEnd = $dates->first();

        $previousDate = $dates->first();

        foreach ($dates->skip(1) as $date) {
            if ((int) $previousDate->diffInDays($date) === 1) {
                $currentStreak++;
                $currentStreakEnd = $date;
            } else {
                // Check if previous streak was the best so far
                if ($currentStreak > $maxStreak) {
                    $maxStreak = $currentStreak;
                    $bestStreakStart = $currentStreakStart;
                    $bestStreakEnd = $currentStreakEnd;
                }

                // Reset
                $currentStreak = 1;
                $currentStreakStart = $date;
                $currentStreakEnd = $date;
            }
            $previousDate = $date;
        }

        // Final check after loop
        if ($currentStreak > $maxStreak) {
            $maxStreak = $currentStreak;
            $bestStreakStart = $currentStreakStart;
            $bestStreakEnd = $currentStreakEnd;
        }

        return [
            'count' => $maxStreak,
            'start' => $bestStreakStart?->format('M j'),
            'end' => $bestStreakEnd?->format('M j'),
        ];
    }

    /**
     * Identify the books with the most chapters read.
     */
    private function calculateTopBooks(User $user, Collection $logs, int $limit = 3): Collection
    {
        if ($logs->isEmpty()) {
            return collect();
        }

        $includeDeuterocanonical = $user->includesDeuterocanonicalBooks();
        $visibleLogs = $logs->filter(
            fn ($log): bool => $this->bibleService->validateChapterNumber(
                (int) $log->book_id,
                (int) $log->chapter,
                $includeDeuterocanonical
            )
        );

        return $visibleLogs->groupBy('book_id')
            ->sortByDesc(fn ($group) => $group->count())
            ->take($limit)
            ->map(function ($group, $bookId) {
                return [
                    'id' => $bookId,
                    'name' => $this->bibleService->getLocalizedBookName($bookId, includeDeuterocanonical: true),
                    'count' => $group->count(),
                ];
            })
            ->values();
    }

    /**
     * Calculate how many books were completed in the recap window.
     * Uses BookProgress but filters by last_updated in the effective window.
     * Note: This is an approximation as BookProgress only stores "last_updated",
     * but for a recap it's a "good enough" proxy for recent achievements.
     */
    private function calculateBooksCompleted(
        User $user,
        int $year,
        CarbonInterface $effectiveStart,
        CarbonInterface $effectiveEnd
    ): int {
        $databaseTimezone = config('app.timezone');

        return $user->bookProgress()
            ->where('is_completed', true)
            ->whereBetween('last_updated', [
                $effectiveStart->copy()->setTimezone($databaseTimezone),
                $effectiveEnd->copy()->setTimezone($databaseTimezone),
            ])
            ->count();
    }

    /**
     * Determine a fun personality type based on reading habits.
     * Uses percentage-based thresholds to account for partial years.
     */
    private function determineReaderPersonality(
        Collection $logs,
        int $year,
        CarbonInterface $effectiveStart,
        CarbonInterface $effectiveEnd
    ): array {
        // Calculate available days based on the effective window (signup or year start).
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, $effectiveStart->getTimezone());
        $availableDays = $effectiveEnd->lt($effectiveStart)
            ? 0
            : $effectiveStart->diffInDays($effectiveEnd) + 1;

        $windowedCount = $logs->count();
        $windowedUniqueDays = $logs->pluck('date_read')->unique()->count();

        // Calculate consistency rate and chapters per day within the effective window.
        $consistencyRate = $availableDays > 0 ? $windowedUniqueDays / $availableDays : 0;
        $chaptersPerDay = $windowedUniqueDays > 0 ? $windowedCount / $windowedUniqueDays : 0;

        $yearEnd = Carbon::create($year, 12, 31, 0, 0, 0, $effectiveEnd->getTimezone());
        $isPartialYear = $effectiveStart->gt($yearStart) || $effectiveEnd->lt($yearEnd);
        $monthsAvailable = $isPartialYear ? (int) ceil($availableDays / 30) : 12;

        // 1. Daily Devotee: ≥80% consistency
        if ($consistencyRate >= 0.80) {
            $name = 'Daily Devotee';
            $description = $isPartialYear
                ? "In just {$monthsAvailable} months, you made the Word a daily habit."
                : 'Your consistency is inspiring. You made the Word a daily habit.';
            $stats = round($consistencyRate * 100).'% consistency';
        } elseif ($consistencyRate >= 0.55) {
            // 2. Faithful Follower: ≥55% consistency
            $name = 'Faithful Follower';
            $description = $isPartialYear
                ? 'You showed up consistently since you started tracking. Well done!'
                : 'You showed up consistently throughout the year. Well done!';
            $stats = round($consistencyRate * 100).'% consistency';
        } elseif ($chaptersPerDay >= 2.0) {
            // 3. Deep Diver: ≥2 chapters per active day
            $name = 'Deep Diver';
            $description = 'When you read, you go deep. You cover a lot of ground in each sitting.';
            $stats = round($chaptersPerDay, 1).' chapters / day';
        } else {
            // 4. Weekend Warrior: Reads mostly on Sat/Sun
            $weekendReads = $logs->filter(function ($log) {
                $dayOfWeek = Carbon::parse($log->date_read)->dayOfWeek;

                return $dayOfWeek === Carbon::SATURDAY || $dayOfWeek === Carbon::SUNDAY;
            })->count();

            if ($windowedCount > 20 && ($weekendReads / $windowedCount) > 0.4) {
                $name = 'Weekend Warrior';
                $description = 'You prefer to spend your weekends soaking in the Scriptures.';
                $stats = $weekendReads.' weekend chapters';
            } else {
                // Default: Steady Seeker
                $name = 'Steady Seeker';
                $description = 'You are on a journey, seeking God at your own steady pace.';
                $stats = $windowedUniqueDays.' active days';
            }
        }

        return [
            'name' => $name,
            'description' => $description,
            'stats' => $stats,
        ];
    }

    /**
     * Generate simple daily counts for a heatmap.
     */
    private function generateHeatmapData(Collection $logs): array
    {
        return $logs->groupBy(fn ($log) => Carbon::parse($log->date_read)->format('Y-m-d'))
            ->map(fn ($group) => $group->count())
            ->toArray();
    }
}

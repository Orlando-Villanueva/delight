<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

class HomeSuggestionService
{
    public function __construct(
        private BibleReferenceService $bible,
        private ReadingCalendarService $calendar,
    ) {}

    /**
     * @param  list<string>  $excludedKeys
     * @return array{suggestions: list<array{book_id: int, book_name: string, chapter: int}>, returning: bool, last: ?string, first: bool, recent_book_ids: list<int>}
     */
    public function forUser(User $user, array $excludedKeys = []): array
    {
        $today = $this->calendar->todayFor($user);
        $todayDate = $today->toDateString();
        $oldestActiveDate = $today->subDays(14)->toDateString();
        $locale = app()->getLocale();
        $books = collect($this->bible->listBibleBooks(locale: $locale, includeDeuterocanonical: $user->includesDeuterocanonicalBooks()))->keyBy('id');
        $states = [];
        $firstBookCutoff = null;
        $todayKeys = array_fill_keys($excludedKeys, true);
        $firstBooks = [];
        $recentBooks = [];
        $last = null;
        $lastIndependent = false;
        $order = 0;

        $logs = $user->readingLogs()->select(['id', 'book_id', 'chapter', 'date_read', 'created_at', 'was_plan_reading'])
            ->withExists('planCompletions')
            ->whereNotNull('date_read')
            ->where('date_read', '<', $today->addDay()->toDateString())
            ->orderBy('date_read')->orderBy('created_at')->orderBy('id')->toBase()->cursor();

        foreach ($logs as $log) {
            $order++;
            $date = substr((string) $log->date_read, 0, 10);
            $firstBookCutoff ??= CarbonImmutable::parse($date, $today->getTimezone())->addDays(14)->toDateString();
            $last = $log;
            $lastIndependent = ! (bool) $log->was_plan_reading && ! (bool) $log->plan_completions_exists;
            $bookId = (int) $log->book_id;
            $chapter = (int) $log->chapter;
            if ($date === $todayDate) {
                $todayKeys["{$bookId}-{$chapter}"] = true;
            }
            $recentBooks = array_values(array_filter($recentBooks, fn (int $id): bool => $id !== $bookId));
            array_unshift($recentBooks, $bookId);
            $recentBooks = array_slice($recentBooks, 0, 3);

            if (! $lastIndependent) {
                continue;
            }

            if (! isset($states[$bookId])) {
                if (count($firstBooks) < 2 && $date <= $firstBookCutoff) {
                    $firstBooks[] = $bookId;
                }
                $states[$bookId] = ['first' => $date, 'run' => 0, 'chapter' => null, 'count' => 0];
            }

            $state = &$states[$bookId];
            $state['count']++;
            $state['run'] = $chapter === $state['chapter'] + 1 ? $state['run'] + 1 : 1;
            $state['chapter'] = $chapter;
            $state['date'] = $date;
            $state['order'] = $order;
            unset($state);
        }

        $returning = $last !== null && substr((string) $last->date_read, 0, 10) < $oldestActiveDate;
        $candidates = [];
        foreach ($states as $bookId => $state) {
            $book = $books->get($bookId);
            $next = $state['chapter'] + 1;
            if (! $book || $next > $book['chapters'] || isset($todayKeys["{$bookId}-{$next}"])) {
                continue;
            }

            $established = $state['run'] >= 2;
            $exception = in_array($bookId, $firstBooks, true) && $state['count'] === 1 && $state['first'] >= $oldestActiveDate;
            if ($returning) {
                if (! $lastIndependent || (int) $last->book_id !== $bookId || ! $established) {
                    continue;
                }
            } elseif ($state['date'] < $oldestActiveDate || (! $established && ! $exception)) {
                continue;
            }

            $candidates[] = [
                'suggestion' => ['book_id' => (int) $bookId, 'book_name' => $book['name'], 'chapter' => $next],
                'established' => $established,
                'final' => $next === $book['chapters'],
                'run' => $state['run'],
                'date' => $state['date'],
                'order' => $state['order'],
            ];
        }

        usort($candidates, fn (array $a, array $b): int => [$b['established'], $b['final'], $b['run'], $b['date'], $b['order']] <=> [$a['established'], $a['final'], $a['run'], $a['date'], $a['order']]);

        $lastText = null;
        if ($last && $this->bible->validateBookId((int) $last->book_id, true)) {
            $lastText = $this->bible->getLocalizedBookName((int) $last->book_id, $locale, true).' '.$last->chapter;
        }

        return [
            'suggestions' => array_column(array_slice($candidates, 0, $returning ? 1 : 2), 'suggestion'),
            'returning' => $returning,
            'last' => $lastText,
            'first' => $last === null && ! $user->readingLogs()->whereNotNull('date_read')->exists(),
            'recent_book_ids' => $recentBooks,
        ];
    }
}

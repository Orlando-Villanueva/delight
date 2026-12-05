<?php

namespace App\Http\Controllers;

use App\Models\AnnualRecapMetric;
use App\Models\User;
use App\Services\AnnualRecapService;
use App\Services\BibleReferenceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as BladeView;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AnnualRecapController extends Controller
{
    public function __construct(
        private AnnualRecapService $recapService,
        private BibleReferenceService $bible
    ) {}

    public function show(Request $request, ?int $year = null): BladeView|InertiaResponse|RedirectResponse
    {
        $user = $request->user();
        $now = $this->recapService->recapNow($user);
        $availableYears = array_values(array_filter($this->getAvailableRecapYears(),
            fn (int $available): bool => $available !== AnnualRecapService::VUE_RECAP_YEAR
                || $this->recapService->isVueRecapAvailable($now)
        ));
        abort_if($availableYears === [], 404);

        // Keep latest available recap first in the list.
        $latestYear = $availableYears[0];

        if ($year === null) {
            return redirect()->route('recap.show', ['year' => $latestYear]);
        }

        if (! in_array($year, $availableYears, true)) {
            return redirect()->route('recap.show', ['year' => $latestYear]);
        }

        $stats = $this->recapService->getRecap($request->user(), $year);
        if ($year === AnnualRecapService::VUE_RECAP_YEAR) {
            if ($stats !== [] && $now->year > $year && ! $this->recapService->usesTestDate() && ! $user->recap_2026_final_seen) {
                $user->forceFill(['recap_2026_final_seen' => true])->saveQuietly();
            }

            return $this->vueRecap($user, $year, $stats);
        }

        $view = "annual-recap.{$year}.show";

        // If no stats found (e.g. new user), show a "Not enough data" view or handle in the blade
        return view($view, [
            'stats' => $stats,
            'year' => $year,
            'user' => $request->user(),
            'theme' => 'cosmic',
        ]);
    }

    public function dismiss(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['recap_2026_dismissed' => true])->saveQuietly();

        return redirect()->route('dashboard', status: 303);
    }

    public function track(Request $request): Response
    {
        $event = $request->validate(['event' => 'required|in:open,share_tap,native_handoff,save_initiated,read_today'])['event'];

        AnnualRecapMetric::record(AnnualRecapService::VUE_RECAP_YEAR, $event);

        return response()->noContent();
    }

    private function vueRecap(User $user, int $year, array $stats): InertiaResponse
    {
        $today = $this->recapService->recapNow($user);
        $lastDay = Carbon::create($year, 12, 31, 0, 0, 0, $today->getTimezone());
        $through = $today->lt($lastDay) ? $today : $lastDay;
        $streak = $stats['yearly_streak'] ?? null;
        $date = fn (?string $value): ?string => $value === null ? null : Carbon::createFromFormat('!M j Y', "{$value} {$year}")->toDateString();

        return Inertia::render('AnnualRecap', [
            'year' => $year,
            'through' => $through->toDateString(),
            'isFinal' => $today->year > $year,
            'recap' => $stats === [] ? null : [
                'days' => (int) $stats['active_days_count'],
                'chapters' => (int) $stats['total_chapters_read'],
                'completions' => (int) $stats['books_completed_count'],
                'streak' => [
                    'days' => (int) ($streak['count'] ?? 0),
                    'start' => $date($streak['start'] ?? null),
                    'end' => $date($streak['end'] ?? null),
                ],
                'books' => $stats['top_books']->map(fn (array $book): array => [
                    'id' => (int) $book['id'],
                    'name' => $this->bible->getLocalizedBookName((int) $book['id'], app()->getLocale(), $user->includesDeuterocanonicalBooks()),
                    'chapters' => (int) $book['count'],
                ])->values()->all(),
                'activity' => $stats['heatmap_data'],
            ],
            'archiveUrl' => View::exists('annual-recap.2025.show')
                && $user->readingLogs()->whereBetween('date_read', ['2025-01-01', '2025-12-31'])->exists()
                ? route('recap.show', ['year' => 2025]) : null,
            'eventsUrl' => route('recap.track'),
            'logoUrl' => asset('images/logo-512.png'),
            'shareUrl' => 'https://mydelight.app/?utm_source=delight&utm_medium=share&utm_campaign=annual_recap_'.$year,
        ]);
    }

    private function getAvailableRecapYears(): array
    {
        $recapPath = resource_path('views/annual-recap');

        if (! File::isDirectory($recapPath)) {
            return [AnnualRecapService::VUE_RECAP_YEAR];
        }

        return collect(File::directories($recapPath))
            ->map(fn (string $directory) => basename($directory))
            ->filter(fn (string $directory) => ctype_digit($directory))
            ->map(fn (string $directory) => (int) $directory)
            ->filter(fn (int $year) => View::exists("annual-recap.{$year}.show"))
            ->push(AnnualRecapService::VUE_RECAP_YEAR)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }
}

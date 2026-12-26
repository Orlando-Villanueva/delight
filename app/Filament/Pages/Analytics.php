<?php

namespace App\Filament\Pages;

use App\Models\AnnualRecapMetric;
use App\Services\AdminAnalyticsService;
use App\Services\AdminGrowthService;
use App\Services\AnnualRecapService;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

class Analytics extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.analytics';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    protected function getViewData(): array
    {
        $timezone = config('analytics.snapshot_timezone');
        $today = now($timezone)->toImmutable()->startOfDay();
        $growth = rescue(fn () => Cache::remember(
            "admin_growth_v2:{$timezone}:{$today->toDateString()}",
            300,
            fn () => app(AdminGrowthService::class)->report($today),
        ));
        $metrics = app(AdminAnalyticsService::class)->getDashboardMetrics();
        $year = AnnualRecapService::VUE_RECAP_YEAR;

        return [
            'today' => $today,
            'growth' => $growth,
            'metrics' => $metrics,
            'year' => $year,
            'recap' => rescue(fn () => AnnualRecapMetric::totalsForYear($year)),
            // The snapshot rates campaigns and uses a different weekly target.
            'insights' => collect($metrics['insights'])->whereIn('title', [
                'Onboarding drop-off', 'Activation is slow', 'No user data yet',
            ]),
        ];
    }
}

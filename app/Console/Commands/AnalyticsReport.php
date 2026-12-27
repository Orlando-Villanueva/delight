<?php

namespace App\Console\Commands;

use App\Models\AnnualRecapMetric;
use App\Services\AdminAnalyticsService;
use App\Services\AdminGrowthService;
use App\Services\AnnualRecapService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Throwable;

class AnalyticsReport extends Command
{
    protected $signature = 'analytics:report
        {--history : Include the full daily cumulative signup series}';

    protected $description = 'Return fresh, aggregate-only Delight analytics as JSON without changing application data';

    public function handle(AdminGrowthService $growth, AdminAnalyticsService $analytics): int
    {
        try {
            $generatedAt = now(config('analytics.snapshot_timezone'))->toImmutable();
            $today = $generatedAt->startOfDay();
            $current = $growth->report($today);
            $previous = $growth->report($today->subDays(7));
            $priorSignupTotal = $this->signupTotalOn($current['series'], $today->subDays(7));
            $metrics = $analytics->calculateDashboardMetrics();
            $metrics['generated_at'] = $metrics['generated_at']->toIso8601String();
            $metrics['onboarding']['rate'] = $metrics['onboarding']['total'] > 0 ? $metrics['onboarding']['rate'] : null;
            $metrics['activation']['avg_hours'] = $metrics['activation']['sample_size'] > 0 ? $metrics['activation']['avg_hours'] : null;
            $metrics['churn_recovery']['rate'] = $metrics['churn_recovery']['total'] > 0 ? $metrics['churn_recovery']['rate'] : null;
            $metrics['weekly_activity_rate'] = $metrics['current_stats']['total_users'] > 0 ? $metrics['weekly_activity_rate'] : null;
            $metrics['current_stats']['avg_reading_days_per_user'] = $metrics['current_stats']['users_with_readings'] > 0 ? $metrics['current_stats']['avg_reading_days_per_user'] : null;
            $experiment = $metrics['churn_recovery']['comparisons']['inactive_30_60'];
            foreach (['control', 'followup'] as $variant) {
                $experiment[$variant]['rate'] = $experiment[$variant]['total'] > 0 ? $experiment[$variant]['rate'] : null;
            }
            if ($experiment['control']['total'] === 0 || $experiment['followup']['total'] === 0) {
                $experiment['lift'] = null;
            }
            $metrics['churn_recovery']['comparisons']['inactive_30_60'] = $experiment;
            $metrics['insights'] = collect($metrics['insights'])->whereIn('title', [
                'Onboarding drop-off', 'Activation is slow', 'No user data yet',
            ])->values()->all();

            $recapYear = AnnualRecapService::VUE_RECAP_YEAR;
            $recap = AnnualRecapMetric::totalsForYear($recapYear);
            $events = array_fill_keys(['open', 'share_tap', 'native_handoff', 'save_initiated', 'read_today', 'landing_visit'], 0);
            $events = array_replace($events, Arr::only($recap, array_keys($events)));

            $payload = [
                'schema_version' => 'delight_analytics_report_v1',
                'generated_at' => $generatedAt->toIso8601String(),
                'timezone' => $generatedAt->timezoneName,
                'today' => $today->toDateString(),
                'weekly_readers' => [
                    'current' => $this->readerWindow($today, $current, true),
                    'previous' => $this->readerWindow($today->subDays(7), $previous, false),
                    'goal' => 20,
                    'definition' => 'Unique accounts with a dated reading, not sign-ins. New = first recorded reading in the window; returning = an earlier recorded reading. Readings may be backdated. Current window includes today so it may be incomplete.',
                ],
                'week_two_retention' => [
                    'current' => $this->retentionWindow($today, $current),
                    'previous' => $this->retentionWindow($today->subDays(7), $previous),
                    'definition' => 'Readers whose first dated reading was in a fully observed 28-day cohort, and who read again 7–13 days after that first reading. Small cohorts are noisy.',
                ],
                'signups' => [
                    'total_existing_accounts' => $current['total'],
                    'current_seven_day_signups' => $current['total'] - $priorSignupTotal,
                    'previous_seven_day_signups' => $priorSignupTotal - $this->signupTotalOn($current['series'], $today->subDays(14)),
                    'definition' => 'Cumulative existing accounts with signup dates; deleted accounts are absent. Current window includes today. Prior periods are reconstructed from current data, not stored historical snapshots.',
                    ...($this->option('history') ? ['daily_cumulative' => (object) $current['series']] : []),
                ],
                'dashboard_snapshot' => [
                    ...Arr::only($metrics, ['generated_at', 'onboarding', 'onboarding_funnel', 'activation', 'current_stats', 'weekly_activity_rate', 'churn_recovery', 'insights']),
                    'notes' => [
                        'This is the legacy dashboard snapshot. Its active_last_7_days has no upper reading-date limit; use weekly_readers above for the date-bounded current and previous window.',
                        'Onboarding is all-time first logged reading; activation is the mean from signup to first log creation. Inactive includes never-read accounts.',
                        'Churn recovery includes open observation windows and multiple campaigns per reader; it does not establish email impact.',
                    ],
                ],
                'annual_recap' => [
                    'year' => $recapYear,
                    'events' => $events,
                    'definition' => 'Aggregate event counts may repeat; handoffs and save initiations do not confirm sharing or saving; tagged requests can include previews.',
                ],
            ];

            $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } catch (Throwable $exception) {
            try {
                report($exception);
            } catch (Throwable) {
                // A failure in diagnostic reporting must not break the JSON error contract.
            }
            $this->line('{"error":{"code":"analytics_report_unavailable","message":"Analytics report could not be generated."}}');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @param array{weekly: int, new: int, returning: int} $report */
    private function readerWindow(CarbonImmutable $end, array $report, bool $includesToday): array
    {
        return [
            'start_date' => $end->subDays(6)->toDateString(),
            'end_date' => $end->toDateString(),
            'includes_today' => $includesToday,
            'active_readers' => $report['weekly'],
            'new_readers' => $report['new'],
            'returning_readers' => $report['returning'],
        ];
    }

    /** @param array{cohort: int, retained: int} $report */
    private function retentionWindow(CarbonImmutable $end, array $report): array
    {
        return [
            'first_reading_start_date' => $end->subDays(41)->toDateString(),
            'first_reading_end_date' => $end->subDays(14)->toDateString(),
            'eligible_readers' => $report['cohort'],
            'retained_readers' => $report['retained'],
            'rate_percent' => $report['cohort'] > 0 ? round(100 * $report['retained'] / $report['cohort'], 1) : null,
        ];
    }

    /** @param array<string, int> $series */
    private function signupTotalOn(array $series, CarbonImmutable $date): int
    {
        return $series[$date->toDateString()] ?? 0;
    }
}

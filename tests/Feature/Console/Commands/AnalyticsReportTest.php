<?php

use App\Models\AnnualRecapMetric;
use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AdminAnalyticsService;
use App\Services\AdminGrowthService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

beforeEach(function () {
    config(['analytics.snapshot_timezone' => 'America/Toronto', 'app.timezone' => 'America/Toronto']);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00:00', 'America/Toronto'));
});

it('reports current and prior reader windows with mature cohorts and no identifying records', function () {
    $returning = User::factory()->create(['created_at' => '2026-11-12 09:00:00']);
    $priorNew = User::factory()->create(['created_at' => '2026-12-16 09:00:00']);
    $new = User::factory()->create(['created_at' => '2026-12-22 09:00:00', 'email' => 'private-reader@example.com']);
    $future = User::factory()->create(['created_at' => '2026-12-23 09:00:00']);
    $neverRead = User::factory()->create(['created_at' => '2026-12-23 09:00:00']);
    foreach ([
        [$returning, '2026-11-12'], [$returning, '2026-11-19'], [$returning, '2026-12-17'],
        [$priorNew, '2026-12-16'], [$new, '2026-12-22'], [$new, '2026-12-23'],
        [$future, '2026-12-24'],
    ] as [$reader, $date]) {
        ReadingLog::factory()->for($reader)->create(['date_read' => $date]);
    }
    AnnualRecapMetric::record(2026, 'open');
    AnnualRecapMetric::record(2026, 'open');

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    expect(Artisan::call('analytics:report', ['--history' => true]))->toBe(0);
    $output = Artisan::output();
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

    expect($report)->toMatchArray([
        'schema_version' => 'delight_analytics_report_v1',
        'generated_at' => '2026-12-23T12:00:00-05:00',
        'timezone' => 'America/Toronto',
    ]);
    expect($report['weekly_readers']['current'])->toBe([
        'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'includes_today' => true,
        'active_readers' => 2, 'new_readers' => 1, 'returning_readers' => 1,
    ]);
    expect($report['weekly_readers']['previous'])->toBe([
        'start_date' => '2026-12-10', 'end_date' => '2026-12-16', 'includes_today' => false,
        'active_readers' => 1, 'new_readers' => 1, 'returning_readers' => 0,
    ]);
    expect($report['week_two_retention']['current'])->toMatchArray([
        'first_reading_start_date' => '2026-11-12', 'first_reading_end_date' => '2026-12-09',
        'eligible_readers' => 1, 'retained_readers' => 1, 'rate_percent' => 100,
    ]);
    expect($report['signups'])->toMatchArray([
        'total_existing_accounts' => 5, 'current_seven_day_signups' => 3, 'previous_seven_day_signups' => 1,
    ]);
    expect($report['signups']['daily_cumulative']['2026-12-23'])->toBe(5);
    expect($report['dashboard_snapshot']['onboarding'])->toMatchArray(['completed' => 4, 'total' => 5]);
    expect($report['annual_recap']['events'])->toMatchArray(['open' => 2, 'share_tap' => 0]);
    expect($output)->not->toContain('private-reader@example.com', $neverRead->email);
    expect($queries)->not->toBeEmpty();
    expect(collect($queries)->filter(fn (string $sql) => ! preg_match('/^\s*select\b/i', $sql))->all())->toBe([]);
});

it('returns null for unavailable rates rather than implying a zero percent retention rate', function () {
    expect(Artisan::call('analytics:report'))->toBe(0);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report['week_two_retention']['current'])->toMatchArray([
        'eligible_readers' => 0, 'retained_readers' => 0, 'rate_percent' => null,
    ]);
    expect($report['dashboard_snapshot']['onboarding']['rate'])->toBeNull();
    expect($report['dashboard_snapshot']['activation']['avg_hours'])->toBeNull();
    expect($report['dashboard_snapshot']['weekly_activity_rate'])->toBeNull();
    expect($report['dashboard_snapshot']['churn_recovery']['comparisons']['inactive_30_60']['lift'])->toBeNull();
    expect($report['signups']['total_existing_accounts'])->toBe(0);
    expect($report['signups'])->not->toHaveKey('daily_cumulative');
});

it('calculates fresh analytics without invalidating or replacing the dashboard cache', function () {
    $analytics = app(AdminAnalyticsService::class);
    expect($analytics->getDashboardMetrics()['current_stats']['total_users'])->toBe(0);
    User::factory()->create();

    expect(Artisan::call('analytics:report'))->toBe(0);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report['dashboard_snapshot']['current_stats']['total_users'])->toBe(1);
    expect($analytics->getDashboardMetrics()['current_stats']['total_users'])->toBe(0);
});

it('returns a sanitized failure with a nonzero exit code', function () {
    Exceptions::fake();
    $this->mock(AdminGrowthService::class)->shouldReceive('report')->once()
        ->andThrow(new RuntimeException('private database detail'));

    expect(Artisan::call('analytics:report'))->toBe(1);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report)->toBe(['error' => [
        'code' => 'analytics_report_unavailable', 'message' => 'Analytics report could not be generated.',
    ]]);
    Exceptions::assertReported(RuntimeException::class);
});

it('uses one cumulative signup series even when the preceding reader window changes concurrently', function () {
    User::factory()->create(['created_at' => '2026-12-08 09:00:00']);
    $removedBetweenReports = User::factory()->create(['created_at' => '2026-12-12 09:00:00']);
    User::factory()->create(['created_at' => '2026-12-22 09:00:00']);
    $growth = new AdminGrowthService;
    $current = $growth->report(CarbonImmutable::parse('2026-12-23', 'America/Toronto'));
    $removedBetweenReports->delete();
    $previous = $growth->report(CarbonImmutable::parse('2026-12-16', 'America/Toronto'));
    $this->mock(AdminGrowthService::class)->shouldReceive('report')->twice()
        ->andReturn($current, $previous);

    expect(Artisan::call('analytics:report', ['--history' => true]))->toBe(0);
    $signups = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['signups'];

    expect($signups)->toMatchArray([
        'total_existing_accounts' => 3,
        'current_seven_day_signups' => 1,
        'previous_seven_day_signups' => 1,
    ]);
    expect($signups['daily_cumulative']['2026-12-16'])->toBe(2);
    expect($signups['daily_cumulative']['2026-12-09'])->toBe(1);
});

it('preserves the sanitized JSON error if exception reporting also fails', function () {
    $this->mock(AdminGrowthService::class)->shouldReceive('report')->once()
        ->andThrow(new RuntimeException('private database detail'));
    $this->mock(ExceptionHandler::class)->shouldReceive('report')->once()
        ->andThrow(new RuntimeException('private logging path'));

    expect(Artisan::call('analytics:report'))->toBe(1);
    expect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->toBe([
        'error' => [
            'code' => 'analytics_report_unavailable',
            'message' => 'Analytics report could not be generated.',
        ],
    ]);
});

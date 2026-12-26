<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class AdminGrowthService
{
    /**
     * Signup timestamps use the application timezone. Reading dates are calendar
     * labels chosen by readers. Deleted accounts and their logs are absent.
     *
     * @return array{timezone: string, today: string, series: array<string, int>, total: int, weekly: int, new: int, returning: int, cohort: int, retained: int}
     */
    public function report(): array
    {
        $timezone = (string) config('analytics.snapshot_timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $series = $this->signupSeries($today);

        return [
            'timezone' => $timezone,
            'today' => $today->toDateString(),
            'series' => $series,
            'total' => last($series) ?: 0,
            ...$this->readerMetrics($today),
        ];
    }

    /** @return array<string, int> */
    private function signupSeries(CarbonImmutable $today): array
    {
        $storageZone = config('app.timezone');
        $reportZone = $today->timezoneName;
        $bucket = $storageZone === $reportZone ? $this->dateExpression('created_at') : 'created_at';
        $signups = DB::table('users')
            ->where('created_at', '<', $today->addDay()->setTimezone($storageZone))
            ->selectRaw("{$bucket} as signup_at, count(*) as aggregate")
            ->groupByRaw($bucket)->orderBy('signup_at')->cursor();

        // Convert distinct timestamps in PHP only when zones differ, without requiring SQL timezone tables.
        $counts = [];
        foreach ($signups as $signup) {
            $date = CarbonImmutable::parse($signup->signup_at, $storageZone)->setTimezone($reportZone)->toDateString();
            $counts[$date] = ($counts[$date] ?? 0) + (int) $signup->aggregate;
        }

        if ($counts === []) {
            return [];
        }

        $series = [];
        $total = 0;
        for ($date = CarbonImmutable::parse(array_key_first($counts), $reportZone); $date <= $today; $date = $date->addDay()) {
            $key = $date->toDateString();
            $total += $counts[$key] ?? 0;
            $series[$key] = $total;
        }

        return $series;
    }

    /** @return array{weekly: int, new: int, returning: int, cohort: int, retained: int} */
    private function readerMetrics(CarbonImmutable $today): array
    {
        $weekStart = $today->subDays(6)->toDateString();
        $cohortStart = $today->subDays(41)->toDateString();
        $cohortEnd = $today->subDays(14)->toDateString();
        $date = $this->dateExpression('date_read');
        $readers = DB::table('reading_logs')
            ->where('date_read', '<', $today->addDay()->toDateString())
            ->selectRaw("user_id, min({$date}) as first_date, max({$date}) as last_date")
            ->groupBy('user_id');

        $totals = DB::query()->fromSub($readers, 'readers')
            ->leftJoin('reading_logs as followups', function (JoinClause $join) use ($cohortStart, $cohortEnd): void {
                $join->on('followups.user_id', '=', 'readers.user_id')
                    ->whereBetween('readers.first_date', [$cohortStart, $cohortEnd])
                    ->whereRaw('followups.date_read >= '.$this->daysAfterFirstReading(7))
                    ->whereRaw('followups.date_read < '.$this->daysAfterFirstReading(14));
            })
            ->selectRaw('count(distinct case when last_date >= ? then readers.user_id end) as weekly', [$weekStart])
            ->selectRaw('count(distinct case when first_date >= ? then readers.user_id end) as first_time', [$weekStart])
            ->selectRaw('count(distinct case when first_date between ? and ? then readers.user_id end) as cohort', [$cohortStart, $cohortEnd])
            ->selectRaw('count(distinct followups.user_id) as retained')
            ->first();

        return [
            'weekly' => (int) $totals->weekly,
            'new' => (int) $totals->first_time,
            'returning' => $totals->weekly - $totals->first_time,
            'cohort' => (int) $totals->cohort,
            'retained' => (int) $totals->retained,
        ];
    }

    private function dateExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlsrv' ? "convert(date, {$column})" : "date({$column})";
    }

    private function daysAfterFirstReading(int $days): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "date(readers.first_date, '+{$days} days')",
            'pgsql' => "readers.first_date + interval '{$days} days'",
            'sqlsrv' => "dateadd(day, {$days}, readers.first_date)",
            default => "date_add(readers.first_date, interval {$days} day)",
        };
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualRecapMetric extends Model
{
    public $timestamps = false;

    protected $fillable = ['year', 'event', 'count'];

    public static function record(int $year, string $event): void
    {
        static::query()->incrementOrCreate(['year' => $year, 'event' => $event]);
    }

    /**
     * @return array<string, int> Recorded totals keyed by event. Missing keys have no observations.
     */
    public static function totalsForYear(int $year): array
    {
        return static::query()->where('year', $year)->pluck('count', 'event')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }
}

<?php

use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AdminGrowthService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config(['analytics.snapshot_timezone' => 'America/Los_Angeles', 'app.timezone' => 'America/New_York']);
    $this->today = CarbonImmutable::parse('2026-12-23', 'America/Los_Angeles');
    $this->travelTo($this->today);
});

it('returns empty growth metrics when there are no accounts or readings', function () {
    expect(app(AdminGrowthService::class)->report($this->today))->toBe([
        'timezone' => 'America/Los_Angeles', 'today' => '2026-12-23', 'series' => [], 'total' => 0,
        'weekly' => 0, 'new' => 0, 'returning' => 0, 'cohort' => 0, 'retained' => 0,
    ]);
});

it('converts stored signup timestamps and fills dates without signups through today', function () {
    User::factory()->create(['created_at' => '2026-12-20 01:00:00']);
    User::factory()->count(2)->create(['created_at' => '2026-12-23 12:00:00']);
    User::factory()->create(['created_at' => '2026-12-23 13:00:00'])->delete();
    User::factory()->create(['created_at' => '2026-12-24 02:59:59']);
    User::factory()->create(['created_at' => '2026-12-24 03:00:00']);

    $report = app(AdminGrowthService::class)->report($this->today);

    expect($report['series'])->toBe([
        '2026-12-19' => 1, '2026-12-20' => 1, '2026-12-21' => 1,
        '2026-12-22' => 1, '2026-12-23' => 4,
    ])->and($report['total'])->toBe(4);
});

it('counts unique readers by their first reading and mature week-two activity', function () {
    $makeReader = function (array $dates): User {
        $user = User::factory()->create();
        foreach ($dates as $index => $date) {
            $chapter = $index + 1;
            ReadingLog::factory()->for($user)->create([
                'date_read' => $date,
                'book_id' => 1,
                'chapter' => $chapter,
                'passage_text' => "Genesis {$chapter}",
            ]);
        }

        return $user;
    };

    $makeReader(['2026-12-16', '2026-12-16', '2026-12-22']);
    $makeReader(['2026-12-22']);
    $makeReader(['2026-12-15', '2026-12-16']);
    $makeReader(['2026-12-23']);
    $makeReader(['2026-12-23 23:59:59']);
    $makeReader(['2026-12-24']);
    $makeReader(['2026-11-12', '2026-11-19', '2026-11-25']); // 41 days; +7 and +13
    $makeReader(['2026-12-09', '2026-12-22']); // 14 days; +13
    $makeReader(['2026-11-13', '2026-11-19', '2026-11-27']); // +6 and +14
    $makeReader(['2026-11-11', '2026-11-18']); // 42 days
    $makeReader(['2026-12-10', '2026-12-17']); // 13 days
    $deleted = $makeReader(['2026-12-22']);
    $deleted->delete();

    $report = app(AdminGrowthService::class)->report($this->today);

    expect($report['weekly'])->toBe(6)
        ->and($report['new'])->toBe(3)
        ->and($report['returning'])->toBe(3)
        ->and($report['cohort'])->toBe(3)
        ->and($report['retained'])->toBe(2);
});

<?php

use App\Models\AnnualRecap;
use App\Models\AnnualRecapMetric;
use App\Models\BookProgress;
use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AnnualRecapService;
use App\Services\BibleReferenceService;
use App\Services\BookProgressService;
use App\Services\ReadingLogService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const RECAP_TEST_YEAR_START = '2026-01-01';
const RECAP_TEST_YEAR_END = '2026-12-31';
const RECAP_TEST_NEXT_YEAR_START = '2027-01-01';
const RECAP_TEST_ARCHIVE_DATE = '2027-01-02';
const RECAP_TEST_TORONTO = 'America/Toronto';
const RECAP_TEST_ACCOUNT_START = '2025-01-01';
const RECAP_TEST_LIVE_TIME = '2026-12-10 12:00:00';
const RECAP_TEST_PRIOR_READING_DAY = '2025-12-01';
const RECAP_TEST_PREVIEW_DATE = '2026-12-21';
const RECAP_TEST_REPEAT_PASS_DATE = '2026-05-10';
const RECAP_TEST_FUTURE_PASS_DATE = '2026-12-11';
it('calculates yearly streak counts consecutive days correctly', function () {
    $user = User::factory()->create();
    $year = 2025;

    $dates = [
        RECAP_TEST_ACCOUNT_START,
        '2025-01-02',
        '2025-01-03',
        '2025-01-04',
        '2025-01-05',
        '2025-01-07',
        '2025-01-08',
        '2025-01-09',
    ];

    foreach ($dates as $date) {
        ReadingLog::factory()->create([
            'user_id' => $user->id,
            'date_read' => $date,
            'created_at' => Carbon::parse($date)->setTime(10, 0),
        ]);
    }

    $recap = app(AnnualRecapService::class)->getRecap($user, $year);

    expect($recap['yearly_streak']['count'])->toBe(5)
        ->and($recap['yearly_streak']['start'])->toBe('Jan 1')
        ->and($recap['yearly_streak']['end'])->toBe('Jan 5');
});

it('calculates streaks with duplicate days', function () {
    $user = User::factory()->create();
    $year = 2025;

    foreach (['2025-02-01', '2025-02-01', '2025-02-02', '2025-02-03'] as $index => $date) {
        $chapter = $index + 1;

        ReadingLog::factory()->create([
            'user_id' => $user->id,
            'book_id' => 1,
            'chapter' => $chapter,
            'passage_text' => "Genesis {$chapter}",
            'date_read' => $date,
        ]);
    }

    $recap = app(AnnualRecapService::class)->getRecap($user, $year);

    expect($recap['yearly_streak']['count'])->toBe(3);
});

it('calculates streaks across months', function () {
    $user = User::factory()->create();
    $year = 2025;

    foreach (['2025-01-31', '2025-02-01'] as $date) {
        ReadingLog::factory()->create([
            'user_id' => $user->id,
            'date_read' => $date,
        ]);
    }

    $recap = app(AnnualRecapService::class)->getRecap($user, $year);

    expect($recap['yearly_streak']['count'])->toBe(2)
        ->and($recap['yearly_streak']['start'])->toBe('Jan 31')
        ->and($recap['yearly_streak']['end'])->toBe('Feb 1');
});

it('persists past year recap snapshots', function () {
    $user = User::factory()->create();
    $year = now()->year - 1;

    ReadingLog::factory()->for($user)->create([
        'date_read' => "{$year}-02-01",
    ]);

    app(AnnualRecapService::class)->getRecap($user, $year);

    $recap = AnnualRecap::query()
        ->where('user_id', $user->id)
        ->where('year', $year)
        ->first();

    expect($recap)->not->toBeNull()
        ->and($recap->snapshot)->not->toBeEmpty();
});

it('caches current year recaps', function () {
    $user = User::factory()->create();
    $year = now()->year;

    ReadingLog::factory()->for($user)->create([
        'date_read' => now()->startOfYear()->addDay()->toDateString(),
    ]);

    app(AnnualRecapService::class)->getRecap($user, $year);

    expect(Cache::has(AnnualRecapService::cacheKeyFor($user, $year)))->toBeTrue();
});

it('includes deuterocanonical top books for opted-in users', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_LIVE_TIME, 'UTC'));
    $user = User::factory()->create([
        'deuterocanonical_books_enabled_at' => now(),
    ]);
    $year = now()->year;

    ReadingLog::factory()->for($user)->create([
        'book_id' => 67,
        'chapter' => 1,
        'passage_text' => 'Tobit 1',
        'date_read' => now()->startOfYear()->addDay()->toDateString(),
    ]);

    $recap = app(AnnualRecapService::class)->getRecap($user, $year);

    expect($recap['top_books']->first()['name'])->toBe('Tobit');
});

it('excludes deuterocanonical top books for opted-out users without dropping history counts', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_LIVE_TIME, 'UTC'));
    $user = User::factory()->create();
    $year = now()->year;

    ReadingLog::factory()->for($user)->create([
        'book_id' => 67,
        'chapter' => 1,
        'passage_text' => 'Tobit 1',
        'date_read' => now()->startOfYear()->addDay()->toDateString(),
    ]);

    $recap = app(AnnualRecapService::class)->getRecap($user, $year);

    expect($recap['top_books'])->toBeEmpty()
        ->and($recap['total_chapters_read'])->toBe(1)
        ->and($recap['active_days_count'])->toBe(1);
});

it('invalidates current year recap cache when reading logs are created', function () {
    $user = User::factory()->create();
    $year = now()->year;
    $cacheKey = AnnualRecapService::cacheKeyFor($user, $year);

    Cache::put($cacheKey, ['cached' => true], 3600);

    expect(Cache::has($cacheKey))->toBeTrue();

    app(ReadingLogService::class)->logReading($user, [
        'book_id' => 1,
        'chapter' => 1,
        'date_read' => now()->toDateString(),
    ]);

    expect(Cache::has($cacheKey))->toBeFalse();
});

it('invalidates the account-local recap year across the server year boundary', function () {
    $user = User::factory()->create([
        'created_at' => '2025-01-01 12:00:00',
        'reading_timezone' => 'Pacific/Honolulu',
    ]);
    $accountYear = 2025;
    $serverYear = 2026;

    $this->travelTo(Carbon::parse('2026-01-01 05:30:00', 'UTC'));

    AnnualRecap::create([
        'user_id' => $user->id,
        'year' => $accountYear,
        'snapshot' => ['year' => $accountYear, 'total_chapters_read' => 0],
        'generated_at' => now(),
    ]);
    Cache::put(AnnualRecapService::cacheKeyFor($user, $accountYear), ['cached' => true], 3600);
    Cache::put(AnnualRecapService::cacheKeyFor($user, $serverYear), ['cached' => true], 3600);

    app(ReadingLogService::class)->logReadingWithResult($user, [
        'book_id' => 1,
        'chapter' => 1,
        'date_read' => '2025-12-31',
    ], evaluateAchievements: false);

    expect($user->readingLogs()->count())->toBe(1)
        ->and($user->readingLogs()->value('date_read')->toDateString())->toBe('2025-12-31');

    expect(Cache::has(AnnualRecapService::cacheKeyFor($user, $accountYear)))->toBeFalse()
        ->and(Cache::has(AnnualRecapService::cacheKeyFor($user, $serverYear)))->toBeTrue()
        ->and(AnnualRecap::query()->where('user_id', $user->id)->where('year', $accountYear)->exists())->toBeFalse();

    $recap = app(AnnualRecapService::class)->getRecap($user, $accountYear);

    expect($recap['total_chapters_read'])->toBe(1);

    $this->travelBack();
});

it('counts book completions using the database timestamp timezone', function () {
    $user = User::factory()->create([
        'created_at' => '2025-01-01 12:00:00',
        'reading_timezone' => 'Pacific/Honolulu',
    ]);

    $this->travelTo(Carbon::parse('2026-01-01 10:30:00', 'UTC'));

    ReadingLog::factory()->for($user)->create([
        'book_id' => 1,
        'chapter' => 1,
        'date_read' => '2025-12-31',
    ]);
    BookProgress::factory()->for($user)->create([
        'book_id' => 1,
        'is_completed' => true,
        'last_updated' => now()->subHour(),
    ]);

    $recap = app(AnnualRecapService::class)->getRecap($user, 2025);

    expect($recap['books_completed_count'])->toBe(1);

    $this->travelBack();
});

it('uses percentage thresholds for partial year reader personalities', function () {
    Carbon::setTestNow(Carbon::create(2025, 12, 31, 12, 0, 0));

    try {
        $user = User::factory()->create();
        $year = 2025;
        $startDate = Carbon::create(2025, 8, 1);

        for ($i = 0; $i < 130; $i++) {
            ReadingLog::factory()->create([
                'user_id' => $user->id,
                'date_read' => $startDate->copy()->addDays($i)->toDateString(),
            ]);
        }

        $recap = app(AnnualRecapService::class)->getRecap($user, $year);

        expect($recap['reader_personality']['name'])->toBe('Daily Devotee')
            ->and($recap['reader_personality']['stats'])->toContain('85%');
    } finally {
        Carbon::setTestNow();
    }
});

it('shows the dashboard card during December', function () {
    $state = app(AnnualRecapService::class)->getDashboardCardState(Carbon::create(2025, 12, 15, 12, 0, 0));

    expect($state['show'])->toBeTrue()
        ->and($state['year'])->toBe(2025)
        ->and($state['end_label'])->toBe('Dec 15, 2025')
        ->and($state['is_final'])->toBeFalse();
});

it('uses the supplied timezone for recap card boundaries', function () {
    $state = app(AnnualRecapService::class)->getDashboardCardState(
        Carbon::create(2025, 12, 1, 0, 30, 0, 'Asia/Tokyo')
    );

    expect($state['show'])->toBeTrue()
        ->and($state['year'])->toBe(2025)
        ->and($state['end_label'])->toBe('Dec 1, 2025');
});

it('shows the dashboard card during the January grace period', function () {
    $state = app(AnnualRecapService::class)->getDashboardCardState(Carbon::create(2026, 1, 2, 12, 0, 0));

    expect($state['show'])->toBeTrue()
        ->and($state['year'])->toBe(2025)
        ->and($state['end_label'])->toBe('Dec 31, 2025')
        ->and($state['is_final'])->toBeTrue();
});

it('hides the dashboard card after the January grace period', function () {
    $state = app(AnnualRecapService::class)->getDashboardCardState(Carbon::create(2026, 1, 10, 12, 0, 0));

    expect($state['show'])->toBeFalse();
});

it('hides the dashboard card before December', function () {
    $state = app(AnnualRecapService::class)->getDashboardCardState(Carbon::create(2025, 11, 30, 12, 0, 0));

    expect($state['show'])->toBeFalse();
});

it('hides the dashboard card when the view is missing', function () {
    $state = app(AnnualRecapService::class)->getDashboardCardState(Carbon::create(2024, 12, 15, 12, 0, 0));

    expect($state['show'])->toBeFalse()
        ->and($state['year'])->toBe(2024);
});

it('counts repeat whole-book passes in the year the final required chapter was logged', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_LIVE_TIME, 'UTC'));
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => 'UTC']);

    foreach ([
        [RECAP_TEST_PRIOR_READING_DAY, 1], [RECAP_TEST_PRIOR_READING_DAY, 2], [RECAP_TEST_PRIOR_READING_DAY, 3], [RECAP_TEST_PRIOR_READING_DAY, 4],
        ['2025-12-31', 1], ['2025-12-31', 2], ['2025-12-31', 3], ['2026-01-02', 4],
        [RECAP_TEST_REPEAT_PASS_DATE, 1], [RECAP_TEST_REPEAT_PASS_DATE, 2], [RECAP_TEST_REPEAT_PASS_DATE, 3], [RECAP_TEST_REPEAT_PASS_DATE, 4],
        [RECAP_TEST_FUTURE_PASS_DATE, 1], [RECAP_TEST_FUTURE_PASS_DATE, 2], [RECAP_TEST_FUTURE_PASS_DATE, 3], [RECAP_TEST_FUTURE_PASS_DATE, 4],
    ] as [$date, $chapter]) {
        ReadingLog::factory()->for($user)->create(['book_id' => 8, 'chapter' => $chapter, 'date_read' => $date]);
    }

    $recap = app(AnnualRecapService::class)->getRecap($user, 2026);

    expect($recap['books_completed_count'])->toBe(2)
        ->and($recap['through_date'])->toBe('2026-12-10')
        ->and($recap['highlight'])->toBe(['type' => 'book_completions', 'count' => 2]);
    expect(app(BookProgressService::class)->getOverallProgress($user)['book_completions'])->toBe(4);
});

it('selects a 2026 recap highlight from logged activity', function (array $logs, array $highlight) {
    $this->travelTo(Carbon::parse('2026-12-31 12:00:00', 'UTC'));
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => 'UTC']);

    ReadingLog::factory()->for($user)->createMany($logs);

    expect(app(AnnualRecapService::class)->getRecap($user, 2026)['highlight'])->toBe($highlight);
})->with([
    '250-day streak' => [
        array_map(fn (int $offset): array => [
            'book_id' => $offset < 23 ? 31 : 1,
            'chapter' => 1,
            'date_read' => Carbon::parse(RECAP_TEST_YEAR_START)->addDays($offset)->toDateString(),
        ], range(0, 249)),
        ['type' => 'streak', 'count' => 250],
    ],
    '23 repeat completions' => [
        array_map(fn (int $offset): array => [
            'book_id' => $offset < 23 ? 31 : 1,
            'chapter' => 1,
            'date_read' => Carbon::parse(RECAP_TEST_YEAR_START)->addDays($offset)->toDateString(),
        ], range(0, 29)),
        ['type' => 'book_completions', 'count' => 23],
    ],
    'broad reading' => [
        array_map(fn (int $id): array => ['book_id' => $id, 'chapter' => 1, 'date_read' => '2026-06-01'], range(1, 35)),
        ['type' => 'books_read', 'count' => 35],
    ],
    'reading across the year' => [
        array_map(fn (int $month): array => ['book_id' => 1, 'chapter' => 1, 'date_read' => Carbon::create(2026, $month, 1)->toDateString()], range(1, 12)),
        ['type' => 'reading_every_month', 'count' => 12],
    ],
    'standout month' => [
        array_map(fn (string $date): array => ['book_id' => 1, 'chapter' => 1, 'date_read' => '2026-'.$date], ['01-01', '10-01', '10-03', '10-05', '10-07', '10-09']),
        ['type' => 'standout_month', 'count' => 5, 'month' => 10],
    ],
    'one reading day' => [
        [['book_id' => 1, 'chapter' => 1, 'date_read' => '2026-07-01']],
        ['type' => 'active_days', 'count' => 1],
    ],
]);

it('recalculates the 2026 recap when an earlier reading changes a cross-year completion', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_LIVE_TIME, 'UTC'));
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->createMany([
        ['book_id' => 8, 'chapter' => 1, 'date_read' => '2025-12-31'],
        ['book_id' => 8, 'chapter' => 2, 'date_read' => '2025-12-31'],
        ['book_id' => 8, 'chapter' => 4, 'date_read' => '2026-01-02'],
    ]);
    $recaps = app(AnnualRecapService::class);
    expect($recaps->getRecap($user, 2026)['books_completed_count'])->toBe(0);

    app(ReadingLogService::class)->logReadingWithResult($user, [
        'book_id' => 8,
        'chapter' => 3,
        'date_read' => '2025-12-31',
    ], evaluateAchievements: false);

    expect($recaps->getRecap($user, 2026)['books_completed_count'])->toBe(1);
});

it('opens the bilingual Vue recap with an account-local cutoff and leaves the 2025 archive on Blade', function () {
    $this->travelTo(Carbon::parse('2026-12-22 02:30:00', 'UTC'));
    $user = User::factory()->create([
        'created_at' => RECAP_TEST_ACCOUNT_START,
        'reading_timezone' => RECAP_TEST_TORONTO,
        'preferred_locale' => 'fr',
    ]);
    ReadingLog::factory()->for($user)->createMany([
        ['book_id' => 19, 'chapter' => 1, 'date_read' => '2026-12-20'],
        ['book_id' => 19, 'chapter' => 2, 'date_read' => RECAP_TEST_PREVIEW_DATE],
        ['book_id' => 19, 'chapter' => 3, 'date_read' => '2026-12-22'],
    ]);

    $this->actingAs($user)->get(route('recap.show', 2026))
        ->assertInertia(fn ($page) => $page->component('AnnualRecap')
            ->where('reader.locale', 'fr')
            ->where('through', RECAP_TEST_PREVIEW_DATE)
            ->where('isFinal', false)
            ->where('recap.days', 2)
            ->where('recap.bibleCompletion', 0.2)
            ->where('recap.books.0.name', 'Psaumes')
            ->where('recap.streak.start', '2026-12-20')
            ->where('recap.streak.end', RECAP_TEST_PREVIEW_DATE)
            ->missing('recap.activity.2026-12-22'));

    $this->get(route('recap.show', 2025))->assertViewIs('annual-recap.2025.show');
});

it('advertises the previous year in early January only to readers with activity that year', function () {
    $this->travelTo(Carbon::parse('2027-01-07 12:00:00', 'UTC'));
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->create(['book_id' => 19, 'chapter' => 1, 'date_read' => RECAP_TEST_NEXT_YEAR_START]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('recap.show', false));

    ReadingLog::factory()->for($user)->create(['book_id' => 19, 'chapter' => 2, 'date_read' => RECAP_TEST_YEAR_END]);

    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('recap.show', true)
        ->where('recap.year', 2026)
        ->where('recap.isFinal', true));
    $this->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page
        ->where('through', RECAP_TEST_YEAR_END)
        ->where('isFinal', true)
        ->where('recap.days', 1));

    $this->travelTo(Carbon::parse('2027-01-08 00:00:00', 'UTC'));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', false));
});

it('keeps an empty annual recap reachable', function () {
    $this->travelTo(Carbon::parse('2026-12-24 12:00:00', 'UTC'));
    $this->actingAs(User::factory()->create())->get(route('recap.show', 2026))
        ->assertInertia(fn ($page) => $page->component('AnnualRecap')->where('recap', null));
});

it('records recap interactions as year-level counts and accepts only supported browser events', function () {
    $this->postJson(route('recap.track'), ['event' => 'open'])->assertUnauthorized();
    $this->actingAs(User::factory()->create());

    $this->postJson(route('recap.track'), ['event' => 'open'])->assertNoContent();
    $this->postJson(route('recap.track'), ['event' => 'open'])->assertNoContent();
    $this->postJson(route('recap.track'), ['event' => 'save_initiated'])->assertNoContent();
    $this->postJson(route('recap.track'), ['event' => 'landing_visit'])->assertUnprocessable();

    expect(AnnualRecapMetric::totalsForYear(2026))->toMatchArray(['open' => 2, 'save_initiated' => 1]);
    expect(AnnualRecapMetric::totalsForYear(2026))->not->toHaveKey('native_handoff');
});

it('counts tagged landing requests separately from ordinary homepage requests', function () {
    $this->get(route('landing'))->assertOk();
    $this->get(route('landing', [
        'utm_source' => 'delight',
        'utm_medium' => 'share',
        'utm_campaign' => 'annual_recap_2026',
    ]))->assertOk();

    expect(AnnualRecapMetric::totalsForYear(2026))->toBe(['landing_visit' => 1]);
});

it('rejects a noncanonical recap year after the preview opens', function () {
    $this->travelTo(Carbon::parse('2026-12-22 12:00:00', 'UTC'));

    $this->actingAs(User::factory()->create())->get('/recap/02026')->assertNotFound();
});

it('opens the preview at account-local midnight and hides the invitation only after the finished recap is opened', function () {
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => RECAP_TEST_TORONTO]);
    ReadingLog::factory()->for($user)->createMany([
        ['book_id' => 19, 'chapter' => 1, 'date_read' => RECAP_TEST_PRIOR_READING_DAY],
        ['book_id' => 19, 'chapter' => 1, 'date_read' => '2026-12-01'],
    ]);
    $this->actingAs($user);
    $this->travelTo(Carbon::parse('2026-12-21 04:59:59', 'UTC'));
    $this->get(route('recap.show', 2026))->assertRedirect(route('recap.show', 2025));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', false));

    $this->travelTo(Carbon::parse('2026-12-21 05:00:00', 'UTC'));
    $this->get(route('recap.show'))->assertRedirect(route('recap.show', 2026));
    $this->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page
        ->where('isFinal', false)->where('archiveUrl', route('recap.show', 2025)));
    $this->assertDatabaseMissing('annual_recaps', ['user_id' => $user->id, 'year' => 2026]);
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', true));

    $this->travelTo(Carbon::parse('2027-01-01 05:00:00', 'UTC'));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', true));
    $this->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page->where('isFinal', true));
    $this->assertDatabaseHas('annual_recaps', ['user_id' => $user->id, 'year' => 2026]);
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', false));
});

it('persists invitation dismissal across both phases without hiding the recap', function () {
    $this->travelTo(Carbon::parse('2026-12-24 12:00:00', 'UTC'));
    $user = User::factory()->create(['reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->create(['book_id' => 19, 'chapter' => 1, 'date_read' => '2026-12-24']);

    $this->actingAs($user)->post(route('recap.dismiss'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', false));
    $this->travelTo(Carbon::parse('2027-01-02 12:00:00', 'UTC'));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('recap.show', false));
    $this->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page->where('isFinal', true));
});

it('keeps the 2025 archive discoverable from an empty 2026 recap', function () {
    $this->travelTo(Carbon::parse('2027-01-02 12:00:00', 'UTC'));
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->create(['book_id' => 19, 'chapter' => 1, 'date_read' => '2025-12-24']);

    $this->actingAs($user)->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page
        ->where('recap', null)->where('archiveUrl', route('recap.show', 2025)));
});

it('limits the recap test clock to local and staging and avoids persisting simulated final visits', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_LIVE_TIME, 'UTC'));
    config(['app.recap_test_date' => RECAP_TEST_NEXT_YEAR_START]);
    $user = User::factory()->create(['created_at' => RECAP_TEST_ACCOUNT_START, 'reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->create(['book_id' => 19, 'chapter' => 1, 'date_read' => '2026-12-01']);

    $this->actingAs($user)->get(route('recap.show', 2026))->assertRedirect(route('recap.show', 2025));
    $this->app->instance('env', 'local');
    $this->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page
        ->where('isFinal', true)->where('recap.days', 1));

    $this->assertDatabaseMissing('annual_recaps', ['user_id' => $user->id, 'year' => 2026]);
    $this->assertDatabaseHas('users', ['id' => $user->id, 'recap_2026_final_seen' => false]);
});

it('freezes annual coverage across complete passes and the next distinct chapters', function (int $passes, int $extra, float $expected) {
    $this->travelTo(Carbon::parse('2027-01-01 05:00:00', 'UTC'));
    $user = User::factory()->create(['reading_timezone' => RECAP_TEST_TORONTO]);
    $rows = [];
    foreach (app(BibleReferenceService::class)->listBibleBooks() as $book) {
        foreach (range(1, $book['chapters']) as $chapter) {
            $reading = ['user_id' => $user->id, 'book_id' => $book['id'], 'chapter' => $chapter, 'passage_text' => $book['name']];
            $dates = array_slice([RECAP_TEST_YEAR_START, RECAP_TEST_YEAR_END], 0, $passes);
            if ($extra-- > 0) {
                $dates[] = '2026-06-01';
            }
            foreach ($dates as $date) {
                $rows[] = $reading + ['date_read' => $date];
            }
        }
    }
    foreach (array_chunk($rows, 150) as $chunk) {
        ReadingLog::query()->insert($chunk);
    }

    $stats = app(AnnualRecapService::class)->getRecap($user, 2026);

    expect((float) $stats['bible_completion'])->toBe($expected)
        ->and((float) $user->annualRecaps()->sole()->snapshot['bible_completion'])->toBe($expected);
})->with([
    'one chapter short' => [0, 1188, 99.9],
    'one pass and forty percent' => [1, 476, 140.0],
    'two passes' => [2, 0, 200.0],
    'one short of three passes' => [2, 1188, 299.9],
]);

it('adds only coverage to a frozen recap and keeps it stable on later visits', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_ARCHIVE_DATE, 'UTC'));
    $user = User::factory()->create(['reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->createMany([
        ['book_id' => 32, 'chapter' => 1, 'date_read' => RECAP_TEST_YEAR_START],
        ['book_id' => 32, 'chapter' => 1, 'date_read' => RECAP_TEST_YEAR_END],
        ['book_id' => 32, 'chapter' => 2, 'date_read' => '2025-12-31'],
        ['book_id' => 32, 'chapter' => 3, 'date_read' => RECAP_TEST_NEXT_YEAR_START],
        ['book_id' => 32, 'chapter' => 5, 'date_read' => RECAP_TEST_YEAR_START],
        ['book_id' => 67, 'chapter' => 1, 'date_read' => RECAP_TEST_YEAR_START],
    ]);
    DB::table('external_readings')->insert(['user_id' => $user->id, 'coverage' => '{"32:1":{"total":2,"chapters":[]}}']);
    $frozen = [
        'year' => 2026, 'active_days_count' => 42, 'total_chapters_read' => 78,
        'books_completed_count' => 5, 'heatmap_data' => ['2026-05-01' => 6],
        'top_books' => [['id' => 19, 'count' => 25]], 'extra' => ['nested' => null],
    ];
    $row = $user->annualRecaps()->create(['year' => 2026, 'snapshot' => $frozen, 'generated_at' => now()->subDay()]);
    $generated = $row->getRawOriginal('generated_at');

    $this->actingAs($user)->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page
        ->where('recap.bibleCompletion', 0.1)->where('recap.days', 42)->where('recap.books.0.chapters', 25));

    ReadingLog::query()->where('user_id', $user->id)->delete();
    expect(app(AnnualRecapService::class)->getRecap($user, 2026)['bible_completion'])->toBe(0.1)
        ->and($row->refresh()->snapshot)->toBe($frozen + ['bible_completion' => 0.1])
        ->and($row->getRawOriginal('generated_at'))->toBe($generated);
});

it('counts extended chapters and additional books only in the expanded canon', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_ARCHIVE_DATE, 'UTC'));
    $user = User::factory()->create(['deuterocanonical_books_enabled_at' => now()]);
    foreach ([[17, 11], [27, 13], [67, 1], [73, 15], [73, 16]] as [$book, $chapter]) {
        ReadingLog::factory()->for($user)->create(['book_id' => $book, 'chapter' => $chapter, 'date_read' => RECAP_TEST_YEAR_END]);
    }

    expect(app(AnnualRecapService::class)->getRecap($user, 2026)['bible_completion'])->toBe(0.3);
});

it('keeps zero coverage frozen until explicit invalidation and leaves the archive untouched', function () {
    $this->travelTo(Carbon::parse(RECAP_TEST_ARCHIVE_DATE, 'UTC'));
    $user = User::factory()->create(['reading_timezone' => 'UTC']);
    ReadingLog::factory()->for($user)->create(['book_id' => 32, 'chapter' => 1, 'date_read' => RECAP_TEST_YEAR_END]);
    $archive = $user->annualRecaps()->create(['year' => 2025, 'snapshot' => ['year' => 2025], 'generated_at' => now()->subYear()]);
    $old = $user->annualRecaps()->create(['year' => 2026, 'snapshot' => ['bible_completion' => 0], 'generated_at' => now()->subDay()]);
    $service = app(AnnualRecapService::class);

    expect($service->getRecap($user, 2026)['bible_completion'])->toBe(0);
    $service->invalidateForYears($user, 2026);

    expect($old->fresh())->toBeNull()
        ->and($service->getRecap($user, 2026)['bible_completion'])->toBe(0.1)
        ->and($service->getRecap($user, 2025))->not->toHaveKey('bible_completion')
        ->and($archive->refresh()->snapshot)->toBe(['year' => 2025]);
});

it('uses the saved timezone when a settings change overtakes a recap request at New Year', function () {
    $this->travelTo(Carbon::parse('2026-12-31 10:30:00', 'UTC'));
    $user = User::factory()->create(['reading_timezone' => 'Pacific/Kiritimati']);
    ReadingLog::factory()->for($user)->createMany([
        ['book_id' => 19, 'chapter' => 1, 'date_read' => '2026-12-30'],
        ['book_id' => 19, 'chapter' => 2, 'date_read' => RECAP_TEST_YEAR_END],
    ]);
    $this->actingAs($user);
    $updated = $user->fresh();
    $updated->forceFill(['reading_timezone' => 'Pacific/Pago_Pago'])->save();
    app(AnnualRecapService::class)->invalidateForYears($updated, 2026);

    $this->get(route('recap.show', 2026))->assertInertia(fn ($page) => $page
        ->where('isFinal', false)
        ->where('through', '2026-12-30')
        ->where('recap.chapters', 1)
        ->where('recap.bibleCompletion', 0.1));

    expect($user->annualRecaps()->exists())->toBeFalse()
        ->and((bool) $user->fresh()->recap_2026_final_seen)->toBeFalse();
});

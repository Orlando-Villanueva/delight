<?php

use App\Models\ReadingLog;
use App\Models\ReadingPlan;
use App\Models\ReadingPlanDayCompletion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-02 02:00:00 UTC'));
    $this->reader = User::factory()->create(['reading_timezone' => 'America/Toronto']);
    $this->plan = ReadingPlan::factory()->create([
        'slug' => 'genesis',
        'days' => [
            ['day' => 1, 'label' => 'Genesis 1', 'chapters' => [
                ['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => 1],
            ]],
            ['day' => 4, 'label' => 'Genesis 2–3', 'chapters' => [
                ['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => 2],
                ['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => 3],
            ]],
        ],
    ]);
    $this->state = fn () => $this->getJson('/api/v1/plans')->assertOk()->json('data');
});

it('restricts plans to mobile and the selected collection', function () {
    $this->getJson('/api/v1/plans')->assertUnauthorized();
    Sanctum::actingAs($this->reader, ['other']);
    $this->getJson('/api/v1/plans')->assertForbidden();
    Sanctum::actingAs($this->reader, ['mobile']);
    ReadingPlan::factory()->create(['slug' => 'catholic-canonical', 'days' => $this->plan->days]);
    ReadingPlan::factory()->create(['is_active' => false]);
    $state = ($this->state)();
    expect($state['plans'])->toHaveCount(1);
    $this->postJson('/api/v1/plans/catholic-canonical', [
        'revision' => $state['revision'], 'action' => 'start', 'start_day' => 1,
    ])->assertForbidden();
    $this->reader->forceFill(['deuterocanonical_books_enabled_at' => now()])->save();
    expect(($this->state)()['plans'])->toHaveCount(2);
});

it('starts at a valid day, applies existing logs and shares completion with web', function () {
    Sanctum::actingAs($this->reader, ['mobile']);
    $state = ($this->state)();
    expect($state['date'])->toBe('2026-06-01')
        ->and($state['plans'][0]['subscription'])->toBeNull();
    $start = ['action' => 'start', 'revision' => $state['revision']];
    $this->postJson('/api/v1/plans/genesis', $start + ['start_day' => 2])->assertUnprocessable();
    $this->postJson('/api/v1/plans/genesis', $start + ['start_day' => 4])->assertNoContent();
    $this->postJson('/api/v1/plans/genesis', $start + ['start_day' => 1])->assertConflict();
    $this->assertDatabaseCount('reading_plan_subscriptions', 1);
    $this->assertDatabaseHas('reading_plan_subscriptions', ['start_day' => 4]);
    ReadingLog::factory()->for($this->reader)->create(['book_id' => 1, 'chapter' => 2, 'date_read' => '2026-06-01']);
    $state = ($this->state)();
    expect($state['plans'][0]['subscription']['reading']['chapters'][0]['logged_today'])->toBeTrue();
    $this->postJson('/api/v1/plans/genesis', [
        'action' => 'apply', 'revision' => $state['revision'], 'day' => 4,
    ])->assertNoContent();
    $this->assertDatabaseCount('reading_logs', 1);
    $log = ['action' => 'log', 'revision' => ($this->state)()['revision'], 'day' => 4];
    $this->postJson('/api/v1/plans/genesis', $log + ['chapter_key' => '1-8'])->assertConflict();
    $this->postJson('/api/v1/plans/genesis', $log)->assertNoContent();
    $this->postJson('/api/v1/plans/genesis', $log)->assertConflict();
    $this->assertDatabaseCount('reading_logs', 2);
    $this->assertDatabaseCount('reading_plan_day_completions', 2);
    expect(ReadingLog::where('chapter', 3)->firstOrFail()->date_read->toDateString())->toBe('2026-06-01');
    expect(($this->state)()['plans'][0]['subscription']['complete'])->toBeTrue();
    $this->actingAs($this->reader, 'web')->get(route('plans.today', $this->plan))
        ->assertInertia(fn (Assert $page) => $page->where('isComplete', true)->where('trackedDaysCount', 1));
});

it('resumes the first unfinished day after a web switch and rejects stale actions', function () {
    $other = ReadingPlan::factory()->create(['days' => $this->plan->days]);
    $this->actingAs($this->reader)->post(route('plans.subscribe', $this->plan))->assertRedirect();
    Sanctum::actingAs($this->reader, ['mobile']);
    $log = ['action' => 'log', 'revision' => ($this->state)()['revision'], 'day' => 1, 'chapter_key' => '1-1'];
    $this->postJson('/api/v1/plans/genesis', $log)->assertNoContent();
    $current = ($this->state)();
    $this->actingAs($this->reader, 'web')->post(route('plans.subscribe', $other))->assertRedirect();
    $this->travel(3)->days();
    Sanctum::actingAs($this->reader, ['mobile']);
    $this->postJson('/api/v1/plans/genesis', [
        'action' => 'log', 'revision' => $current['revision'], 'day' => 4,
    ])->assertConflict();
    $resume = ['action' => 'resume', 'revision' => ($this->state)()['revision']];
    $this->postJson('/api/v1/plans/genesis', $resume)->assertNoContent();
    $this->postJson('/api/v1/plans/genesis', $resume)->assertConflict();
    $state = ($this->state)();
    expect($state['plans'][0]['subscription']['day'])->toBe(4)
        ->and($state['plans'][0]['subscription']['progress'])->toEqual(50)
        ->and($state['plans'][1]['subscription']['active'])->toBeFalse();
    $this->assertDatabaseCount('reading_logs', 1);
});

it('leaves only the active plan, keeping reading history and paused plans intact', function () {
    Sanctum::actingAs($this->reader, ['mobile']);
    ReadingPlan::factory()->create(['slug' => 'other', 'days' => $this->plan->days]);
    foreach (['other', 'genesis'] as $slug) {
        $this->postJson("/api/v1/plans/{$slug}", [
            'action' => 'start', 'revision' => ($this->state)()['revision'], 'start_day' => 1,
        ])->assertNoContent();
    }

    $revision = ($this->state)()['revision'];
    $this->postJson('/api/v1/plans/genesis', [
        'action' => 'log', 'revision' => $revision, 'day' => 1,
    ])->assertNoContent();
    $log = ReadingLog::sole();
    $this->assertDatabaseCount('reading_plan_day_completions', 1);

    $this->postJson('/api/v1/plans/genesis', ['action' => 'leave', 'revision' => $revision])->assertConflict();
    $leave = ['action' => 'leave', 'revision' => ($this->state)()['revision']];
    $this->postJson('/api/v1/plans/other', $leave)->assertConflict();
    $this->postJson('/api/v1/plans/genesis', $leave)->assertNoContent();

    $plans = collect(($this->state)()['plans'])->keyBy('slug');
    expect($plans['genesis']['subscription'])->toBeNull()
        ->and($plans['other']['subscription']['active'])->toBeFalse();
    $this->assertDatabaseCount('reading_plan_day_completions', 0);
    $this->assertModelExists($log);
});

it('rejects a start from another account or local day', function () {
    Sanctum::actingAs($this->reader, ['mobile']);
    $start = ['action' => 'start', 'revision' => ($this->state)()['revision'], 'start_day' => 1];
    Sanctum::actingAs(User::factory()->create(['reading_timezone' => 'America/Toronto']), ['mobile']);
    $this->postJson('/api/v1/plans/genesis', $start)->assertConflict();
    Sanctum::actingAs($this->reader, ['mobile']);
    $this->travel(3)->hours();
    $this->postJson('/api/v1/plans/genesis', $start)->assertConflict();
    $this->assertDatabaseCount('reading_plan_subscriptions', 0);
});

it('reconciles a partial web reading and prevents a later replay on either client', function () {
    $this->actingAs($this->reader)->post(route('plans.subscribe', $this->plan), ['start_day' => 4])->assertRedirect();
    Sanctum::actingAs($this->reader, ['mobile']);
    $before = ($this->state)();
    $web = ['day' => 4, 'book_id' => 1, 'chapter' => 2];
    $this->actingAs($this->reader, 'web')->postJson(route('plans.logChapter', $this->plan), $web)->assertOk();
    Sanctum::actingAs($this->reader, ['mobile']);
    $this->postJson('/api/v1/plans/genesis', [
        'action' => 'log', 'revision' => $before['revision'], 'day' => 4,
    ])->assertConflict();
    expect(($this->state)()['plans'][0]['subscription']['reading']['chapters'][0]['completed'])->toBeTrue();
    $this->travel(2)->days();
    $this->actingAs($this->reader, 'web')->postJson(route('plans.logChapter', $this->plan), $web)->assertConflict();
    $this->assertDatabaseCount('reading_logs', 1);
    $this->assertDatabaseCount('reading_plan_day_completions', 1);
});

it('rolls back a failed second completion and can retry the whole day', function (string $client) {
    $this->actingAs($this->reader)->post(route('plans.subscribe', $this->plan), ['start_day' => 4])->assertRedirect();
    if ($client === 'mobile') {
        Sanctum::actingAs($this->reader, ['mobile']);
        $url = '/api/v1/plans/genesis';
        $payload = ['action' => 'log', 'revision' => ($this->state)()['revision'], 'day' => 4];
    } else {
        $url = route('plans.logAll', $this->plan);
        $payload = ['day' => 4];
    }

    $attempts = 0;
    ReadingPlanDayCompletion::creating(function () use (&$attempts): void {
        if (++$attempts === 2) {
            throw new RuntimeException('Simulated completion failure');
        }
    });

    $this->postJson($url, $payload)->assertServerError();
    expect($attempts)->toBe(2);
    $this->assertDatabaseCount('reading_logs', 0);
    $this->assertDatabaseCount('reading_plan_day_completions', 0);

    $this->postJson($url, $payload)->assertSuccessful();
    $this->assertDatabaseCount('reading_logs', 2);
    $this->assertDatabaseCount('reading_plan_day_completions', 2);
})->with(['mobile', 'web']);

it('only offers to apply matching logs for unfinished chapters', function () {
    $this->actingAs($this->reader)->post(route('plans.subscribe', $this->plan), ['start_day' => 4])->assertRedirect();
    $this->postJson(route('plans.logChapter', $this->plan), ['day' => 4, 'book_id' => 1, 'chapter' => 2])->assertOk();
    $this->travel(1)->day();

    foreach ([2 => 0, 3 => 1] as $chapter => $applicable) {
        ReadingLog::factory()->for($this->reader)->create([
            'book_id' => 1, 'chapter' => $chapter, 'date_read' => '2026-06-02',
        ]);
        $this->get(route('plans.today', $this->plan))->assertInertia(fn (Assert $page) => $page
            ->where('unlinkedTodayChaptersCount', $applicable));
    }

    $this->postJson(route('plans.applyTodaysReadings', $this->plan), ['day' => 4])
        ->assertOk()->assertJsonPath('today.unlinkedTodayChaptersCount', 0);
    $this->assertDatabaseCount('reading_logs', 3);
    $this->assertDatabaseCount('reading_plan_day_completions', 2);
});

it('keeps Matthew 1 on its earlier M’Cheyne day when it repeats on the same date', function () {
    // Reduce M’Cheyne to the two days that share Matthew 1.
    $matthew = ['book_id' => 40, 'book_name' => 'Matthew', 'chapter' => 1];
    $this->plan->update(['days' => [
        ['day' => 1, 'label' => 'Matthew 1', 'chapters' => [$matthew]],
        ['day' => 172, 'label' => 'Isaiah 53; Matthew 1', 'chapters' => [
            ['book_id' => 23, 'book_name' => 'Isaiah', 'chapter' => 53],
            $matthew,
        ]],
    ]]);
    Sanctum::actingAs($this->reader, ['mobile']);
    $save = fn (array $body) => $this->postJson('/api/v1/plans/genesis', $body + [
        'revision' => ($this->state)()['revision'],
    ]);
    $save(['action' => 'start', 'start_day' => 1])->assertNoContent();
    $save(['action' => 'log', 'day' => 1])->assertNoContent();
    $later = ['action' => 'log', 'day' => 172];
    $save($later + ['chapter_key' => '40-1'])->assertConflict();
    $save($later)->assertConflict();
    $this->assertDatabaseCount('reading_logs', 1);
    expect(ReadingPlanDayCompletion::sole()->reading_plan_day)->toBe(1)
        ->and(($this->state)()['plans'][0]['subscription']['day'])->toBe(172);

    $this->travel(1)->day();
    $save($later)->assertNoContent();
    expect(($this->state)()['plans'][0]['subscription']['complete'])->toBeTrue();
});

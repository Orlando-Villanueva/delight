<?php

use App\Enums\OnboardingStep;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Services\ReadingLogService;
use App\Services\ReadingPlanService;
use Laravel\Sanctum\Sanctum;

it('offers John once, rejects arbitrary and stale checkoffs, and continues after the first log', function () {
    $user = User::factory()->create();
    $revision = $this->actingAs($user)->getJson('/dashboard')->assertOk()
        ->assertJsonPath('home.starter.chapter', 1)->assertJsonPath('home.starter.book_id', 43)->json('home.revision');
    $action = ['revision' => $revision, 'action' => 'independent', 'book_id' => 43, 'chapter' => 1];
    $this->postJson('/dashboard/reading', ['chapter' => 2] + $action)->assertConflict();
    expect($user->onboardingStepEvents()->count())->toBe(0);
    $this->postJson('/dashboard/reading', $action)->assertOk()->assertJsonPath('first', true);
    $this->postJson('/dashboard/reading', $action)->assertConflict();
    expect($user->readingLogs()->count())->toBe(1);
    expect($user->onboardingStepEvents()->orderBy('id')->pluck('step')->all())
        ->toBe([OnboardingStep::LogFlowReached, OnboardingStep::FirstReadingCompleted]);
    $this->getJson('/dashboard')->assertJsonPath('home.suggestions.0.chapter', 2)
        ->assertJsonPath('home.starter', null)->assertJsonPath('hasReadToday', true);
});

it('keeps the plan incomplete after a single reading and applies matches without creating another log', function () {
    $user = User::factory()->create();
    $plan = ReadingPlan::factory()->create(['days' => [
        ['day' => 1, 'label' => 'Genesis 1–3', 'chapters' => array_map(fn ($i) => ['book_id' => 1, 'chapter' => $i, 'book_name' => 'Genesis'], [1, 2, 3])],
        ['day' => 2, 'label' => 'Genesis 4', 'chapters' => [['book_id' => 1, 'chapter' => 4, 'book_name' => 'Genesis']]],
    ]]);
    app(ReadingPlanService::class)->subscribe($user, $plan);
    app(ReadingLogService::class)->logReading($user, ['book_id' => 1, 'chapter' => 3]);
    $revision = $this->actingAs($user)->getJson('/dashboard')->assertJsonPath('home.plan.chapters.2.logged_today', true)->json('home.revision');
    $action = ['action' => 'plan', 'book_id' => 1];
    $this->postJson('/dashboard/reading', $action + ['chapter' => 1, 'revision' => $revision])->assertOk();
    $next = $this->getJson('/dashboard')->assertJsonPath('home.plan.complete', false)
        ->assertJsonPath('hasReadToday', true)->assertJsonPath('home.plan.chapters.1.completed', false)->json('home.revision');
    $this->postJson('/dashboard/reading', ['action' => 'apply', 'revision' => $revision])->assertConflict();
    $this->postJson('/dashboard/reading', ['action' => 'apply', 'revision' => $next])->assertOk();
    expect($user->readingLogs()->count())->toBe(2);
    $revision = $this->getJson('/dashboard')->assertJsonPath('home.plan.chapters.2.completed', true)->json('home.revision');
    $this->postJson('/dashboard/reading', $action + ['chapter' => 2, 'revision' => $revision])->assertOk();
    $this->getJson('/dashboard')->assertJsonPath('home.plan.complete', true)->assertJsonPath('home.plan.next_day', 2);
});

it('binds a home action to the account and local day', function () {
    $user = User::factory()->create();
    $action = ['revision' => $this->actingAs($user)->getJson('/dashboard')->json('home.revision'), 'action' => 'independent', 'book_id' => 43, 'chapter' => 1];
    $this->actingAs(User::factory()->create())->postJson('/dashboard/reading', $action)->assertConflict();
    $this->travel(1)->day();
    $this->actingAs($user)->postJson('/dashboard/reading', $action)->assertConflict();
    $this->assertDatabaseCount('reading_logs', 0);
});

it('uses the mobile account locale and reconciles a confirmed checkoff across clients', function () {
    $user = User::factory()->create(['preferred_locale' => 'fr']);
    $token = $user->createToken('Phone', ['mobile'])->plainTextToken;
    $revision = $this->withToken($token)->getJson('/api/v1/bootstrap')
        ->assertJsonPath('data.home.starter.book_name', 'Jean')->json('data.home.revision');
    $action = ['revision' => $revision, 'action' => 'independent', 'chapter' => 1, 'book_id' => 43];
    $this->withToken($token)->postJson('/api/v1/home/reading', $action)->assertOk()->assertJsonPath('first', true);
    $this->withToken($token)->postJson('/api/v1/home/reading', $action)->assertConflict();
    $this->actingAs($user)->getJson('/dashboard')->assertJsonPath('home.suggestions.0.chapter', 2);
});

it('protects the mobile checkoff with the mobile ability', function () {
    Sanctum::actingAs(User::factory()->create(), ['reporting']);
    $this->postJson('/api/v1/home/reading', [])->assertForbidden();
});

it('identifies the reader context independently of changes to reading progress', function () {
    $user = User::factory()->create();
    $context = $this->actingAs($user)->getJson('/dashboard')->assertOk()->json('readerContext');
    expect($context)->toBeString()->not->toBeEmpty();
    app(ReadingLogService::class)->logReading($user, ['book_id' => 43, 'chapter' => 1]);
    $this->getJson('/dashboard')->assertJsonPath('readerContext', $context);

    $other = $this->actingAs(User::factory()->create())->getJson('/dashboard')->assertOk();
    expect($other->json('readerContext'))->not->toBe($context);
});

it('returns an absolute next midnight across a daylight saving transition and for legacy timezones', function () {
    $this->travelTo(now('UTC')->setDate(2026, 3, 8)->setTime(15, 0));
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);
    $this->actingAs($user)->getJson('/dashboard')->assertJsonPath('home.next_day_at', strtotime('2026-03-09 04:00 UTC') * 1000);
    $user->forceFill(['reading_timezone' => 'Factory'])->save();
    $this->getJson('/dashboard')->assertJsonPath('home.next_day_at', strtotime('2026-03-09 00:00 UTC') * 1000);
});

it('refreshes the shared Plans link after a reader changes plans on another client', function () {
    $user = User::factory()->create();
    $plans = app(ReadingPlanService::class);
    $first = homeSingleChapterPlan();
    $second = homeSingleChapterPlan();
    $plans->subscribe($user, $first);
    $old = $this->actingAs($user)->getJson('/dashboard')->assertJsonPath('home.plan.slug', $first->slug)->json('readerContext');
    $plans->subscribe($user, $second);
    $new = $this->getJson('/dashboard')->assertJsonPath('home.plan.slug', $second->slug)->json('readerContext');
    expect($new)->not->toBe($old);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('readerContext', $new)
        ->where('reader.urls.plans', route('plans.today', $second)));
});

it('preserves an earlier Log visit when the first reading is saved from the plan card', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/logs/create')->assertOk();
    $visit = $user->onboardingStepEvents()->where('step', OnboardingStep::LogFlowReached)->sole();
    $this->travel(5)->minutes();
    $plan = homeSingleChapterPlan();
    app(ReadingPlanService::class)->subscribe($user, $plan);
    $home = $this->getJson('/dashboard')->json('home');
    $chapter = $home['plan']['chapters'][0];
    $this->postJson('/dashboard/reading', [
        'revision' => $home['revision'], 'action' => 'plan', 'book_id' => $chapter['book_id'], 'chapter' => $chapter['chapter'],
    ])->assertOk()->assertJsonPath('first', true);
    expect($visit->fresh()->occurred_at->equalTo($visit->occurred_at))->toBeTrue();
});

function homeSingleChapterPlan(): ReadingPlan
{
    return ReadingPlan::factory()->create(['days' => [[
        'day' => 1, 'label' => 'Genesis 1',
        'chapters' => [['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => 1]],
    ]]]);
}

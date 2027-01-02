<?php

use App\Models\ReadingLog;
use App\Models\ReadingPlan;
use App\Models\ReadingPlanDayCompletion;
use App\Models\ReadingPlanSubscription;
use App\Models\User;
use App\Services\HomePlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setTimezone('UTC')->setDate(2026, 12, 28)->setTime(4, 0));
    $this->user = User::factory()->create(['reading_timezone' => 'America/Toronto']);
    $this->plan = ReadingPlan::factory()->create(['name' => 'Test Reading Plan', 'days' => [
        ['day' => 1, 'label' => 'Genesis 1-3', 'chapters' => array_map(fn ($n) => ['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => $n], [1, 2, 3])],
        ['day' => 2, 'label' => 'Genesis 4-6', 'chapters' => array_map(fn ($n) => ['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => $n], [4, 5, 6])],
    ]]);
    $this->subscription = ReadingPlanSubscription::create(['user_id' => $this->user->id, 'reading_plan_id' => $this->plan->id, 'started_at' => '2026-12-01', 'start_day' => 1, 'is_active' => true]);
});

function homePlanLog(User $user, ReadingPlanSubscription $subscription, int $day, int $chapter, bool $linked = true): void
{
    $log = ReadingLog::create(['user_id' => $user->id, 'book_id' => 1, 'chapter' => $chapter, 'passage_text' => 'Genesis '.$chapter, 'date_read' => '2026-12-27']);
    if ($linked) {
        ReadingPlanDayCompletion::create(['reading_log_id' => $log->id, 'reading_plan_subscription_id' => $subscription->id, 'reading_plan_day' => $day]);
    }
}

it('shows partial plan credit and eligible local-day matches separately', function () {
    homePlanLog($this->user, $this->subscription, 1, 1);
    homePlanLog($this->user, $this->subscription, 1, 3, false);
    $state = app(HomePlanService::class)->forUser($this->user);
    expect($state['day'])->toBe(1)->and($state['complete'])->toBeFalse()
        ->and(array_column($state['chapters'], 'completed'))->toBe([true, false, false])
        ->and(array_column($state['chapters'], 'logged_today'))->toBe([false, false, true])
        ->and($state['excluded_keys'])->toBe(['1-1', '1-2', '1-3', '1-4', '1-5', '1-6']);
});

it('keeps completion today then resumes on rollover and honors reading ahead', function () {
    foreach ([1, 2, 3] as $chapter) {
        homePlanLog($this->user, $this->subscription, 1, $chapter);
    }
    $service = app(HomePlanService::class);
    $state = $service->forUser($this->user);
    expect($state['day'])->toBe(1)->and($state['complete'])->toBeTrue()->and($state['next_day'])->toBe(2)
        ->and($state['url'])->toBe(route('plans.today', ['plan' => $this->plan, 'day' => 2]));
    $this->travel(2)->hours();
    expect($service->forUser($this->user)['day'])->toBe(2);
    $this->travel(-2)->hours();
    homePlanLog($this->user, $this->subscription, 2, 4);
    homePlanLog($this->user, $this->subscription, 2, 5);
    $state = $service->forUser($this->user);
    expect($state['day'])->toBe(2)->and(array_column($state['chapters'], 'completed'))->toBe([true, true, false]);
    $this->travel(2)->hours();
    expect($service->forUser($this->user)['day'])->toBe(2);
});

it('keeps a finished plan complete and ignores empty plans', function () {
    foreach ([1, 2, 3, 4, 5, 6] as $chapter) {
        homePlanLog($this->user, $this->subscription, $chapter <= 3 ? 1 : 2, $chapter);
    }
    $this->travel(2)->days();
    $state = app(HomePlanService::class)->forUser($this->user);
    expect($state['excluded_keys'])->toBe([]);
    expect($state['complete'])->toBeTrue()->and($state['day'])->toBe(2)->and($state['next_day'])->toBeNull();
    $this->plan->update(['days' => []]);
    expect(app(HomePlanService::class)->forUser($this->user))->toBeNull();
});

it('does not treat an empty assignment as completed or skip it', function () {
    $days = $this->plan->days;
    $days[0]['chapters'] = [];
    $this->plan->update(['days' => $days]);
    expect(app(HomePlanService::class)->forUser($this->user))->toBeNull();
});

it('does not let an out-of-order completion hide an earlier unfinished day', function () {
    foreach ([4, 5, 6] as $chapter) {
        homePlanLog($this->user, $this->subscription, 2, $chapter);
    }

    $state = app(HomePlanService::class)->forUser($this->user);
    expect($state['day'])->toBe(1)->and($state['complete'])->toBeFalse()
        ->and(array_column($state['chapters'], 'completed'))->toBe([false, false, false]);
});

it('omits inactive subscriptions and unavailable plans', function () {
    $service = app(HomePlanService::class);
    $this->subscription->update(['is_active' => false]);
    expect($service->forUser($this->user))->toBeNull();
    $this->subscription->update(['is_active' => true]);
    $this->plan->update(['is_active' => false]);
    expect($service->forUser($this->user))->toBeNull();
    $this->plan->update(['is_active' => true, 'slug' => 'catholic-canonical']);
    $this->user->forceFill(['deuterocanonical_books_enabled_at' => null])->save();
    expect($service->forUser($this->user))->toBeNull();
    $this->user->forceFill(['deuterocanonical_books_enabled_at' => now()])->save();
    expect($service->forUser($this->user))->not->toBeNull();
});

it('shows the most recently finished assignment when a plan is completed out of order', function () {
    foreach ([4, 5, 6] as $chapter) {
        homePlanLog($this->user, $this->subscription, 2, $chapter);
    }
    $this->travel(1)->day();
    foreach ([1, 2, 3] as $chapter) {
        homePlanLog($this->user, $this->subscription, 1, $chapter);
    }

    $state = app(HomePlanService::class)->forUser($this->user);
    expect($state['day'])->toBe(1)->and($state['complete'])->toBeTrue()
        ->and($state['next_day'])->toBeNull()
        ->and($state['url'])->toBe(route('plans.today', ['plan' => $this->plan, 'day' => 1]));
});

it('breaks tied completion timestamps by the latest completion id', function () {
    foreach ([4, 5, 6, 1, 2, 3] as $chapter) {
        homePlanLog($this->user, $this->subscription, $chapter <= 3 ? 1 : 2, $chapter);
    }

    expect(app(HomePlanService::class)->forUser($this->user)['day'])->toBe(1);
});

it('confirms the day just finished before a gap even when a later day was completed first', function () {
    $days = $this->plan->days;
    $days[] = ['day' => 3, 'label' => 'Genesis 7', 'chapters' => [['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => 7]]];
    $this->plan->update(['days' => $days]);
    foreach ([4, 5, 6, 1, 2, 3] as $chapter) {
        homePlanLog($this->user, $this->subscription, $chapter <= 3 ? 1 : 2, $chapter);
    }

    expect(app(HomePlanService::class)->forUser($this->user))->toMatchArray([
        'day' => 1, 'complete' => true, 'next_day' => 3,
    ]);
});

it('skips a passage credited to another assignment today and makes it available tomorrow', function () {
    $days = $this->plan->days;
    $days[1]['chapters'][] = $days[0]['chapters'][0];
    $this->plan->update(['days' => $days]);
    homePlanLog($this->user, $this->subscription, 2, 1);
    $state = $this->actingAs($this->user)->getJson('/dashboard')
        ->assertJsonPath('home.plan.chapters.0.credited_elsewhere', true)->json('home');
    $action = ['action' => 'plan', 'revision' => $state['revision'], 'book_id' => 1];
    $this->postJson('/dashboard/reading', $action + ['chapter' => 1])->assertConflict();
    $this->postJson('/dashboard/reading', $action + ['chapter' => 2])->assertOk();
    expect($this->subscription->dayCompletions()->orderBy('id')->pluck('reading_plan_day')->all())->toBe([2, 1]);
    $this->travel(2)->hours();
    $this->getJson('/dashboard')->assertJsonPath('home.plan.chapters.0.credited_elsewhere', false);
});

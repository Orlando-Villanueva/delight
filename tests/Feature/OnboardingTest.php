<?php

use App\Models\ReadingLog;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function () {
    Carbon::setTestNow();
});

it('shows onboarding modal for new users on dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
            ->where('onboarding.show', true)
            ->where('onboarding.canRemind', true)
            ->where('onboarding.dismissUrl', route('onboarding.dismiss'))
            ->where('onboarding.remindUrl', route('onboarding.remind'))
            ->where('onboarding.plansUrl', route('plans.index')));
});

it('does not show onboarding for users with readings', function () {
    $user = User::factory()->create();
    ReadingLog::factory()->for($user)->create([
        'passage_text' => 'John 1',
        'date_read' => now(),
    ]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
            ->where('onboarding.show', false));
});

it('dismisses onboarding and sets timestamp', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/onboarding/dismiss')
        ->assertNoContent();

    expect($user->fresh()->onboarding_dismissed_at)->not->toBeNull();
    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'dismissed',
    ]);
});

it('keeps onboarding actions compatible with JSON clients', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withHeader('Accept', 'application/json')
        ->post(route('onboarding.dismiss'))
        ->assertNoContent();

    expect($user->fresh()->onboarding_dismissed_at)->not->toBeNull();
});

it('stores onboarding reminder request for eligible users', function () {
    $now = Carbon::create(2026, 2, 22, 9, 30, 0);
    Carbon::setTestNow($now);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    $freshUser = $user->fresh();

    expect($freshUser->onboarding_dismissed_at)->not->toBeNull();
    expect($freshUser->onboarding_reminder_requested_at)->not->toBeNull();
    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'dismissed',
    ]);
    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'reminder_requested',
    ]);
});

it('does not store duplicate reminders on repeated clicks', function () {
    $firstClick = Carbon::create(2026, 2, 22, 11, 0, 0);
    Carbon::setTestNow($firstClick);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    Carbon::setTestNow($firstClick->copy()->addMinutes(10));

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    expect($user->fresh()->onboarding_reminder_requested_at?->equalTo($firstClick))->toBeTrue();
    expect(DB::table('onboarding_step_events')
        ->where('user_id', $user->id)
        ->where('step', 'dismissed')
        ->count())->toBe(1);
    expect(DB::table('onboarding_step_events')
        ->where('user_id', $user->id)
        ->where('step', 'reminder_requested')
        ->count())->toBe(1);
});

it('does nothing when reminder requested for dismissed users', function () {
    $user = User::factory()->create([
        'onboarding_dismissed_at' => now()->subMinute(),
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    expect($user->fresh()->onboarding_reminder_requested_at)->toBeNull();
});

it('does nothing when reminder requested for users with readings', function () {
    $user = User::factory()->create();
    ReadingLog::factory()->for($user)->create([
        'passage_text' => 'John 1',
        'date_read' => now()->toDateString(),
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    expect($user->fresh()->onboarding_reminder_requested_at)->toBeNull();
});

it('does nothing when reminder requested for already celebrated users', function () {
    $user = User::factory()->create([
        'celebrated_first_reading_at' => now()->subMinute(),
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    expect($user->fresh()->onboarding_reminder_requested_at)->toBeNull();
});

it('dismisses onboarding without storing reminder for opted-out users', function () {
    $user = User::factory()->create([
        'marketing_emails_opted_out_at' => now()->subHour(),
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.remind'))
        ->assertNoContent();

    $freshUser = $user->fresh();

    expect($freshUser->onboarding_dismissed_at)->not->toBeNull();
    expect($freshUser->onboarding_reminder_requested_at)->toBeNull();
    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'dismissed',
    ]);
    $this->assertDatabaseMissing('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'reminder_requested',
    ]);
});

it('records when a pre-first-reading user reaches the log flow', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('logs.create'))
        ->assertOk();

    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'log_flow_reached',
    ]);
});

it('records when a pre-first-reading user reaches the reading plans page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk();

    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'plan_browser_reached',
    ]);
});

it('records when a pre-first-reading user selects a reading plan', function () {
    $user = User::factory()->create();
    $plan = ReadingPlan::create([
        'slug' => 'onboarding-plan',
        'name' => 'Onboarding Plan',
        'description' => 'A starter plan',
        'days' => [
            [
                'day' => 1,
                'label' => 'Genesis 1',
                'chapters' => [
                    ['book_id' => 1, 'book_name' => 'Genesis', 'chapter' => 1],
                ],
            ],
        ],
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->post(route('plans.subscribe', $plan))
        ->assertRedirect(route('plans.today', $plan));

    $this->assertDatabaseHas('onboarding_step_events', [
        'user_id' => $user->id,
        'step' => 'plan_selected',
    ]);
});

it('shows reminder CTA for opted-in users and hides it for opted-out users', function () {
    $optedInUser = User::factory()->create();
    $optedOutUser = User::factory()->create([
        'marketing_emails_opted_out_at' => now()->subDay(),
    ]);

    $this->actingAs($optedInUser)
        ->get('/dashboard')
        ->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
            ->where('onboarding.canRemind', true));

    $this->actingAs($optedOutUser)
        ->get('/dashboard')
        ->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
            ->where('onboarding.canRemind', false));
});

it('keeps onboarding server actions available to the client', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
            ->where('onboarding.dismissUrl', route('onboarding.dismiss'))
            ->where('onboarding.remindUrl', route('onboarding.remind')));
});

it('preserves welcome eligibility whether login starts directly or from settings', function (bool $deepLink) {
    $user = User::factory()->create();

    if ($deepLink) {
        $this->get('/settings')->assertRedirect('/login')->assertSessionHas('url.intended', url('/settings'));
    }

    $this->get('/login')->assertOk();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect($deepLink ? '/settings' : '/dashboard');
    $this->assertAuthenticatedAs($user);

    if ($deepLink) {
        $this->get('/settings')->assertOk();
    }
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('onboarding.show', true));
})->with(['direct login' => false, 'settings deep link' => true]);

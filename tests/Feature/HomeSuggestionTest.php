<?php

use App\Models\ReadingLog;
use App\Models\ReadingPlanDayCompletion;
use App\Models\ReadingPlanSubscription;
use App\Models\User;
use App\Services\HomeSuggestionService;
use App\Services\ReadingPlanService;
use Carbon\Carbon;

function homeReading(User $user, int $book, int $chapter, string $date): ReadingLog
{
    return ReadingLog::factory()->for($user)->create([
        'book_id' => $book,
        'chapter' => $chapter,
        'date_read' => $date,
    ]);
}

it('returns an empty first state without dated readings', function () {
    $user = User::factory()->create();

    expect(app(HomeSuggestionService::class)->forUser($user))->toBe([
        'suggestions' => [], 'returning' => false, 'last' => null, 'first' => true, 'recent_book_ids' => [],
    ]);
});

it('ranks established sequences by final chapter then run length and ignores intervening books', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    foreach ([20, 21, 22, 23, 24] as $chapter) {
        homeReading($user, 19, $chapter, '2026-12-19');
    }
    homeReading($user, 32, 2, '2026-12-19');
    homeReading($user, 43, 1, '2026-12-19');
    homeReading($user, 32, 3, '2026-12-19');
    homeReading($user, 43, 2, '2026-12-19');

    $result = app(HomeSuggestionService::class)->forUser($user);

    expect($result['suggestions'])->toBe([
        ['book_id' => 32, 'book_name' => 'Jonah', 'chapter' => 4],
        ['book_id' => 19, 'book_name' => 'Psalms', 'chapter' => 25],
    ]);
    expect($result['recent_book_ids'])->toBe([43, 32, 19]);
});

it('allows only the first two independent books their own first-use windows', function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 43, 5, '2026-12-01');
    homeReading($user, 19, 23, '2026-12-09');
    homeReading($user, 32, 1, '2026-12-10');

    $service = app(HomeSuggestionService::class);
    expect(array_column($service->forUser($user)['suggestions'], 'book_id'))->toBe([19, 43]);
    $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
    expect(array_column($service->forUser($user)['suggestions'], 'book_id'))->toBe([19]);
});

it('does not establish a sequence from nonconsecutive readings and excludes plan overlaps', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 43, 1, '2026-11-01');
    homeReading($user, 43, 3, '2026-12-19');
    homeReading($user, 19, 23, '2026-12-19');
    homeReading($user, 19, 24, '2026-12-20');

    $result = app(HomeSuggestionService::class)->forUser($user, ['19-25']);

    expect($result['suggestions'])->toBe([]);
});

it('offers only the last established sequence after a long absence', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 43, 1, '2026-11-01');
    homeReading($user, 43, 2, '2026-11-02');
    $service = app(HomeSuggestionService::class);

    expect($service->forUser($user)['suggestions'])->toBe([['book_id' => 43, 'book_name' => 'John', 'chapter' => 3]]);
    homeReading($user, 19, 23, '2026-11-03');
    $result = $service->forUser($user);
    expect($result['returning'])->toBeTrue();
    expect($result['suggestions'])->toBe([]);
    expect($result['last'])->toBe('Psalms 23');
});

it('expires each book separately and restores an established sequence when resumed', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 43, 1, '2026-12-01');
    homeReading($user, 43, 2, '2026-12-02');
    homeReading($user, 19, 20, '2026-12-19');
    homeReading($user, 19, 21, '2026-12-20');
    $service = app(HomeSuggestionService::class);

    expect(array_column($service->forUser($user)['suggestions'], 'book_id'))->toBe([19]);
    homeReading($user, 43, 3, '2026-12-20');
    expect(array_column($service->forUser($user)['suggestions'], 'book_id'))->toBe([43, 19]);
});

it('never uses plan-linked readings to seed a sequence while retaining their recent context', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    $subscription = ReadingPlanSubscription::factory()->for($user)->create();
    $log = homeReading($user, 43, 1, '2026-12-19');
    ReadingPlanDayCompletion::create(['reading_log_id' => $log->id, 'reading_plan_subscription_id' => $subscription->id, 'reading_plan_day' => 1]);
    homeReading($user, 43, 2, '2026-12-20');

    $result = app(HomeSuggestionService::class)->forUser($user);

    expect($result['suggestions'])->toBe([['book_id' => 43, 'book_name' => 'John', 'chapter' => 3]]);
    expect($result['recent_book_ids'])->toBe([43]);
    $this->travel(15)->days();
    expect(app(HomeSuggestionService::class)->forUser($user)['suggestions'])->toBe([]);
});

it('uses the reader local date and selected language and stops at the final chapter', function () {
    $this->travelTo(Carbon::parse('2026-12-20 02:00:00 UTC'));
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto', 'preferred_locale' => 'en']);
    app()->setLocale('fr');
    homeReading($user, 43, 1, '2026-12-05');
    homeReading($user, 43, 2, '2026-12-05');
    homeReading($user, 32, 3, '2026-12-19');
    homeReading($user, 32, 4, '2026-12-19');

    $result = app(HomeSuggestionService::class)->forUser($user);

    expect($result['suggestions'])->toBe([['book_id' => 43, 'book_name' => 'Jean', 'chapter' => 3]]);
    expect($result['last'])->toBe('Jonas 4');
    expect($result['returning'])->toBeFalse();
});

it('respects the selected canon when a book has extended chapters', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 17, 9, '2026-12-19');
    homeReading($user, 17, 10, '2026-12-20');
    $service = app(HomeSuggestionService::class);

    expect($service->forUser($user)['suggestions'])->toBe([]);
    $user->forceFill(['deuterocanonical_books_enabled_at' => now()])->save();
    expect($service->forUser($user)['suggestions'][0]['chapter'])->toBe(11);
});

it('suppresses a suggested chapter already logged today through a plan', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 43, 1, '2026-12-18');
    homeReading($user, 43, 2, '2026-12-19');
    $planLog = homeReading($user, 43, 3, '2026-12-20');
    $subscription = ReadingPlanSubscription::factory()->for($user)->create();
    ReadingPlanDayCompletion::create(['reading_log_id' => $planLog->id, 'reading_plan_subscription_id' => $subscription->id, 'reading_plan_day' => 1]);

    expect(app(HomeSuggestionService::class)->forUser($user)['suggestions'])->toBe([]);
});

it('does not revive the first-use exception after a broken sequence', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    homeReading($user, 43, 1, '2026-12-18');
    homeReading($user, 43, 3, '2026-12-19');
    $service = app(HomeSuggestionService::class);

    expect($service->forUser($user)['suggestions'])->toBe([]);
    homeReading($user, 43, 4, '2026-12-20');
    expect($service->forUser($user)['suggestions'])->toBe([['book_id' => 43, 'book_name' => 'John', 'chapter' => 5]]);
});

it('does not suggest a plan-only sequence after leaving the plan', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $user = User::factory()->create();
    $subscription = ReadingPlanSubscription::factory()->for($user)->create();
    foreach ([1, 2] as $chapter) {
        $log = homeReading($user, 43, $chapter, '2026-12-19');
        ReadingPlanDayCompletion::create(['reading_log_id' => $log->id, 'reading_plan_subscription_id' => $subscription->id, 'reading_plan_day' => 1]);
    }
    $suggestions = app(HomeSuggestionService::class);

    expect($suggestions->forUser($user)['suggestions'])->toBe([]);
    app(ReadingPlanService::class)->unsubscribe($user, $subscription->plan);
    expect($suggestions->forUser($user)['suggestions'])->toBe([]);
    expect($suggestions->forUser($user)['recent_book_ids'])->toBe([43]);
});

it('keeps an existing reader out of onboarding when their first log is tomorrow in the new timezone', function () {
    $this->travelTo(Carbon::parse('2026-12-20 12:00:00', 'UTC'));
    $user = User::factory()->create(['reading_timezone' => 'Pacific/Kiritimati']);
    homeReading($user, 43, 1, '2026-12-21');
    $user->forceFill(['reading_timezone' => 'Pacific/Honolulu'])->save();

    $this->actingAs($user)->getJson('/dashboard')->assertJsonPath('home.first', false)
        ->assertJsonPath('home.starter', null)->assertJsonPath('home.suggestions', []);
});

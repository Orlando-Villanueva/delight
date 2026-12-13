<?php

use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\AnnualRecapService;
use App\Services\BibleReferenceService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

function externalForm(User $user): array
{
    $props = test()->actingAs($user)->get(route('external-reading.edit'))->assertOk()->inertiaProps();

    return [
        'revision' => $props['revision'],
        'entries' => array_map(fn (array $section): array => Arr::only($section, ['total', 'chapters']), $props['sections']),
    ];
}

it('saves reviewed totals once, leaves dated activity empty and keeps earned wins after correction', function () {
    $user = User::factory()->create();
    $before = $this->actingAs($user)->getJson(route('dashboard'))->assertOk()->json();
    $data = externalForm($user);
    foreach (array_keys($data['entries']) as $key) {
        $data['entries'][$key]['total'] = 2;
    }
    $data['entries']['1:1']['total'] = 5;
    $data['entries']['19:1']['chapters'] = [1, 23, 139];

    $this->putJson(route('external-reading.update'), $data)->assertNoContent();
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();

    $dashboard = $this->getJson(route('dashboard'))->assertOk()
        ->assertJsonPath('bookProgress.bible_completions', 2)
        ->assertJsonPath('bookProgress.old_testament.testament_completions', 2)
        ->assertJsonPath('bookProgress.old_testament.processed_books.0.completed_count', 5)
        ->assertJsonPath('bookProgress.next_completion_chapters', 53)
        ->assertJsonPath('summary.bookCompletions', 135)
        ->assertJsonPath('summary.daysRead', 0)
        ->assertJsonPath('summary.totalChapters', 0)->json();
    foreach (['streak', 'calendar', 'hasReadToday', 'recentActivity', 'recap'] as $field) {
        expect($dashboard[$field])->toEqual($before[$field]);
    }
    expect($user->readingLogs()->count())->toBe(0)
        ->and($user->achievements()->where('achievement_key', 'first_reading')->exists())->toBeFalse()
        ->and($user->achievements()->whereNotNull('completed_on')->exists())->toBeFalse()
        ->and($user->achievements()->where('achievement_key', 'book_completed')->count())->toBe(135)
        ->and($user->achievements()->where('achievement_key', 'testament_completed')->count())->toBe(4)
        ->and($user->achievements()->where('achievement_key', 'bible_completed')->count())->toBe(2);

    $edit = externalForm($user);
    expect($edit['entries'])->toEqual($data['entries']);
    $edit['entries']['1:1']['total'] = 1;
    $edit['entries']['19:1']['chapters'] = [];
    $this->putJson(route('external-reading.update'), $edit)->assertNoContent();
    $this->putJson(route('external-reading.update'), $data)->assertJsonValidationErrors('revision');
    $this->getJson(route('dashboard'))->assertJsonPath('bookProgress.bible_completions', 1)
        ->assertJsonPath('bookProgress.old_testament.processed_books.0.completed_count', 1);
    expect($user->achievements()->where('achievement_key', 'bible_completed')->count())->toBe(2)
        ->and($user->achievements()->where('achievement_key', 'book_completed')->count())->toBe(135);
});

it('combines partial chapters with dated coverage without changing logs, recap or recognition dates', function () {
    $user = User::factory()->create();
    $log = ReadingLog::factory()->for($user)->create(['book_id' => 8, 'chapter' => 4, 'passage_text' => 'Ruth 4', 'date_read' => '2026-01-02']);
    $before = app(AnnualRecapService::class)->getRecap($user, 2026);
    $data = externalForm($user);
    $data['entries']['8:1']['chapters'] = [1, 2, 3];
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();
    $this->getJson(route('dashboard'))->assertJsonPath('bookProgress.old_testament.processed_books.7.completed_count', 1)
        ->assertJsonPath('summary.totalChapters', 1);
    expect($user->achievements()->where('achievement_key', 'first_reading')->exists())->toBeFalse()
        ->and($user->readingLogs()->sole()->getRawOriginal())->toBe($log->fresh()->getRawOriginal())
        ->and(app(AnnualRecapService::class)->getRecap($user, 2026))->toEqual($before);

    foreach ([1, 2, 3] as $chapter) {
        ReadingLog::factory()->for($user)->create(['book_id' => 8, 'chapter' => $chapter, 'date_read' => '2026-01-02']);
    }
    app(AchievementService::class)->evaluateAndAward($user, reconcileExistingCompletionDates: true);
    expect($user->achievements()->where('context_key', 'book:8')->sole()->completed_on)->toBeNull();
});

it('preserves hidden books and additional chapters without extending prior readings', function () {
    $user = User::factory()->create();
    $data = externalForm($user);
    $data['entries']['27:1']['total'] = 2;
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();
    $user->forceFill(['deuterocanonical_books_enabled_at' => now()])->save();
    $edit = externalForm($user);
    expect($edit['entries']['27:13']['total'])->toBe(0)
        ->and($edit['entries']['67:1']['total'])->toBe(0);
    $this->getJson(route('dashboard'))->assertJsonPath('bookProgress.old_testament.processed_books.26.completed_count', 0)
        ->assertJsonPath('bookProgress.old_testament.processed_books.26.chapters_read', 12);
    $edit['entries']['27:13']['chapters'] = [14];
    $edit['entries']['67:1']['total'] = 1;
    $this->putJson(route('external-reading.update'), $edit)->assertNoContent();
    $user->forceFill(['deuterocanonical_books_enabled_at' => null])->save();
    $this->putJson(route('external-reading.update'), $edit)->assertJsonValidationErrors('entries');
    $canonical = externalForm($user);
    $canonical['entries']['27:1']['total'] = 1;
    $this->putJson(route('external-reading.update'), $canonical)->assertNoContent();
    $user->forceFill(['deuterocanonical_books_enabled_at' => now()])->save();
    $restored = externalForm($user);
    expect($restored['entries']['27:13']['chapters'])->toBe([14])
        ->and($restored['entries']['67:1']['total'])->toBe(1);
});

it('rejects guests, account switches, incomplete forms and invalid chapters', function () {
    $this->get(route('external-reading.edit'))->assertRedirect();
    $this->putJson(route('external-reading.update'))->assertUnauthorized();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $data = externalForm($user);
    $data['entries']['1:1']['total'] = 1;
    $this->actingAs($other)->putJson(route('external-reading.update'), $data)->assertJsonValidationErrors('revision');
    $this->actingAs($user);
    foreach ([[2, 2], [51], range(1, 50)] as $invalid) {
        $data['entries']['1:1']['chapters'] = $invalid;
        $this->putJson(route('external-reading.update'), $data)->assertJsonValidationErrors('entries');
    }
    unset($data['entries']['1:1']);
    $this->putJson(route('external-reading.update'), $data)->assertJsonValidationErrors('entries');
    $this->assertDatabaseCount('external_readings', 0);
});

it('rolls back the entire update when award evaluation fails', function () {
    $user = User::factory()->create();
    $data = externalForm($user);
    $data['entries']['1:1']['total'] = 1;
    $this->mock(AchievementService::class)->shouldReceive('evaluateAndAward')->once()->andThrow(new RuntimeException('unavailable'));
    $this->putJson(route('external-reading.update'), $data)->assertServerError();
    $this->assertDatabaseCount('external_readings', 0);
});

it('keeps welcome and the first dated reading available after saving past reading', function () {
    $user = User::factory()->create(['reading_timezone' => 'UTC']);
    $this->actingAs($user)->get(route('external-reading.edit'))
        ->assertInertia(fn ($page) => $page->where('returnToWelcome', false));
    $this->get(route('external-reading.edit', ['from' => 'welcome']))
        ->assertInertia(fn ($page) => $page->where('returnToWelcome', true));

    $data = externalForm($user);
    $data['entries']['1:1']['total'] = 2;
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();

    $this->getJson(route('dashboard'))
        ->assertJsonPath('onboarding.show', true)
        ->assertJsonPath('onboarding.canRemind', true)
        ->assertJsonPath('onboarding.plansUrl', route('plans.index'))
        ->assertJsonPath('hasReadToday', false)
        ->assertJsonPath('streak.currentStreak', 0);
    expect($user->fresh()->onboarding_dismissed_at)->toBeNull()
        ->and($user->fresh()->celebrated_first_reading_at)->toBeNull()
        ->and($user->readingLogs()->count())->toBe(0);

    $response = $this->postJson(route('logs.store'), [
        'book_id' => 1, 'start_chapter' => 1, 'date_read' => now('UTC')->toDateString(),
    ])->assertOk();
    expect(collect($response->json('celebration.earned'))->pluck('display_name'))->toContain('First reading');

    $this->getJson(route('dashboard'))
        ->assertJsonPath('onboarding.show', false)
        ->assertJsonPath('summary.totalChapters', 1)
        ->assertJsonPath('streak.currentStreak', 1)
        ->assertJsonPath('bookProgress.old_testament.processed_books.0.completed_count', 2)
        ->assertJsonPath('bookProgress.old_testament.processed_books.0.next_completion_chapters', 1);
    $this->get(route('external-reading.edit', ['from' => 'welcome']))
        ->assertInertia(fn ($page) => $page->where('returnToWelcome', false));
});

it('dates later logged book, testament and Bible passes without redating past reading', function () {
    $user = User::factory()->create();
    $data = externalForm($user);
    foreach (array_keys($data['entries']) as $key) {
        $data['entries'][$key]['total'] = 1;
    }
    $data['entries']['8:1']['chapters'] = [1];
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();

    $logs = [];
    foreach (app(BibleReferenceService::class)->listBibleBooks(includeDeuterocanonical: false) as $book) {
        foreach (range(1, $book['chapters']) as $chapter) {
            $logs[] = [
                'user_id' => $user->id, 'book_id' => $book['id'], 'chapter' => $chapter,
                'passage_text' => $book['name'].' '.$chapter,
                'date_read' => $book['id'] === 8 && $chapter === 4 ? '2026-02-02' : '2026-02-01',
            ];
        }
    }
    foreach (array_chunk($logs, 100) as $chunk) {
        ReadingLog::insert($chunk);
    }
    $service = app(AchievementService::class);
    $service->evaluateAndAward($user);
    $service->evaluateAndAward($user, reconcileExistingCompletionDates: true);

    foreach (['book:8', 'testament:old', 'bible:canonical'] as $prefix) {
        $awards = $user->achievements()->where('context_key', 'like', $prefix.'%')->orderBy('id')->get();
        expect($awards)->toHaveCount(2)
            ->and($awards->first()->completed_on)->toBeNull()
            ->and($awards->last()->completed_on?->toDateString())->toBe('2026-02-02');
    }
});

function logDatedRuthPass(User $user): void
{
    foreach (range(1, 4) as $chapter) {
        ReadingLog::factory()->for($user)->create([
            'book_id' => 8, 'chapter' => $chapter, 'date_read' => "2026-02-0{$chapter}",
        ]);
    }
}

it('preserves an unrelated logged Ruth date when importing Genesis before backfill', function () {
    $user = User::factory()->create();
    logDatedRuthPass($user);
    $data = externalForm($user);
    $data['entries']['1:1']['chapters'] = [1];
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();

    $ruth = $user->achievements()->where('context_key', 'book:8')->sole();
    expect($ruth->completed_on?->toDateString())->toBe('2026-02-04')
        ->and($ruth->metadata)->not->toHaveKey('undated')
        ->and($user->achievements()->where('achievement_key', 'first_reading')->exists())->toBeFalse();

    app(AchievementService::class)->evaluateAndAward($user, reconcileExistingCompletionDates: true);
    expect($ruth->refresh()->completed_on?->toDateString())->toBe('2026-02-04');
});

it('uses one external snapshot when backfilling a later dated Ruth pass', function () {
    $user = User::factory()->create();
    $data = externalForm($user);
    $data['entries']['8:1']['total'] = 1;
    $this->putJson(route('external-reading.update'), $data)->assertNoContent();
    logDatedRuthPass($user);

    // Simulate a correction committing just after the first coverage read.
    $reads = 0;
    DB::listen(function ($query) use ($user, &$reads) {
        if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'external_readings') && ++$reads === 1) {
            DB::table('external_readings')->where('user_id', $user->id)->update(['coverage' => '{}']);
        }
    });
    app(AchievementService::class)->evaluateAndAward($user, reconcileExistingCompletionDates: true);
    expect($user->achievements()->where('context_key', 'book:8:completion:2')->sole()->completed_on?->toDateString())->toBe('2026-02-04')
        ->and($user->achievements()->where('context_key', 'book:8')->sole()->completed_on)->toBeNull()
        ->and($reads)->toBe(1);
});

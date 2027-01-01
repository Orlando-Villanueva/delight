<?php

use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\BibleReferenceService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-14 02:00:00', 'UTC'));
});

it('requires authentication for a JSON web submission', function () {
    $this->postJson(route('logs.store'), [])->assertUnauthorized();
    $this->assertDatabaseCount('reading_logs', 0);
});

it('returns fresh form defaults and server celebrations after saving a chapter range', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);
    $otherUser = User::factory()->create();
    $otherUser->readingLogs()->create([
        'book_id' => 1,
        'chapter' => 1,
        'passage_text' => 'Genesis 1',
        'date_read' => '2026-10-13',
    ]);

    $response = $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 43,
        'start_chapter' => '1',
        'end_chapter' => '3',
        'date_read' => '2026-10-12',
        'notes_text' => 'Keep this reflection with the reading.',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'John 1-3 recorded for Oct 12, 2026')
        ->assertJsonPath('reading', ['passage_text' => 'John 1-3', 'date_read' => '2026-10-12'])
        ->assertJsonPath('form.dates', ['today' => '2026-10-13', 'yesterday' => '2026-10-12'])
        ->assertJsonPath('form.values', [
            'book_id' => '', 'start_chapter' => '', 'end_chapter' => '',
            'date_read' => '2026-10-13', 'notes_text' => '',
        ])
        ->assertJsonCount(1, 'form.recent_books')
        ->assertJsonPath('form.recent_books.0.id', 43)
        ->assertJsonPath('celebration.reading.passage', 'John 1-3')
        ->assertJsonStructure(['celebration' => ['earned', 'progress', 'record', 'reading']])
        ->assertJsonMissingPath('celebration_html');

    expect(collect($response->json('form.books'))->pluck('id'))->toContain(43)->not->toContain(67);
    expect(collect($response->json('celebration.earned'))->pluck('display_name'))->toContain('First reading');
    expect($user->fresh()->celebrated_first_reading_at)->not->toBeNull();
    expect($user->readingLogs()->orderBy('chapter')->pluck('chapter')->all())->toBe([1, 2, 3]);
    $this->assertDatabaseHas('reading_logs', [
        'user_id' => $user->id, 'book_id' => 43, 'chapter' => 1,
        'date_read' => '2026-10-12 00:00:00', 'notes_text' => 'Keep this reflection with the reading.',
    ]);
});

it('returns an empty celebration for an ordinary subsequent reading', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);
    $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 1, 'date_read' => '2026-10-13',
    ])->assertOk();

    $this->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 2, 'date_read' => '2026-10-13',
    ])->assertOk()
        ->assertJsonPath('celebration.earned', [])
        ->assertJsonPath('celebration.record', null)
        ->assertJsonMissingPath('celebration_html');
    $this->assertDatabaseCount('reading_logs', 2);
});

it('saves an opted-in addition as a single chapter and returns the available canon', function () {
    $user = User::factory()->create([
        'reading_timezone' => 'America/Toronto',
        'deuterocanonical_books_enabled_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 27, 'start_chapter' => 13, 'date_read' => '2026-10-13',
    ]);

    $response->assertOk()->assertJsonPath('reading.passage_text', 'Daniel 13');
    expect(collect($response->json('form.books'))->pluck('id'))->toContain(67);
    $this->assertDatabaseCount('reading_logs', 1);
    $this->assertDatabaseHas('reading_logs', ['user_id' => $user->id, 'book_id' => 27, 'chapter' => 13]);
});

it('returns 422 field errors without writing invalid JSON submissions', function (array $values, array $fields) {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $response = $this->actingAs($user)->postJson(route('logs.store'), array_replace([
        'book_id' => 43, 'start_chapter' => 1, 'date_read' => '2026-10-13',
    ], $values));

    $response->assertUnprocessable()->assertJsonValidationErrors($fields);
    $this->assertDatabaseCount('reading_logs', 0);
})->with([
    'required fields' => [['book_id' => null, 'start_chapter' => null, 'date_read' => null], ['book_id', 'start_chapter', 'date_read']],
    'malformed arrays' => [['book_id' => [43], 'start_chapter' => [1], 'notes_text' => ['reflection']], ['book_id', 'start_chapter', 'notes_text']],
    'reversed range' => [['start_chapter' => 3, 'end_chapter' => 1], ['start_chapter']],
    'out-of-book range' => [['start_chapter' => 22], ['start_chapter']],
    'excluded canon' => [['book_id' => 67], ['book_id']],
    'unavailable date' => [['date_read' => '2026-10-14'], ['date_read']],
    'overlong note' => [['notes_text' => str_repeat('a', 1001)], ['notes_text']],
]);

it('returns the existing range message as a JSON field error', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 3, 'end_chapter' => 1, 'date_read' => '2026-10-13',
    ])->assertUnprocessable()->assertJsonPath('errors.start_chapter.0', 'Invalid chapter range for the selected book.')
        ->assertJsonPath('error_scopes.start_chapter', 'chapter_range');
    $this->assertDatabaseCount('reading_logs', 0);
});

it('defaults and saves a fresh reading at account midnight despite a different browser timezone', function () {
    $user = User::factory()->create(['reading_timezone' => 'Asia/Tokyo']);
    $this->actingAs($user)->withUnencryptedCookie('reading_timezone_report', 'America/Los_Angeles');
    $this->travelTo(CarbonImmutable::parse('2026-10-14 14:59:59', 'UTC'));
    $before = readingLogPageProps($this->get(route('logs.create'))->assertOk());
    expect($before['values']['date_read'])->toBe('2026-10-14');

    $this->travelTo(CarbonImmutable::parse('2026-10-14 15:00:00', 'UTC'));
    $tokyoToday = '2026-10-15';
    $after = readingLogPageProps($this->get(route('logs.create'))->assertOk());
    expect($after['dates'])->toBe(['today' => $tokyoToday, 'yesterday' => '2026-10-14']);
    expect($after['values']['date_read'])->toBe($tokyoToday);

    $this->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 1, 'date_read' => $after['values']['date_read'],
    ])->assertOk()->assertJsonPath('reading.date_read', $tokyoToday);
    $this->assertDatabaseHas('reading_logs', ['user_id' => $user->id, 'date_read' => $tokyoToday.' 00:00:00']);
});

it('refreshes the JSON date choices after account-local midnight and keeps yesterday selected', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-14 03:59:59', 'UTC'));
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $initialForm = $this->actingAs($user)->get(route('logs.create'));
    expect(readingLogPageProps($initialForm)['dates'])->toBe(['today' => '2026-10-13', 'yesterday' => '2026-10-12']);

    $this->travelTo(CarbonImmutable::parse('2026-10-14 04:00:00', 'UTC'));
    $response = $this->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 1000, 'date_read' => '2026-10-13',
        'notes_text' => 'Keep this draft.',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('start_chapter')
        ->assertJsonPath('form.dates', ['today' => '2026-10-14', 'yesterday' => '2026-10-13'])
        ->assertJsonPath('form.values.date_read', '2026-10-13');
    $this->assertDatabaseCount('reading_logs', 0);
});

it('returns 422 for a repeated save without adding chapters or repeating celebrations', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);
    $values = ['book_id' => 43, 'start_chapter' => 1, 'date_read' => '2026-10-12'];

    $this->actingAs($user)->postJson(route('logs.store'), $values)->assertOk();
    $achievementCount = $user->achievements()->count();

    $this->postJson(route('logs.store'), $values)->assertUnprocessable()
        ->assertJsonPath('errors.start_chapter.0', 'You have already logged one or more of these chapters for yesterday.')
        ->assertJsonPath('error_scopes.start_chapter', 'chapter_range')
        ->assertJsonMissingPath('celebration');

    $this->assertDatabaseCount('reading_logs', 1);
    expect($user->achievements()->count())->toBe($achievementCount);
});

it('keeps AJAX HTMX submissions on the HTML response contract', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $this->actingAs($user)->post(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 1, 'date_read' => '2026-10-13',
    ], ['HX-Request' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->assertOk()->assertHeader('HX-Trigger', 'readingLogAdded')
        ->assertSee('John 1 recorded');
    $this->assertDatabaseCount('reading_logs', 1);
});

it('returns only base field errors before evaluating chapter ranges', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 3, 'end_chapter' => 1, 'date_read' => '2026-10-14',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('date_read')
        ->assertJsonMissingValidationErrors(['start_chapter', 'end_chapter']);
    $this->assertDatabaseCount('reading_logs', 0);
});

it('redirects non-JSON validation to the reader without flashing a private draft', function (array $headers, bool $fragment) {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $this->actingAs($user)->post(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 3, 'end_chapter' => 1,
        'date_read' => '2026-10-12', 'notes_text' => 'Keep this draft private.',
    ], $headers)->assertRedirect(route('logs.create'))
        ->assertSessionHasErrors('start_chapter')->assertSessionMissing('_old_input');
    $this->assertDatabaseCount('reading_logs', 0);
})->with([
    'direct web submission' => [[], false],
    'legacy htmx submission' => [['HX-Request' => 'true'], true],
]);

it('keeps individual chapter rule failures scoped to their own fields', function (array $values, string $field) {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $this->actingAs($user)->postJson(route('logs.store'), array_replace([
        'book_id' => 43, 'start_chapter' => 1, 'date_read' => '2026-10-13',
    ], $values))->assertUnprocessable()
        ->assertJsonValidationErrors($field)
        ->assertJsonPath('error_scopes', []);
    $this->assertDatabaseCount('reading_logs', 0);
})->with([
    'missing start' => [['start_chapter' => null], 'start_chapter'],
    'nonnumeric end' => [['end_chapter' => 'abc'], 'end_chapter'],
    'end below one' => [['end_chapter' => 0], 'end_chapter'],
]);

it('returns range errors once with a shared field scope for the Vue form', function () {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto']);

    $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 43, 'start_chapter' => 3, 'end_chapter' => 1, 'date_read' => '2026-10-13',
    ])->assertUnprocessable()->assertJsonPath('error_scopes', ['start_chapter' => 'chapter_range'])
        ->assertJsonCount(1, 'errors.start_chapter')->assertJsonMissingPath('errors.end_chapter');
    $this->assertDatabaseCount('reading_logs', 0);
});

it('redirects legacy navigation into the Inertia reading page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('logs.create'))->assertOk()->assertSee('<!DOCTYPE html>', false)
        ->assertDontSee('data-reading-log-island', false)->assertDontSee('htmx.min.js', false)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('logs.create'), ['HX-Request' => 'true'])
        ->assertOk()->assertHeader('HX-Redirect', route('logs.create'))->assertContent('');
});

it('recommends the closest repeat book completion after a veteran reader restarts their streak', function (string $locale, string $earned, string $nextBook, string $nextBible, string $yearStreak) {
    $user = User::factory()->create(['reading_timezone' => 'America/Toronto', 'preferred_locale' => $locale]);
    $rows = [];
    foreach (range(0, 127) as $offset) {
        $rows[] = [
            'book_id' => 1, 'chapter' => 1, 'passage_text' => 'Genesis 1',
            'date_read' => CarbonImmutable::parse('2026-04-01')->addDays($offset)->toDateString(),
        ];
    }

    // One whole Bible pass, plus two passes of Joel and Titus with the third nearly done.
    foreach (app(BibleReferenceService::class)->listBibleBooks() as $book) {
        foreach (range(1, $book['chapters']) as $chapter) {
            if ($book['id'] === 1 && $chapter === 1) {
                continue;
            }
            $rows[] = [
                'book_id' => $book['id'], 'chapter' => $chapter,
                'passage_text' => $book['name'].' '.$chapter, 'date_read' => '2026-04-01',
            ];
        }
    }

    foreach ([29 => 'Joel', 56 => 'Titus'] as $bookId => $bookName) {
        foreach (range(1, 3) as $chapter) {
            $rows[] = [
                'book_id' => $bookId, 'chapter' => $chapter,
                'passage_text' => $bookName.' '.$chapter, 'date_read' => '2026-04-02',
            ];
            if ($chapter < 3) {
                $rows[] = [
                    'book_id' => $bookId, 'chapter' => $chapter,
                    'passage_text' => $bookName.' '.$chapter, 'date_read' => '2026-04-03',
                ];
            }
        }
    }
    foreach (array_chunk($rows, 100) as $chunk) {
        ReadingLog::query()->insert(array_map(fn (array $row) => ['user_id' => $user->id, ...$row], $chunk));
    }
    $service = app(AchievementService::class);
    $service->evaluateAndAward($user);

    $response = $this->actingAs($user)->postJson(route('logs.store'), [
        'book_id' => 56, 'start_chapter' => 3, 'date_read' => '2026-10-13',
    ])->assertOk()
        ->assertJsonPath('celebration.earned.0.display_name', $earned)
        ->assertJsonPath('celebration.progress.0.display_name', $nextBook)
        ->assertJsonPath('celebration.progress.0.current', 2)
        ->assertJsonPath('celebration.progress.0.target', 3)
        ->assertJsonPath('celebration.progress.0.unit', 'chapters');

    $progress = collect($response->json('celebration.progress'));
    expect($progress->pluck('display_name')->all())
        ->toContain($nextBible)
        ->not->toContain($yearStreak);

    expect($service->getShelfData($user)['locked']->firstWhere('achievement_key', 'reading_streak_365'))
        ->toMatchArray(['current' => 128, 'target' => 365]);
})->with([
    'English' => ['en', 'Completed Titus for the 3rd time', 'Complete Joel again', 'Complete the Bible again', '365-day reading streak'],
    'French' => ['fr', 'Livre terminé pour la 3e fois : Tite', 'Terminer Joël à nouveau', 'Terminer la Bible à nouveau', '365 jours de lecture consécutifs'],
]);

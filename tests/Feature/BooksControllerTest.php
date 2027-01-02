<?php

use App\Models\ReadingLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects guests to sign in', function () {
    $this->get(route('books.index'))->assertRedirect(route('login'));
});

it('shows the reader their localized book progress and chosen canon', function () {
    $user = User::factory()->create([
        'preferred_locale' => 'fr',
        'deuterocanonical_books_enabled_at' => now(),
    ]);
    ReadingLog::factory()->for($user)->create([
        'book_id' => 43,
        'chapter' => 1,
        'passage_text' => 'John 1',
        'date_read' => today()->toDateString(),
    ]);
    ReadingLog::factory()->for(User::factory()->create())->create([
        'book_id' => 43,
        'chapter' => 2,
        'passage_text' => 'John 2',
        'date_read' => today()->toDateString(),
    ]);

    $this->actingAs($user)->get(route('books.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Books')
        ->where('reader.urls.books', route('books.index'))
        ->where('bookProgress.new_testament.processed_books.0.name', 'Matthieu')
        ->where('bookProgress.new_testament.processed_books.3.name', 'Jean')
        ->where('bookProgress.new_testament.processed_books.3.chapters_read', 1)
        ->where('bookProgress.deuterocanonical.processed_books.0.name', 'Tobie')
    );
});

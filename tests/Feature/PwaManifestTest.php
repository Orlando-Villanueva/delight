<?php

use App\Models\ReadingPlan;
use App\Models\User;

const TODAY_PLAN_SHORTCUT_URL = '/plans/today';

beforeEach(function () {
    $response = $this->get('/pwa.webmanifest');

    $response->assertSuccessful();

    $this->manifest = json_decode($response->content(), true, flags: JSON_THROW_ON_ERROR);
});

test('pwa manifest route mirrors the canonical site manifest', function () {
    $response = $this->get('/pwa.webmanifest');

    expect(public_path('pwa.webmanifest'))->not->toBeFile();
    expect($response->headers->get('content-type'))->toContain('application/manifest+json');
    expect($response->content())->toBe(file_get_contents(public_path('site.webmanifest')));
    expect($this->manifest['description'])->toBe('A free Bible reading tracker to pick up where you left off, follow optional plans, and log chapters from your own Bible or favorite app.');
});

test('pwa manifest route returns not found when canonical manifest is unavailable', function () {
    $manifestPath = public_path('missing-site.webmanifest');

    expect($manifestPath)->not->toBeFile();

    config(['app.pwa_manifest_path' => $manifestPath]);

    $this->get('/pwa.webmanifest')->assertNotFound();
});

test('manifest screenshots reference existing assets with accurate dimensions', function () {
    expect($this->manifest['screenshots'])->toHaveCount(2);
    expect(array_column($this->manifest['screenshots'], 'src'))->toBe([
        '/images/screenshots/dashboard-web-mobile-en.png',
        '/images/screenshots/dashboard-web-en.jpg',
    ]);

    foreach ($this->manifest['screenshots'] as $screenshot) {
        $path = public_path(ltrim($screenshot['src'], '/'));

        expect($path)->toBeFile();

        $image = getimagesize($path);

        expect($image)->not->toBeFalse()
            ->and($image['mime'])->toBe($screenshot['type'])
            ->and($screenshot['sizes'])->toBe($image[0].'x'.$image[1]);
    }
});

test('manifest defines installable app shortcuts for core actions', function () {
    expect($this->manifest['shortcuts'])->toHaveCount(3);

    $expectedShortcuts = [
        [
            'name' => 'Log Reading',
            'short_name' => 'Log',
            'url' => '/logs/create',
        ],
        [
            'name' => 'Today\'s Plan',
            'short_name' => 'Today',
            'url' => TODAY_PLAN_SHORTCUT_URL,
        ],
        [
            'name' => 'Reading History',
            'short_name' => 'History',
            'url' => '/logs',
        ],
    ];

    foreach ($expectedShortcuts as $index => $expectedShortcut) {
        $shortcut = $this->manifest['shortcuts'][$index];

        expect($shortcut)
            ->toMatchArray($expectedShortcut)
            ->and($shortcut['icons'])->toHaveCount(1);

        $icon = $shortcut['icons'][0];
        $path = public_path(ltrim($icon['src'], '/'));

        expect($path)->toBeFile();

        $image = getimagesize($path);

        expect($image)->not->toBeFalse()
            ->and($image['mime'])->toBe($icon['type'])
            ->and($icon['sizes'])->toBe($image[0].'x'.$image[1]);
    }
});

test('manifest shortcut urls resolve for authenticated users', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    foreach ($this->manifest['shortcuts'] as $shortcut) {
        $response = $this->get($shortcut['url']);

        if ($shortcut['url'] === TODAY_PLAN_SHORTCUT_URL) {
            $response->assertRedirect(route('plans.index'));

            continue;
        }

        $response->assertSuccessful();
    }

    $plan = ReadingPlan::factory()->create();

    $user->readingPlanSubscriptions()->create([
        'reading_plan_id' => $plan->id,
        'started_at' => today(),
        'is_active' => true,
    ]);

    $this->get(TODAY_PLAN_SHORTCUT_URL)
        ->assertRedirect(route('plans.today', $plan));
});

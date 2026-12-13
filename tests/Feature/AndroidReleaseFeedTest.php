<?php

use Illuminate\Support\Facades\Http;

const ANDROID_GITHUB_FEED_URL = 'https://api.github.com/repos/Orlando-Villanueva/delight/releases?per_page=30';
const ANDROID_GITHUB_RELEASE_URL = 'https://github.com/Orlando-Villanueva/delight/releases';
const ANDROID_RELEASE_API_URL = '/api/v1/android/release';

function githubAndroidRelease(int $build): array
{
    $tag = "android-v0.1.3-{$build}";

    return [
        'tag_name' => $tag,
        'draft' => false,
        'prerelease' => false,
        'published_at' => '2026-12-13T22:27:34Z',
        'assets' => [[
            'name' => 'delight-android.apk',
            'state' => 'uploaded',
            'size' => 109_024_423,
            'digest' => 'sha256:'.str_repeat('a', 64),
            'browser_download_url' => ANDROID_GITHUB_RELEASE_URL."/download/{$tag}/delight-android.apk",
        ]],
    ];
}

it('serves the newest published Android APK on both the updater and the download page', function () {
    config(['android_release.github_feed_enabled' => true]);
    Http::preventStrayRequests();
    Http::fake([ANDROID_GITHUB_FEED_URL => Http::response([
        githubAndroidRelease(16),
        githubAndroidRelease(18),
        githubAndroidRelease(17),
    ])]);

    $this->getJson(ANDROID_RELEASE_API_URL)
        ->assertSuccessful()
        ->assertExactJson(['data' => [
            'version' => '0.1.3',
            'version_code' => 18,
            'update_url' => config('android_release.update_url'),
        ]]);

    $this->get(route('android.download'))
        ->assertOk()
        ->assertSeeText('Version 0.1.3 (18)')
        ->assertSee(githubAndroidRelease(18)['assets'][0]['browser_download_url'])
        ->assertSeeText(str_repeat('a', 64));

    Http::assertSentCount(1);
});

it('ignores releases that are unapproved for the stable Android feed or lack a complete asset', function () {
    $invalid = [
        array_replace(githubAndroidRelease(90), ['draft' => true]),
        array_replace(githubAndroidRelease(91), ['prerelease' => true]),
        array_replace(githubAndroidRelease(92), ['tag_name' => 'v0.1.3']),
        array_replace(githubAndroidRelease(93), ['assets' => []]),
        array_replace(githubAndroidRelease(94), ['published_at' => '2026-02-31T22:27:34Z']),
    ];

    foreach ([
        ['digest' => null],
        ['browser_download_url' => 'https://example.com/delight-android.apk'],
        ['state' => 'starter'],
        ['size' => 0],
    ] as $index => $patch) {
        $release = githubAndroidRelease(100 + $index);
        $release['assets'][0] = array_replace($release['assets'][0], $patch);
        $invalid[] = $release;
    }

    config(['android_release.github_feed_enabled' => true]);
    Http::preventStrayRequests();
    Http::fake([ANDROID_GITHUB_FEED_URL => Http::response([...$invalid, githubAndroidRelease(16)])]);

    $this->getJson(ANDROID_RELEASE_API_URL)->assertOk()->assertJsonPath('data.version_code', 16);
});

it('keeps the last discovered release through rate limits and never moves the updater backwards', function () {
    $this->freezeTime();
    config(['android_release.github_feed_enabled' => true]);
    Http::preventStrayRequests();
    Http::fake([
        ANDROID_GITHUB_FEED_URL => Http::sequence()
            ->push([githubAndroidRelease(18)])
            ->push([], 429)
            ->push([githubAndroidRelease(17)]),
    ]);

    $this->getJson(ANDROID_RELEASE_API_URL)->assertOk()->assertJsonPath('data.version_code', 18);
    $this->travel(11)->minutes();
    $this->getJson(ANDROID_RELEASE_API_URL)->assertOk()->assertJsonPath('data.version_code', 18);
    $this->travel(11)->minutes();
    $this->getJson(ANDROID_RELEASE_API_URL)->assertOk()->assertJsonPath('data.version_code', 18);

    Http::assertSentCount(3);
});

it('uses the known signed fallback when the first GitHub connection fails', function () {
    config(['android_release.github_feed_enabled' => true]);
    Http::preventStrayRequests();
    Http::fake([ANDROID_GITHUB_FEED_URL => Http::failedConnection()]);

    $this->getJson(ANDROID_RELEASE_API_URL)->assertOk()->assertJsonPath('data.version_code', config('android_release.version_code'));
    $this->get(route('android.download'))->assertOk()->assertSee(config('android_release.download_url'));
});

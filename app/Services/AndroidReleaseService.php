<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class AndroidReleaseService
{
    private const REPOSITORY = 'Orlando-Villanueva/delight';

    private const API_URL = 'https://api.github.com/repos/'.self::REPOSITORY.'/releases';

    private const RELEASE_URL = 'https://github.com/'.self::REPOSITORY.'/releases';

    private const APK_NAME = 'delight-android.apk';

    private const LAST_GOOD_KEY = 'android-release:last-good-v1';

    private const REFRESH_KEY = 'android-release:github-refresh-v1';

    public function current(): array
    {
        $fallback = config('android_release');

        if (! $fallback['github_feed_enabled']) {
            return $fallback;
        }

        $cached = Cache::get(self::LAST_GOOD_KEY);
        $current = is_array($cached) && $cached['version_code'] > $fallback['version_code']
            ? array_replace($fallback, $cached)
            : $fallback;

        // One public GitHub request per refresh window, even on an outage.
        if (! Cache::add(self::REFRESH_KEY, true, now()->addMinutes(10))) {
            return $current;
        }

        $next = $this->publishedReleaseAfter($current['version_code']);

        if ($next === null) {
            return $current;
        }

        Cache::forever(self::LAST_GOOD_KEY, $next);

        return array_replace($fallback, $next);
    }

    private function publishedReleaseAfter(int $versionCode): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'Delight Android release feed'])
                ->withoutRedirecting()
                ->connectTimeout(1)
                ->timeout(2)
                ->get(self::API_URL, ['per_page' => 30]);
        } catch (ConnectionException) {
            return null;
        }

        $releases = $response->ok() ? $response->json() : null;

        if (! is_array($releases) || ! array_is_list($releases)) {
            return null;
        }

        $latest = null;

        foreach ($releases as $release) {
            $candidate = is_array($release) ? $this->metadata($release) : null;

            if ($candidate !== null && $candidate['version_code'] > ($latest['version_code'] ?? $versionCode)) {
                $latest = $candidate;
            }
        }

        return $latest;
    }

    private function metadata(array $release): ?array
    {
        $tag = $release['tag_name'] ?? null;

        if (($release['draft'] ?? null) !== false || ($release['prerelease'] ?? null) !== false
            || ! is_string($tag) || ! preg_match('/\Aandroid-v(\d{1,5}\.\d{1,5}\.\d{1,5})-([1-9]\d{0,9})\z/', $tag, $match)
            || (int) $match[2] > 2_100_000_000) {
            return null;
        }

        $date = $this->publishedDate($release['published_at'] ?? null);
        $apk = $this->apkMetadata($tag, $release['assets'] ?? null);

        if ($date === null || $apk === null) {
            return null;
        }

        return array_replace($apk, [
            'version' => $match[1],
            'version_code' => (int) $match[2],
            'release_date' => $date,
            'release_url' => self::RELEASE_URL.'/tag/'.$tag,
        ]);
    }

    private function publishedDate(mixed $published): ?string
    {
        if (! is_string($published) || ! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $published)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $published, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d\TH:i:s\Z') === $published ? $date->format('F j, Y') : null;
    }

    private function apkMetadata(string $tag, mixed $assets): ?array
    {
        if (! is_array($assets)) {
            return null;
        }

        $files = array_values(array_filter($assets, fn ($asset) => is_array($asset)
            && ($asset['name'] ?? null) === self::APK_NAME));

        if (count($files) !== 1) {
            return null;
        }

        $apk = $files[0];
        $download = self::RELEASE_URL.'/download/'.$tag.'/'.self::APK_NAME;
        $bytes = $apk['size'] ?? null;
        $digest = $apk['digest'] ?? null;

        if (($apk['state'] ?? null) !== 'uploaded' || ($apk['browser_download_url'] ?? null) !== $download
            || ! is_int($bytes) || $bytes < 1
            || ! is_string($digest) || ! preg_match('/\Asha256:([a-f0-9]{64})\z/', $digest, $hash)) {
            return null;
        }

        return [
            'file_size' => round($bytes / 1_048_576).' MB',
            'file_size_bytes' => $bytes,
            'file_name' => self::APK_NAME,
            'download_url' => $download,
            'sha256' => $hash[1],
        ];
    }
}

<?php

return [
    'github_feed_enabled' => env('ANDROID_RELEASE_FEED_ENABLED', true),

    // Baseline used until a newer stable, valid GitHub APK has been found.
    'update_url' => 'https://mydelight.app/android',
    'download_url' => 'https://github.com/Orlando-Villanueva/delight/releases/download/android-v0.1.3-15/delight-android.apk',
    'release_url' => 'https://github.com/Orlando-Villanueva/delight/releases/tag/android-v0.1.3-15',

    'version' => '0.1.3',
    'version_code' => 15,
    'release_date' => 'December 13, 2026',
    'package' => 'com.orlandovillanueva.delight',
    'file_name' => 'delight-android.apk',
    'file_size' => '104 MB',
    'file_size_bytes' => 109_024_423,
    'sha256' => '895211695706e28702d8efa4a9774648c155128bdd210edabd7cc8b0ee0fdfc9',
    'signing_certificate_sha256' => 'C7:81:2F:79:EA:4E:28:05:11:89:2B:E0:AF:AB:CF:33:70:F6:C4:C7:0B:C0:C3:B2:A5:3A:14:4E:23:F4:B7:7D',
];

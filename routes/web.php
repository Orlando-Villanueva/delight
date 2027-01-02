<?php

use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\AchievementsController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\AndroidDownloadController;
use App\Http\Controllers\AnnualRecapController;
use App\Http\Controllers\Auth\GoogleOAuthController;
use App\Http\Controllers\BooksController;
use App\Http\Controllers\Dashboard\NotificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExternalReadingController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\HomeReadingController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\MarketingPreferencesController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PublicAnnouncementController;
use App\Http\Controllers\PushPreferenceController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaManifestController;
use App\Http\Controllers\ReadingLogController;
use App\Http\Controllers\ReadingPlanController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\EnsureAdminOrAnalyticsToken;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EstablishReadingTimezone;
use App\Http\Middleware\SerializePlanWrites;
use App\Models\AnnualRecapMetric;
use App\Services\AnnualRecapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/language', LanguageController::class)->middleware('guest')->name('language.update');

// Development Routes (Local Development Only)
if (app()->environment('local') || app()->environment('staging')) {
    Route::get('/telescope', function () {
        return redirect('/telescope/requests');
    });

    Route::get('/dev/social-previews', function () {
        return view('dev.social-previews');
    });
}

Route::get('/', function (Request $request) {
    if ($request->query('utm_source') === 'delight'
        && $request->query('utm_medium') === 'share'
        && $request->query('utm_campaign') === 'annual_recap_'.AnnualRecapService::VUE_RECAP_YEAR) {
        rescue(fn () => AnnualRecapMetric::record(AnnualRecapService::VUE_RECAP_YEAR, 'landing_visit'));
    }

    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return view('landing');
})->name('landing');

Route::view('/guides/track-bible-reading-with-a-paper-bible', 'guides.paper-bible')->name('guides.paper-bible');

Route::get('/android', AndroidDownloadController::class)->name('android.download');

// XML Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

Route::get('/pwa.webmanifest', PwaManifestController::class)->name('pwa.manifest');

// Legal Pages
Route::get('/privacy-policy', function () {
    return view('legal.privacy-policy');
})->name('privacy-policy');

Route::get('/terms-of-service', function () {
    return view('legal.terms-of-service');
})->name('terms-of-service');

Route::controller(AccountDeletionController::class)
    ->prefix('account-deletion')
    ->name('account-deletion.')
    ->group(function () {
        Route::get('/', 'create')->name('create');
        Route::post('/', 'store')
            ->middleware('throttle:account-deletion-request')
            ->name('store');
        Route::get('/confirm/{user}', 'confirm')
            ->middleware('signed')
            ->name('confirm');
        Route::post('/confirm/{user}', 'submitConfirmation')
            ->middleware(['signed', 'throttle:5,1'])
            ->name('confirm.store');
        Route::get('/received', 'received')->name('received');
    });

// Marketing Email Preferences (Signed URLs - no auth required)
Route::get('/marketing/unsubscribe/{user}', [MarketingPreferencesController::class, 'show'])
    ->middleware('signed')
    ->name('marketing.unsubscribe');

Route::post('/marketing/unsubscribe/{user}', [MarketingPreferencesController::class, 'store'])
    ->middleware('signed')
    ->name('marketing.unsubscribe.store');

Route::post('/marketing/unsubscribe/{user}/one-click', [MarketingPreferencesController::class, 'oneClick'])
    ->middleware('signed')
    ->name('marketing.unsubscribe.one-click');

// Authentication Routes (GET routes for views - POST routes handled by Fortify)
Route::middleware('guest')->group(function () {
    Route::get('/login', function () {
        return view('auth.login');
    })->name('login');

    Route::get('/register', function () {
        return view('auth.register');
    })->name('register');

    Route::get('/forgot-password', function () {
        return view('auth.forgot-password');
    })->name('password.request');

    Route::get('/reset-password/{token}', function ($token) {
        return view('auth.reset-password', ['request' => request()->merge(['token' => $token])]);
    })->name('password.reset');

    Route::get('/auth/google/redirect', [GoogleOAuthController::class, 'redirect'])
        ->name('oauth.google.redirect');

    Route::get('/auth/google/callback', [GoogleOAuthController::class, 'callback'])
        ->name('oauth.google.callback');
});

// Authenticated Routes
Route::middleware(['auth', EstablishReadingTimezone::class])->group(function () {
    // Main Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/books', BooksController::class)->name('books.index');
    Route::post('/dashboard/reading', HomeReadingController::class)->middleware(SerializePlanWrites::class)->name('dashboard.reading');
    Route::get('/external-reading', [ExternalReadingController::class, 'edit'])->name('external-reading.edit');
    Route::put('/external-reading', [ExternalReadingController::class, 'update'])->name('external-reading.update');

    // Reading Log Routes
    Route::get('/logs', [ReadingLogController::class, 'index'])->name('logs.index');
    Route::get('/logs/older', [ReadingLogController::class, 'older'])->name('logs.older');
    Route::get('/logs/create', [ReadingLogController::class, 'create'])->name('logs.create');
    Route::post('/logs', [ReadingLogController::class, 'store'])->name('logs.store');
    Route::patch('/logs/{readingLog}/notes', [ReadingLogController::class, 'updateNotes'])->name('logs.notes.update');
    Route::delete('/logs/{readingLog}/chapters', [ReadingLogController::class, 'destroyChapters'])->name('logs.chapters.destroy');
    Route::delete('/logs/{readingLog}', [ReadingLogController::class, 'destroy'])->name('logs.destroy');

    // Feedback Routes
    Route::get('/feedback', [FeedbackController::class, 'create'])->name('feedback.create');
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');

    // Notifications (HTMX)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{announcement}/read', [NotificationController::class, 'markAsRead'])->name('notifications.markAsRead');

    // Annual Recap
    Route::post('/recap/dismiss', [AnnualRecapController::class, 'dismiss'])->name('recap.dismiss');
    Route::post('/recap/events', [AnnualRecapController::class, 'track'])->middleware('throttle:60,1')->name('recap.track');
    Route::get('/recap/{year?}', [AnnualRecapController::class, 'show'])->where('year', '[1-9][0-9]{3}')->name('recap.show');

    // Achievements
    Route::get('/achievements', [AchievementsController::class, 'index'])->name('achievements.index');

    // Settings
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('push.subscriptions.store');
    Route::post('/push/subscriptions/status', [PushSubscriptionController::class, 'status'])
        ->middleware('throttle:10,1')
        ->name('push.subscriptions.status');
    Route::delete('/push/subscriptions/all', [PushSubscriptionController::class, 'destroyAll'])
        ->middleware('throttle:10,1')
        ->name('push.subscriptions.destroy-all');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('push.subscriptions.destroy');
    Route::patch('/push/preferences', [PushPreferenceController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('push.preferences.update');
    // Reading Plans
    Route::get('/plans', [ReadingPlanController::class, 'index'])->name('plans.index');
    // Legacy redirect for bookmarks
    Route::get('/plans/today', function () {
        $user = auth()->user();
        $activePlan = $user->activeReadingPlan();

        if ($activePlan && $activePlan->plan) {
            return redirect()->route('plans.today', $activePlan->plan);
        }

        return redirect()->route('plans.index');
    });

    Route::get('/plans/{plan:slug}/today', [ReadingPlanController::class, 'today'])->name('plans.today');
    Route::middleware(SerializePlanWrites::class)->group(function (): void {
        Route::post('/plans/{plan:slug}/subscribe', [ReadingPlanController::class, 'subscribe'])->name('plans.subscribe');
        Route::delete('/plans/{plan:slug}/unsubscribe', [ReadingPlanController::class, 'unsubscribe'])->name('plans.unsubscribe');
        Route::post('/plans/{plan:slug}/log-chapter', [ReadingPlanController::class, 'logChapter'])->name('plans.logChapter');
        Route::post('/plans/{plan:slug}/log-all', [ReadingPlanController::class, 'logAll'])->name('plans.logAll');
        Route::post('/plans/{plan:slug}/apply-readings', [ReadingPlanController::class, 'applyTodaysReadings'])
            ->name('plans.applyTodaysReadings');
        Route::post('/plans/{plan:slug}/activate', [ReadingPlanController::class, 'activate'])->name('plans.activate');
    });

    // Onboarding
    Route::post('/onboarding/dismiss', [OnboardingController::class, 'dismiss'])
        ->name('onboarding.dismiss');
    Route::post('/onboarding/remind', [OnboardingController::class, 'remind'])
        ->name('onboarding.remind');
});

// Snapshot endpoint - outside admin auth group, supports admin session OR token.
Route::middleware(['throttle:60,1', EnsureAdminOrAnalyticsToken::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('analytics/snapshot', [AnalyticsController::class, 'snapshot'])
        ->name('analytics.snapshot');
});

// Admin Routes (Protected by check logic in middleware)
Route::middleware(['auth', EnsureUserIsAdmin::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('announcements/{announcement:slug}/preview', [AnnouncementController::class, 'preview'])
        ->name('announcements.preview');
    Route::post('announcements/{announcement}/email-deliveries/retry', [AnnouncementController::class, 'retryFailedEmailDeliveries'])
        ->name('announcements.email-deliveries.retry');
    Route::get('announcements', function () {
        session()->keep('success');

        return redirect(AnnouncementResource::getUrl('index', panel: 'admin'));
    })->name('announcements.index');
    Route::resource('announcements', AnnouncementController::class)
        ->only(['create', 'edit']);
});

// Public Announcements
Route::get('/updates', [PublicAnnouncementController::class, 'index'])->name('announcements.index');
Route::get('/updates/{slug}', [PublicAnnouncementController::class, 'show'])->name('announcements.show');

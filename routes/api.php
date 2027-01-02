<?php

use App\Http\Controllers\Api\V1\AndroidReleaseController;
use App\Http\Controllers\Api\V1\GoogleMobileTokenController;
use App\Http\Controllers\Api\V1\MobileBootstrapController;
use App\Http\Controllers\Api\V1\MobileTokenController;
use App\Http\Controllers\Api\V1\NativePushRegistrationController;
use App\Http\Controllers\Api\V1\NativeReminderPreferenceController;
use App\Http\Controllers\Api\V1\ReadingLogController;
use App\Http\Controllers\Api\V1\ReadingPlanController;
use App\Http\Controllers\HomeReadingController;
use App\Http\Middleware\EstablishReadingTimezone;
use App\Http\Middleware\SerializePlanWrites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/android/release', AndroidReleaseController::class)
        ->middleware('cache.headers:public;max_age=300;s_maxage=300;stale_while_revalidate=600;etag')
        ->name('android.release');

    Route::post('/auth/token', [MobileTokenController::class, 'store'])
        ->middleware('throttle:mobile-login')
        ->name('auth.token.store');

    Route::post('/auth/google-token', GoogleMobileTokenController::class)
        ->middleware('throttle:mobile-google-token')
        ->name('auth.google-token.store');

    Route::middleware(['auth:sanctum', 'abilities:mobile', EstablishReadingTimezone::class])->group(function (): void {
        Route::delete('/auth/token', [MobileTokenController::class, 'destroy'])
            ->name('auth.token.destroy');

        Route::apiSingleton('native-push-registration', NativePushRegistrationController::class)
            ->destroyable()->middleware('throttle:30,1');

        Route::apiSingleton('native-reminder-preferences', NativeReminderPreferenceController::class);

        Route::get('/bootstrap', MobileBootstrapController::class)
            ->name('bootstrap');

        Route::post('/home/reading', HomeReadingController::class)
            ->middleware(SerializePlanWrites::class)->name('home.reading');

        Route::get('/plans', [ReadingPlanController::class, 'index'])->name('plans.index');
        Route::post('/plans/{plan:slug}', [ReadingPlanController::class, 'update'])
            ->middleware(SerializePlanWrites::class)->name('plans.update');

        Route::post('/reading-logs', [ReadingLogController::class, 'store'])
            ->name('reading-logs.store');

        Route::patch('/reading-logs/{readingLog}/note', [ReadingLogController::class, 'updateNote'])
            ->name('reading-logs.note.update');

        Route::delete('/reading-logs/{readingLog}/chapters', [ReadingLogController::class, 'destroyChapters'])
            ->name('reading-logs.chapters.destroy');

        Route::delete('/reading-logs/{readingLog}', [ReadingLogController::class, 'destroy'])
            ->name('reading-logs.destroy');

        Route::get('/reading-logs', [ReadingLogController::class, 'index'])
            ->name('reading-logs.index');
    });
});

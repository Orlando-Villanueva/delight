<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AchievementService;
use App\Services\ExternalReadingService;
use App\Services\ReadingCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ExternalReadingController extends Controller
{
    public function edit(Request $request, ExternalReadingService $external): Response
    {
        $user = $request->user();
        $saved = $external->saved($user);

        return Inertia::render('ExternalReading', [
            'returnToWelcome' => $request->query('from') === 'welcome' && $user->needsOnboarding(),
            'sections' => $external->sections($user, $saved),
            'revision' => $external->revision($user, $saved),
            'maxTotal' => ExternalReadingService::MAX_TOTAL,
        ]);
    }

    public function update(Request $request, ExternalReadingService $external, AchievementService $achievements, ReadingCalendarService $calendar): HttpResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'entries' => ['required', 'array', 'max:75'],
            'entries.*' => ['array:total,chapters'],
            'entries.*.total' => ['required', 'integer', 'between:0,'.ExternalReadingService::MAX_TOTAL],
            'entries.*.chapters' => ['present', 'array', 'list', 'max:150'],
            'entries.*.chapters.*' => ['integer', 'between:1,150'],
        ]);

        $user = DB::transaction(function () use ($request, $data, $external, $achievements): User {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if ($external->replace($user, $data['revision'], $data['entries'])) {
                $achievements->evaluateAndAward($user, lifetimeOnly: true);
            }

            return $user;
        });

        foreach (array_keys(config('localization.supported')) as $locale) {
            Cache::forget($calendar->dashboardStatisticsCacheKey($user, $locale));
        }

        return response()->noContent();
    }
}

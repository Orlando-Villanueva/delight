<?php

namespace App\Http\Controllers;

use App\Enums\OnboardingStep;
use App\Http\Requests\HomeReadingRequest;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\HomeReadingService;
use App\Services\OnboardingService;
use App\Services\ReadingCalendarService;
use App\Services\ReadingLogResult;
use App\Services\ReadingLogService;
use App\Services\ReadingPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class HomeReadingController extends Controller
{
    public function __construct(
        private HomeReadingService $home,
        private OnboardingService $onboarding,
        private ReadingCalendarService $calendar,
        private ReadingLogService $logs,
        private ReadingPlanService $plans,
        private AchievementService $achievements,
    ) {}

    public function __invoke(HomeReadingRequest $request): JsonResponse
    {
        $user = $request->user();
        // SerializePlanWrites holds the account lock through revalidation and credit.
        $state = $request->routeIs('api.v1.home.reading') ? $this->home->forMobile($user) : $this->home->forUser($user);
        abort_unless(hash_equals($state['revision'], $request->validated('revision')), 409);
        $date = $this->calendar->todayFor($user);
        abort_if($date->toDateString() !== $state['date'], 409);
        $key = $request->integer('book_id').'-'.$request->integer('chapter');
        $first = $state['first'] && $this->onboarding->shouldTrackPreFirstReading($user);
        if ($first && ! $user->onboardingStepEvents()->where('step', OnboardingStep::LogFlowReached)->exists()) {
            $this->onboarding->recordStep($user, OnboardingStep::LogFlowReached);
        }

        if ($request->validated('action') === 'independent') {
            $options = $state['starter'] ? [$state['starter']] : $state['suggestions'];
            $chapter = collect($options)->first(fn (array $c): bool => $this->key($c) === $key);
            abort_unless($chapter, 409);
            abort_if($user->readingLogs()->whereDate('date_read', $state['date'])
                ->where('book_id', $chapter['book_id'])->where('chapter', $chapter['chapter'])->exists(), 409);
            $results = collect([$this->logs->logReadingWithResult($user, [
                'book_id' => $chapter['book_id'],
                'chapter' => $chapter['chapter'],
                'date_read' => $state['date'],
            ])]);
        } else {
            $plan = $state['plan'];
            abort_if(! $plan || $plan['complete'], 409);
            $subscription = $user->readingPlanSubscriptions()->active()
                ->whereHas('plan', fn ($query) => $query->where('slug', $plan['slug']))->first();
            abort_unless($subscription && $subscription->getDayNumber() === $plan['day'], 409);
            $unfinished = collect($plan['chapters'])->where('completed', false)->where('credited_elsewhere', false);
            if ($request->validated('action') === 'apply') {
                $chapters = $unfinished->where('logged_today', true);
                abort_if($chapters->isEmpty(), 409);
            } else {
                $next = $unfinished->firstWhere('logged_today', false);
                abort_unless($next && $this->key($next) === $key, 409);
                $chapters = collect([$next]);
            }

            $results = $this->plans->logAllChapters($user, $subscription, $plan['day'], $chapters->values()->all(), $date->toMutable());
        }

        return response()->json([
            'first' => $first,
            'celebration' => $this->celebration($user, $results),
        ]);
    }

    /** @param array{book_id:int,chapter:int} $chapter */
    private function key(array $chapter): string
    {
        return $chapter['book_id'].'-'.$chapter['chapter'];
    }

    /** @param Collection<int, ReadingLogResult> $results */
    private function celebration(User $user, Collection $results): ?array
    {
        $awards = $results->flatMap(fn ($result) => $result->awardedAchievements)->unique('id')->values();
        $firstToday = $results->contains(fn ($result) => $result->isFirstReadingOfDay);
        if ($awards->isEmpty() && ! $firstToday) {
            return null;
        }
        $payload = $this->achievements->getCelebrationPayload($user, $awards, $results->last()->log, $firstToday);

        return empty($payload['earned']) && empty($payload['record']) ? null : $payload;
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MobilePlanRequest;
use App\Models\ReadingPlan;
use App\Models\ReadingPlanSubscription;
use App\Models\User;
use App\Services\ReadingCalendarService;
use App\Services\ReadingPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReadingPlanController extends Controller
{
    public function __construct(
        private ReadingPlanService $plans,
        private ReadingCalendarService $calendar,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->snapshot($request->user())]);
    }

    public function update(MobilePlanRequest $request, ReadingPlan $plan): Response
    {
        $user = $request->user();
        abort_unless($plan->is_active && $plan->isAvailableTo($user), 403);

        // SerializePlanWrites holds the account lock while comparing and writing.
        $state = $this->snapshot($user);
        abort_unless(hash_equals($state['revision'], $request->validated('revision')), 409);
        $subscription = $this->plans->getSubscription($user, $plan);
        $action = $request->validated('action');

        if ($action === 'start') {
            abort_if($subscription !== null, 409);
            $this->plans->subscribe($user, $plan, startDay: $request->integer('start_day'));
        } elseif ($action === 'resume') {
            abort_unless($subscription && ! $subscription->is_active, 409);
            $this->plans->activate($subscription);
        } elseif ($action === 'leave') {
            abort_unless($subscription?->is_active, 409);
            abort_unless($this->plans->removeSubscription($subscription), 409);
        } else {
            abort_unless($subscription?->is_active, 409);
            $day = $request->integer('day');
            abort_if($day !== $subscription->getDayNumber() || $subscription->isComplete(), 409);

            $today = collect($state['plans'])->firstWhere('slug', $plan->slug)['subscription']['reading'];
            $chapters = collect($today['chapters'] ?? [])->where('completed', false);
            if ($action === 'apply') {
                $chapters = $chapters->where('logged_today', true);
            } elseif ($request->has('chapter_key')) {
                $chapters = $chapters->whereStrict('key', $request->validated('chapter_key'));
            }

            abort_if($chapters->isEmpty(), 409);
            $date = $this->calendar->todayFor($user);
            abort_if($date->toDateString() !== $state['date'], 409);

            // A dated log can only credit one day per subscription. Check the entire
            // batch before logAllChapters can reassign an earlier completion.
            $credited = $user->readingLogs()
                ->whereDate('date_read', $state['date'])
                ->whereHas('planCompletions', fn ($query) => $query
                    ->where('reading_plan_subscription_id', $subscription->id)
                    ->where('reading_plan_day', '!=', $day))
                ->get(['book_id', 'chapter'])
                ->map(fn ($log) => $log->book_id.'-'.$log->chapter);
            abort_if($chapters->pluck('key')->intersect($credited)->isNotEmpty(), 409);

            $this->plans->logAllChapters($user, $subscription, $day, $chapters->values()->all(), $date->toMutable());
        }

        return response()->noContent();
    }

    private function snapshot(User $user): array
    {
        [$plans, $subscriptions] = $this->plans->catalogue($user);
        $state = [
            'date' => $this->calendar->todayFor($user)->toDateString(),
            'plans' => $plans->sortBy('id')->values()->map(function (ReadingPlan $plan) use ($subscriptions, $user): array {
                $subscription = $subscriptions->get($plan->id);

                return [
                    'slug' => $plan->slug,
                    'name' => $plan->getShortName(),
                    'description' => $plan->description,
                    'days_count' => $plan->getDaysCount(),
                    'start_days' => $subscription ? [] : collect($plan->days)->map(fn (array $day): array => [
                        'day' => (int) $day['day'],
                        'label' => $day['label'],
                    ])->values(),
                    'subscription' => $subscription ? [
                        'id' => $subscription->id,
                        'active' => $subscription->is_active,
                        'day' => $subscription->getDayNumber(),
                        'tracked_days' => $subscription->getTrackedDaysCount(),
                        'completed_days' => $subscription->getCompletedDaysCount(),
                        'progress' => $subscription->getProgress(),
                        'complete' => $subscription->isComplete(),
                        'reading' => $subscription->is_active ? $this->reading($user, $subscription) : null,
                    ] : null,
                ];
            }),
        ];

        // Bind even an empty catalog to its owner and reading calendar.
        $state['revision'] = hash('sha256', json_encode([
            $user->id, $user->includesDeuterocanonicalBooks(), $this->calendar->timezoneFor($user), $state,
        ], JSON_THROW_ON_ERROR));

        return $state;
    }

    private function reading(User $user, ReadingPlanSubscription $subscription): ?array
    {
        $reading = $this->plans->getTodaysReadingWithStatus($subscription);
        if (! $reading) {
            return null;
        }

        $keys = $this->plans->getUnlinkedTodayChapterKeys($user, $subscription->id, $reading['chapters']);
        $reading['chapters'] = array_map(function (array $chapter) use ($keys): array {
            $key = $chapter['book_id'].'-'.$chapter['chapter'];

            return $chapter + [
                'key' => $key,
                'logged_today' => ! $chapter['completed'] && in_array($key, $keys, true),
            ];
        }, $reading['chapters']);

        return $reading;
    }
}

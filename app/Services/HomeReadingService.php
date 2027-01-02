<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Traits\Localizable;

class HomeReadingService
{
    use Localizable;

    /** @return array<string, mixed> */
    public function forMobile(User $user): array
    {
        $state = $this->withLocale($user->preferredLocale(), fn () => $this->forUser($user));
        unset($state['plan']['url']);

        return $state;
    }

    public function __construct(
        private HomePlanService $plans,
        private HomeSuggestionService $suggestions,
        private ReadingCalendarService $calendar,
        private BibleReferenceService $bible,
    ) {}

    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $today = $this->calendar->todayFor($user);
        $plan = $this->plans->forUser($user);
        $state = $this->suggestions->forUser($user, $plan['excluded_keys'] ?? []);
        $subscription = $plan['subscription_id'] ?? null;
        unset($plan['subscription_id'], $plan['excluded_keys']);
        $state['plan'] = $plan;
        $state['date'] = $today->toDateString();
        $state['next_day_at'] = $today->addDay()->startOfDay()->getTimestampMs();
        $state['locale'] = app()->getLocale();
        $state['timezone'] = $this->calendar->timezoneFor($user);
        $state['starter'] = $state['first'] && ! $plan ? [
            'book_id' => 43,
            'book_name' => $this->bible->getLocalizedBookName(43, app()->getLocale()),
            'chapter' => 1,
        ] : null;

        $state['revision'] = hash('sha256', json_encode([
            $user->id, $subscription, $user->includesDeuterocanonicalBooks(), $state,
        ], JSON_THROW_ON_ERROR));

        return $state;
    }
}

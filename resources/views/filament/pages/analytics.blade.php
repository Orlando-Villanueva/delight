<x-filament-panels::page>
    @push('styles')
        <style>
            .analytics { display: grid; gap: 1.25rem; font-size: .875rem; font-variant-numeric: tabular-nums; }
            .analytics, .analytics-grid > *, .analytics-chart { min-width: 0; }
            .analytics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: 1.25rem; }
            .analytics-totals { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
            @media (min-width: 80rem) { .analytics-totals { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
            .analytics-totals > div { display: grid; grid-row: span 3; grid-template-rows: subgrid; row-gap: .125rem; }
            .analytics-lookup { display: flex; flex-wrap: wrap; align-items: center; gap: .625rem; margin-top: .75rem; }
            .analytics-lookup p { margin-inline-end: auto; }
            .analytics-lookup output { font-weight: 600; }
            .analytics-totals dd { font-size: clamp(1.4rem, 3vw, 2rem); font-weight: 600; letter-spacing: -.035em; }
            .analytics-note, .analytics-totals small { display: block; font-size: .8125rem; line-height: 1.5; color: var(--gray-600); }
            .dark .analytics :is(.analytics-note, small) { color: var(--gray-400); }
            .analytics-list > div { display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; padding-block: .375rem; }
            .analytics .recap-events { row-gap: 0; column-gap: 2.5rem; }
            .analytics-list dd { font-weight: 600; text-align: right; }
            .analytics details, .analytics-list + p, .analytics article + article { margin-top: .875rem; }
            .analytics summary { cursor: pointer; font-weight: 500; color: var(--primary-700); }
            .dark .analytics summary { color: var(--primary-400); }
            .analytics summary + * { margin-top: .5rem; }
            .analytics .fi-wi-chart-frame { height: 16rem; }
            .analytics-chart:has(canvas[width]) .analytics-loading { display: none; }
        </style>
    @endpush

    @php
        $current = $metrics['current_stats'];
        $onboarding = $metrics['onboarding'];
        $activation = $metrics['activation'];
        $funnel = $metrics['onboarding_funnel'];
        $churn = $metrics['churn_recovery'];
        $experiment = $churn['comparisons']['inactive_30_60'];
    @endphp

    <div class="analytics">
        @if ($growth === null)
            <p role="alert">Growth data is unavailable. Reload to try again.</p>
        @else
            <x-filament::section>
                <dl class="analytics-totals">
                    <div>
                        <dt>Weekly active readers</dt>
                        <dd>{{ number_format($growth['weekly']) }}</dd>
                        <small>{{ $today->subDays(6)->format('M j') }} – {{ $today->format('M j') }} · goal 20</small>
                    </div>
                    <div>
                        <dt>New / returning</dt>
                        <dd>{{ number_format($growth['new']) }} / {{ number_format($growth['returning']) }}</dd>
                        <small>Of weekly active readers</small>
                    </div>
                    <div>
                        <dt>Week-two retention</dt>
                        <dd>{{ $growth['cohort'] ? number_format(100 * $growth['retained'] / $growth['cohort'], 1).'%' : '—' }}</dd>
                        <small>{{ $growth['cohort'] ? number_format($growth['retained']).' of '.number_format($growth['cohort']).' first-time readers' : 'No eligible readers in this window' }}</small>
                    </div>
                    <div>
                        <dt>All-time signups</dt>
                        <dd>{{ number_format($growth['total']) }}</dd>
                        <small>Existing accounts with signup dates</small>
                    </div>
                </dl>
                <details>
                    <summary>How readers are counted · {{ $growth['timezone'] }}</summary>
                    <p class="analytics-note">
                        Each reader counts once across the seven calendar dates ending today. New readers have their first recorded
                        reading in that window. Returning readers have an earlier one, even if they skipped last week. Reading dates can be backdated.
                        Sign-ins alone never count.
                    </p>
                    <p class="analytics-note">
                        Week two counts readers with a reading dated 7–13 days after their first,
                        among those who first read {{ $today->subDays(41)->format('M j, Y') }} – {{ $today->subDays(14)->format('M j, Y') }}.
                        Each has had two full weeks. Small groups can produce large percentage swings. Signup dates use local midnight in {{ $growth['timezone'] }}.
                    </p>
                </details>
            </x-filament::section>

            @if ($growth['series'])
                @livewire(\App\Filament\Widgets\SignupChart::class, ['series' => $growth['series']])
            @else
                <x-filament::section heading="Cumulative signups">No dated signups through today.</x-filament::section>
            @endif
        @endif

        <div class="analytics-grid">
            <x-filament::section heading="Onboarding and activation">
                <dl class="analytics-list">
                    <div><dt>Logged a reading · goal ≥80%</dt><dd>{{ $onboarding['total'] ? number_format($onboarding['rate'], 1).'%' : '—' }}</dd></div>
                    <div><dt>Readers / accounts</dt><dd>{{ number_format($onboarding['completed']) }} / {{ number_format($onboarding['total']) }}</dd></div>
                    <div><dt>Mean time to first log · goal &lt;24h</dt><dd>{{ $activation['sample_size'] ? number_format($activation['avg_hours'], 1).'h' : '—' }}</dd></div>
                </dl>
                <p class="analytics-note">From signup to first log creation across {{ number_format($activation['sample_size']) }} readers.</p>
                <details>
                    <summary>Onboarding stages and events</summary>
                    <p class="analytics-note">Latest stage for {{ number_format($funnel['eligible_users']) }} eligible accounts without a reading</p>
                    <dl class="analytics-list">
                        @foreach ($funnel['current_stage_breakdown'] as $stage => $count)
                            <div><dt>{{ Str::headline($stage) }}</dt><dd>{{ number_format($count) }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="analytics-note">All-time step counts across accounts. A reader may appear in multiple steps.</p>
                    <dl class="analytics-list">
                        @foreach ($funnel['step_counts'] as $step => $count)
                            <div><dt>{{ Str::headline($step) }}</dt><dd>{{ number_format($count) }}</dd></div>
                        @endforeach
                    </dl>
                </details>
            </x-filament::section>

            <x-filament::section heading="Current stats">
                <dl class="analytics-list">
                    <div><dt>Accounts without readings</dt><dd>{{ number_format($current['users_no_readings']) }}</dd></div>
                    <div><dt>Last read over 30 days ago or never</dt><dd>{{ number_format($current['inactive_over_30_days']) }}</dd></div>
                    <div><dt>Accounts with an active plan</dt><dd>{{ number_format($current['users_with_active_plan']) }}</dd></div>
                    <div><dt>Mean reading days per reader</dt><dd>{{ number_format($current['avg_reading_days_per_user'], 1) }}</dd></div>
                    <div><dt>Accounts with readings since {{ $metrics['generated_at']->copy()->subDays(6)->format('M j') }}</dt><dd>{{ number_format($current['active_last_7_days']) }} ({{ number_format($metrics['weekly_activity_rate'], 1) }}%)</dd></div>
                </dl>
                <p class="analytics-note">Snapshot as of {{ $metrics['generated_at']->format('M j, Y · H:i T') }}. The snapshot counts dated readings from its cutoff onward, with no upper date limit.</p>
            </x-filament::section>

            <x-filament::section heading="Focus next" description="First readings and time to activation">
                @forelse ($insights as $insight)
                    <article>
                        <strong>{{ $insight['title'] }}</strong>
                        <p class="analytics-note">{{ $insight['detail'] }}</p>
                    </article>
                @empty
                    <p>Onboarding and activation have no flags in this snapshot.</p>
                @endforelse
            </x-filament::section>

            <x-filament::section heading="Churn recovery">
                <x-filament::badge color="warning">Provisional</x-filament::badge>
                <dl class="analytics-list">
                    <div><dt>Campaigns with a sent touch</dt><dd>{{ number_format($churn['total']) }}</dd></div>
                    <div><dt>Reactivation recorded by cutoff</dt><dd>{{ number_format($churn['successes']) }}</dd></div>
                </dl>
                <p class="analytics-note">Includes open observation windows. A reader can have multiple campaigns. These counts cannot establish email impact.</p>
                <details>
                    <summary>{{ $experiment['label'] }}</summary>
                    <p class="analytics-note">Campaigns with a log created during observation / all campaigns</p>
                    <dl class="analytics-list">
                        @foreach (['control' => 'Control', 'followup' => 'Follow-up'] as $key => $label)
                            <div><dt>{{ $label }}</dt><dd>{{ number_format($experiment[$key]['successes']) }} / {{ number_format($experiment[$key]['total']) }}</dd></div>
                        @endforeach
                    </dl>
                </details>
            </x-filament::section>
        </div>

        <x-filament::section :heading="'Annual recap · '.$year">
            @if ($recap === null)
                <p role="alert">Recap totals are unavailable. Reload to try again.</p>
            @else
                <dl class="analytics-list analytics-grid recap-events">
                    @foreach (['open' => 'Opens including revisits', 'share_tap' => 'Share previews', 'native_handoff' => 'Native share handoffs', 'save_initiated' => 'Save initiations', 'read_today' => 'Read today clicks', 'landing_visit' => 'Tagged landing requests'] as $event => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ number_format($recap[$event] ?? 0) }}</dd></div>
                    @endforeach
                </dl>
                <p class="analytics-note">Recorded events can repeat. Handoffs and save initiations do not confirm shares or saves. Tagged requests may include link previews.</p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>

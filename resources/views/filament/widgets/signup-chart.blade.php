<div class="analytics-chart" x-data="{ delayed: false, date: @js(array_key_last($series)) }"
     x-init="setTimeout(() => delayed = true, 10000)">
    <p class="analytics-loading analytics-note" role="status"
       x-text="delayed ? 'Chart unavailable. Use the date lookup below.' : 'Loading signup chart…'">Loading signup chart…</p>
    @include('filament-widgets::chart-widget')
    <div class="analytics-lookup">
        <p class="analytics-note">Hover, touch or choose a date · {{ config('analytics.snapshot_timezone') }}</p>
        <x-filament::input.wrapper>
            <x-filament::input type="date" aria-label="Look up cumulative signups by date" x-model="date"
                :min="array_key_first($series)" :max="array_key_last($series)" />
        </x-filament::input.wrapper>
        <output aria-live="polite"
            x-text="$wire.series[date] === undefined ? 'Choose a date in range' : 'Through date · ' + $wire.series[date].toLocaleString() + ($wire.series[date] === 1 ? ' signup' : ' signups')"></output>
    </div>
</div>

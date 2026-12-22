<x-filament-panels::page>
    <x-filament::section heading="Welcome to Delight Admin">
        <p>Choose Analytics or Announcements from the navigation to manage Delight.</p>
    </x-filament::section>
    <x-filament::section heading="2026 recap email">
        <x-filament::link :href="\App\Filament\Pages\EmailCampaigns::getUrl()">View email campaigns</x-filament::link>
        @if ($recapCampaign === null)
            <p>The campaign is awaiting authorization.</p>
        @else
            <p><strong>{{ $recapCampaign['status'] }}</strong></p>
            @if ($recapCampaign['wait_reason'])
                <p style="margin-top: .5rem;">{{ $recapCampaign['wait_reason'] }}</p>
            @endif

            <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: 1rem; margin-top: 1rem;">
                @foreach (['window_start' => 'Approved start', 'deadline' => 'Deadline', 'last_run' => 'Last run', 'next_run' => 'Next eligible run'] as $key => $label)
                    <div>
                        <dt>{{ $label }} (Toronto)</dt>
                        <dd><strong>{{ $recapCampaign[$key] ? \Carbon\CarbonImmutable::parse($recapCampaign[$key])->format('M j, g:i a') : '—' }}</strong></dd>
                    </div>
                @endforeach
            </dl>

            <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: 1rem; margin-top: 1rem;">
                @foreach (['total' => 'Frozen audience', 'pending' => 'Pending', 'submitted' => 'Submitted to mail transport', 'skipped' => 'Skipped', 'failed' => 'Failed', 'uncertain' => 'Uncertain'] as $key => $label)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd><strong>{{ number_format($recapCampaign[$key]) }}</strong></dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </x-filament::section>
</x-filament-panels::page>

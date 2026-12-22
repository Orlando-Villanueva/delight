<x-filament-panels::page>
    @if ($campaigns->isEmpty())
        <x-filament::section heading="No email campaigns yet">
            The 2026 recap is awaiting authorization.
        </x-filament::section>
    @else
        @unless ($hasRecap)
            <p>The 2026 recap is awaiting authorization.</p>
        @endunless
        <form method="get" action="{{ \App\Filament\Pages\EmailCampaigns::getUrl() }}" style="display:flex;flex-wrap:wrap;align-items:end;gap:1rem">
            <div style="flex:1 1 18rem;min-width:0">
                <label for="campaign">Campaign history</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="campaign" name="campaign">
                        @foreach ($campaigns as $id => $item)
                            <option value="{{ $id }}" @selected($campaign->id === $id)>#{{ $id }} · {{ $item->title }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <x-filament::button type="submit">View campaign</x-filament::button>
        </form>

        <x-filament::section :heading="$campaign->title" :description="$summary['status']">
            @if ($summary['wait_reason'] ?? null)
                <p>{{ $summary['wait_reason'] }}</p>
            @endif
            @if ($summary['total'])
                <p><strong>{{ number_format($summary['handled']) }} of {{ number_format($summary['total']) }} handled</strong>
                    · {{ $summary['audience_finalized'] ? 'Frozen audience' : 'Recorded recipients' }}
                    @if ($summary['completed']) · Final totals for retained records @endif
                </p>
                <progress aria-label="Recipients handled" style="width:100%;accent-color:#2563eb" value="{{ $summary['handled'] }}" max="{{ $summary['total'] }}"></progress>
                <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr));gap:1rem;margin:1rem 0">
                    @foreach (['submitted' => 'Submitted to transport', 'pending' => 'Pending', 'skipped' => 'Skipped', 'failed' => 'Failed', 'uncertain' => 'Uncertain'] as $key => $label)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd><strong style="font-size:1.4rem">{{ number_format($summary[$key]) }}</strong>
                                @if ($key === 'pending') · {{ $campaign->deferred_count }} deferred @endif
                                @if ($key === 'skipped' && $campaign->is_recap_email_campaign) · {{ $campaign->expired_count }} expired @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                <p>Counts exclude deleted records. Deferred recipients are pending with a future retry time.</p>
            @else
                <p>No retained delivery records. Recipient outcomes are unavailable.</p>
            @endif
            <p>Transport submission does not confirm delivery.</p>
            <p>Provider delivery, bounces, opens, clicks and email-attributed returns are unavailable. Recap activity includes visits from all sources.</p>
        </x-filament::section>

        <x-filament::section heading="Timeline · Toronto">
            <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr));gap:1rem">
                @foreach ($timeline as $label => $time)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd><strong>{{ $time?->copy()->setTimezone('America/Toronto')->format('M j, Y, g:i a') ?? '—' }}</strong></dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

        <x-filament::section heading="Recipient outcomes" description="Delivery record IDs only. Times in Toronto.">
            <form method="get" action="{{ \App\Filament\Pages\EmailCampaigns::getUrl() }}" style="display:flex;flex-wrap:wrap;gap:.75rem">
                <input type="hidden" name="campaign" value="{{ $campaign->id }}">
                <x-filament::input.wrapper>
                    <x-filament::input.select aria-label="Outcome" name="outcome">
                        @foreach ($filters as $key => $label)
                            <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::button type="submit" color="gray">Filter</x-filament::button>
            </form>
            @forelse ($deliveries as $delivery)
                <div style="display:flex;flex-wrap:wrap;gap:.25rem 1rem;padding:.85rem 0;border-bottom:1px solid #8884">
                    <strong>#{{ $delivery['id'] }} · {{ $delivery['outcome'] }}</strong>
                    <span>Attempts: {{ $delivery['attempts'] }}</span>
                    @if ($delivery['detail'])<span>{{ $delivery['detail'] }}</span>@endif
                    @if ($delivery['time'])
                        <span>{{ $delivery['retry'] ? 'Retry eligible ' : '' }}{{ $delivery['time'] }}</span>
                    @endif
                </div>
            @empty
                <p>No matching delivery records.</p>
            @endforelse
            @if ($deliveries->hasPages())
                <nav aria-label="Delivery records" style="display:flex;gap:1rem;margin-top:1rem">
                    @if ($deliveries->previousPageUrl())
                        <x-filament::link :href="$deliveries->previousPageUrl()">Previous records</x-filament::link>
                    @endif
                    @if ($deliveries->nextPageUrl())
                        <x-filament::link :href="$deliveries->nextPageUrl()">Next records</x-filament::link>
                    @endif
                </nav>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>

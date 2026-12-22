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

        <x-filament::section :heading="$campaign->title">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem">
                <x-filament::badge color="info">{{ $summary['status'] }}</x-filament::badge>
                @if ($campaign->is_recap_email_campaign)
                    <span>{{ $campaign->recap_email_scheduled ? 'Hourly scheduler' : 'Manual processing' }}</span>
                    @if ($campaign->ends_at?->lte(now()))
                        <strong>Delivery window closed</strong>
                    @endif
                @endif
            </div>
            @if ($summary['wait_reason'] ?? null)
                <p style="margin-top:.5rem">Last recorded wait · {{ $summary['wait_reason'] }}</p>
            @endif
            @if ($nextRun)
                <p style="margin-top:.25rem">Next eligible run · <strong>{{ $nextRun->format('M j, Y, g:i a') }}</strong> Toronto</p>
            @endif

            @if ($summary['total'] || $summary['audience_finalized'] || $summary['completed'])
                <p style="margin-top:1rem;font-size:1.25rem;line-height:1.3">
                    <strong>{{ number_format($summary['submitted']) }} of {{ number_format($summary['total']) }} submitted to transport</strong>
                </p>
                <p>Transport submission does not confirm delivery.</p>
                <p style="margin-top:1rem">
                    <strong>{{ number_format($summary['handled']) }} of {{ number_format($summary['total']) }} handled</strong>
                    · Includes submissions, skips, failures and uncertain outcomes
                </p>
                @if ($summary['total'])
                    <div role="progressbar" aria-label="Recipients handled" aria-valuenow="{{ $summary['handled'] }}" aria-valuemin="0" aria-valuemax="{{ $summary['total'] }}"
                         style="height:.5rem;border-radius:1rem;background:#8884;margin-top:.5rem">
                        <div style="height:100%;width:{{ 100 * $summary['handled'] / $summary['total'] }}%;background:#808896;border-radius:inherit"></div>
                    </div>
                @endif
                <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(45%,11rem),1fr));gap:.75rem;margin:1rem 0">
                    @foreach (['pending' => 'Pending', 'failed' => 'Failed', 'skipped' => 'Skipped', 'uncertain' => 'Uncertain'] as $key => $label)
                        <div style="padding:.625rem;background:#8881;border-radius:.5rem">
                            <dt>{{ $label }}</dt>
                            <dd>
                                <x-filament::badge :color="$summary[$key] && $key !== 'pending' ? ($key === 'failed' ? 'danger' : 'warning') : 'gray'" size="lg">
                                    {{ number_format($summary[$key]) }}
                                </x-filament::badge>
                                @if ($key === 'pending')<small>{{ number_format($campaign->deferred_count) }} deferred</small>@endif
                                @if ($key === 'skipped' && $campaign->is_recap_email_campaign)<small>{{ number_format($campaign->expired_count) }} expired</small>@endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                <p>{{ $summary['completed'] ? 'Final totals for retained records' : ($summary['audience_finalized'] ? 'Frozen audience' : 'Recorded recipients') }} · Counts exclude deleted records.</p>
                <p>Deferred recipients are pending with a future retry time.</p>
            @else
                <p>No retained delivery records. Recipient outcomes are unavailable.</p>
            @endif
            <p style="margin-top:.5rem">Provider delivery, bounces, opens, clicks and email-attributed returns are unavailable. Recap activity includes visits from all sources.</p>
        </x-filament::section>

        <x-filament::section heading="Campaign language" description="Based on the language saved with each retained delivery record.">
            @if (! $languages['EN']['included'] && ! $languages['FR']['included'])
                <p>Language unavailable for this campaign.</p>
            @else
                <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr));gap:1rem">
                    @foreach ($languages as $language => $counts)
                        @continue($language === 'Unknown' && ! $counts['included'])
                        <div>
                            <dt><strong>{{ $language }}</strong></dt>
                            <dd>{{ number_format($counts['included']) }} included · {{ number_format($counts['handled']) }} handled · {{ number_format($counts['submitted']) }} submitted</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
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
                        <span>{{ $delivery['retry'] ? 'Recorded retry time ' : '' }}{{ $delivery['time'] }}</span>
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

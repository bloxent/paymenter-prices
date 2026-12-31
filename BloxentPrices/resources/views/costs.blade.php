<x-filament-panels::page>
@include('bxprices::kit')
<div class="bxp">
    <div style="max-width: 14rem"><select wire:model.live="days" aria-label="Time"><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last year</option></select></div>
    @forelse ($rows as $money => $some)
        <div class="bxp-box"><h2>{{ $money }}</h2><div class="bxp-wide">
            <table><thead><tr><th>Way to pay</th><th>Payments</th><th>Came in</th><th>It kept</th><th>In percent</th><th>Fees on your bills</th><th>Left</th></tr></thead>
                <tbody>@foreach ($some as $one) <tr><td>{{ $one['name'] }}</td><td>{{ $one['many'] }}</td><td>{{ number_format($one['taken'], 2) }}</td><td>{{ $one['percent'] === null ? 'Not told' : number_format($one['kept'], 2) }}</td><td>{{ $one['percent'] === null ? '' : number_format($one['percent'], 2).' %' }}</td><td>{{ number_format($one['ours'], 2) }}</td><td>{{ number_format($one['taken'] - $one['kept'], 2) }}</td></tr> @endforeach</tbody></table></div></div>
    @empty
        <div class="bxp-box"><h2>No payments yet</h2><p>As soon as somebody pays, you see here what each way of paying keeps.</p></div>
    @endforelse
    <p>What a way of paying keeps is what it told Paymenter itself. Some never tell it: then “Not told” stands here, and what is left is the full sum.</p>
</div>
</x-filament-panels::page>

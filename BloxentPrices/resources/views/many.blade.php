<x-filament-panels::page>
@include('bxprices::kit')
<div class="bxp">
    <div class="bxp-box"><h2>What should happen</h2>
        <div class="bxp-fields">
            <label class="f">How<select wire:model.live="rule.how"><option value="percent">By percent</option><option value="plus">By a sum</option><option value="to">To one price</option></select></label>
            <label class="f">Number<input type="number" step="0.01" wire:model="rule.by" placeholder="{{ $rule['how'] === 'percent' ? '10, or -10 for less' : '1.00' }}">@error('rule.by') <span class="bad">{{ $message }}</span> @enderror</label>
            <label class="f">Then<select wire:model="rule.end">@foreach (\Paymenter\Extensions\Others\BloxentPrices\Many::ENDS as $key => $word) <option value="{{ $key }}">{{ $word }}</option> @endforeach</select></label>
            <label class="f">Of<select wire:model="rule.what"><option value="price">The price</option><option value="setup">The price of the setup</option><option value="both">Both</option></select></label>
        </div>
        <div class="bxp-row"><label class="t"><input type="checkbox" value="new" wire:model.live="rule.for">For new orders</label><label class="t"><input type="checkbox" value="running" wire:model.live="rule.for">For running services, from their next bill</label><label class="t"><input type="checkbox" wire:model="rule.options">The choices of a product too</label></div>
        @error('rule.for') <span class="bad">{{ $message }}</span> @enderror
        @if (in_array('running', $rule['for'], true)) <p>People with a running contract mostly have to be told before a price rises, and may leave. Write to them first, for example with Letters.</p> @endif
    </div>
    <div class="bxp-box"><h2>Which prices</h2><p>Leave everything empty for all of them.</p>
        <div class="bxp-fields">
            <label class="f">Categories<select multiple wire:model="rule.categories">@foreach ($categories as $id => $word) <option value="{{ $id }}">{{ $word }}</option> @endforeach</select></label>
            <label class="f">Products @if ($all > 100) <input type="search" wire:model.live.debounce.400ms="find" placeholder="Find in {{ number_format($all) }}" aria-label="Find a product"> @endif<select multiple wire:model="rule.products">@foreach ($products as $id => $word) <option value="{{ $id }}">{{ $word }}</option> @endforeach</select></label>
            <label class="f">Word in the name<input type="text" maxlength="60" wire:model="rule.word"></label>
            <label class="f">Paid<select wire:model="rule.every"><option value="">Any time</option><option value="once">Once</option>@foreach ($times as $key => $word) <option value="{{ $key }}">{{ $word }}</option> @endforeach</select></label>
            <label class="f">Money<select wire:model="rule.currency"><option value="">All</option>@foreach ($currencies as $code) <option value="{{ $code }}">{{ $code }}</option> @endforeach</select></label>
        </div>
        <div class="bxp-row"><x-filament::button wire:click="look" wire:target="look">Show me first</x-filament::button></div>
    </div>
    @if ($rows !== null)
        <div class="bxp-box"><h2>{{ $rows->isEmpty() ? 'Nothing would change' : ($rows->count() === 1 ? 'One price would change' : number_format($rows->count()).' prices would change') }}</h2>
            @foreach ($sums ?? [] as $code => $sum) @if (abs($sum['up']) >= 0.005) <p>Running services: {{ $sum['up'] > 0 ? '+' : '−' }}{{ number_format(abs($sum['up']), 2) }} {{ $code }} with each of their next bills together.</p> @endif @endforeach
            @if ($rows->isNotEmpty())
                <div class="bxp-wide"><table><thead><tr><th>Price of</th><th>Now</th><th>Then</th><th>Setup now</th><th>Setup then</th><th>Money</th></tr></thead><tbody>
                    @foreach ($rows->take(200) as $one) <tr wire:key="{{ $one['kind'].$one['of'] }}"><td>{{ $one['label'] }}</td><td>{{ number_format($one['old'], 2) }}</td><td>{{ number_format($one['new'], 2) }}</td><td>{{ $one['old_setup'] ? number_format($one['old_setup'], 2) : '' }}</td><td>{{ $one['new_setup'] ? number_format($one['new_setup'], 2) : '' }}</td><td>{{ $one['currency'] }}</td></tr> @endforeach
                </tbody></table></div>
                @if ($rows->count() > 200) <p>And {{ number_format($rows->count() - 200) }} more.</p> @endif
                @if ($may) <div class="bxp-row"><div style="flex: 1 1 14rem; max-width: 24rem"><input type="text" maxlength="120" wire:model="name" placeholder="A name for it, if you like" aria-label="Name"></div><x-filament::button wire:click="write" wire:target="write">Change them</x-filament::button></div> @endif
            @endif
        </div>
    @endif
    @if ($past->isNotEmpty())
        <div class="bxp-box"><h2>What was changed</h2><div class="bxp-wide"><table><thead><tr><th>Change</th><th>Prices</th><th>By</th><th>When</th><th></th></tr></thead><tbody>
            @foreach ($past as $one) <tr wire:key="past-{{ $one->id }}"><td>{{ $one->name }}</td><td>{{ number_format($one->count) }}</td><td>{{ $one->user?->name }}</td><td>{{ $one->created_at->diffForHumans() }}</td><td>@if ($one->undone_at) Taken back{{ $one->kept ? ', '.$one->kept.' kept' : '' }} @elseif ($may) <x-filament::button size="sm" color="gray" wire:click="undo({{ $one->id }})" wire:confirm="Bring the old prices back?">Take it back</x-filament::button> @endif</td></tr> @endforeach
        </tbody></table></div></div>
    @endif
</div>
</x-filament-panels::page>

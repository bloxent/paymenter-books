@php
    $word = fn (float $one): string => $one < 0 ? 'is-bad' : 'is-good';
    $most = max(1, ...array_map(fn (array $one): float => max(0, $one['left']), $n['months'])); $least = min(0, ...array_map(fn (array $one): float => $one['left'], $n['months'])); $all = $most - $least; $zero = $most / $all * 100;
    $month = fn (string $at, string $as): string => \Illuminate\Support\Carbon::parse($at)->translatedFormat($as);
    $lists = ['products' => 'By product', 'nodes' => 'By node', 'tax' => 'Tax'];
@endphp
<x-filament-panels::page>
@include('bxbooks::kit')
<div class="bxb">
    <div class="bxb-row">
        <div class="bxb-set" role="group" aria-label="Time">@foreach (\Paymenter\Extensions\Others\BloxentBooks\Admin\Pages\Profit::SPANS as $key => $name)<button type="button" class="bxb-key" aria-pressed="{{ $time === $key ? 'true' : 'false' }}" wire:click="$set('time', '{{ $key }}')">{{ $name }}</button>@endforeach</div>
        @if (count($currencies) > 1)<div class="bxb-set" role="group" aria-label="Money">@foreach ($currencies as $one)<button type="button" class="bxb-key" aria-pressed="{{ $currency === $one ? 'true' : 'false' }}" wire:click="$set('in', '{{ $one }}')">{{ $one }}</button>@endforeach</div>@endif
    </div>
    <div class="bxb-four">
        <section class="bxb-box" style="gap: 0"><h2>Left over</h2><p class="bxb-num {{ $word($n['left']) }}">{{ $money($n['left']) }}</p><p class="bxb-soft">@if ($n['net'] > 0){{ round($n['left'] / $n['net'] * 100) }} % of what came in @else Before your own taxes @endif</p></section>
        <section class="bxb-box" style="gap: 0"><h2>Came in</h2><p class="bxb-num">{{ $money($n['net']) }}</p><p class="bxb-soft">@if (abs($n['tax']) >= .005)And {{ $money($n['tax']) }} tax that is not yours @else No tax in it @endif</p></section>
        <section class="bxb-box" style="gap: 0"><h2>Costs</h2><p class="bxb-num">{{ $money($n['costs']) }}</p><p class="bxb-soft">{{ \Paymenter\Extensions\Others\BloxentBooks\Money::$back ? 'Without the tax you get back' : 'With their tax' }}</p></section>
        <section class="bxb-box" style="gap: 0"><h2>Fees</h2><p class="bxb-num">{{ $money($n['fees']) }}</p><p class="bxb-soft">What the ways to pay kept</p></section>
    </div>
    @if (count($n['months']) > 1)
    <section class="bxb-box"><h2>Left over, month by month</h2>
        <div class="bxb-chart" x-data="{ now: null }" x-on:mouseleave="now = null">
            <span class="bxb-zero" style="top: {{ round($zero, 2) }}%"></span>
            @foreach ($n['months'] as $i => $one)
            <button type="button" x-on:mouseenter="now = {{ $i }}" x-on:focus="now = {{ $i }}" x-on:blur="now = null" aria-label="{{ $month($one['at'], 'F Y') }}: {{ $money($one['left']) }}">
                <i @class(['is-under' => $one['left'] < 0]) style="{{ $one['left'] < 0 ? 'top: '.round($zero, 2).'%' : 'bottom: '.round(100 - $zero, 2).'%' }}; height: {{ round(abs($one['left']) / $all * 100, 2) }}%"></i>
                <span class="bxb-tip" x-show="now === {{ $i }}" x-cloak><strong>{{ $month($one['at'], 'F Y') }}: {{ $money($one['left']) }}</strong>{{ $money($one['net']) }} came in<br>{{ $money($one['costs']) }} costs and fees</span>
            </button>
            @endforeach
        </div>
        <div class="bxb-days" aria-hidden="true">@foreach ($n['months'] as $one)<span>{{ $month($one['at'], 'M') }}</span>@endforeach</div>
    </section>
    @endif
    <section class="bxb-box">
        <div class="bxb-set" role="tablist">@foreach ($lists as $key => $name)<button type="button" role="tab" class="bxb-key" aria-selected="{{ $by === $key ? 'true' : 'false' }}" wire:click="$set('by', '{{ $key }}')">{{ $name }}</button>@endforeach</div>
        @if ($by === 'tax')
            @if ($n['taxes'])
            <div class="bxb-wide"><table><thead><tr><th>Country</th><th class="is-sum">Rate</th><th class="is-sum">Sales without tax</th><th class="is-sum">Tax</th></tr></thead><tbody>
                @foreach ($n['taxes'] as $one)<tr><td>{{ match ($one['country']) { '' => 'Without tax', 'all' => 'Everywhere', default => config('app.countries')[$one['country']] ?? $one['country'] } }}</td><td class="is-sum">{{ rtrim(rtrim(number_format($one['rate'], 2), '0'), '.') }} %</td><td class="is-sum">{{ $money($one['net']) }}</td><td class="is-sum">{{ $money($one['tax']) }}</td></tr>@endforeach
            </tbody></table></div>
            @endif
            <p class="bxb-soft">Tax inside the costs you paid in this time: {{ $money($n['input']) }}. Counted on the day the money moved. Your tax adviser decides what belongs into a return.</p>
        @else
            @if ($n[$by])
            <div class="bxb-wide"><table><thead><tr><th>{{ $by === 'nodes' ? 'Node' : 'Product' }}</th><th class="is-sum">Services</th><th class="is-sum">Came in</th><th class="is-sum">Costs</th><th class="is-sum">Left over</th></tr></thead><tbody>
                @foreach ($n[$by] as $one)<tr><td>{{ $one['name'] }}@if ($by === 'nodes' && $one['costs'] > 0)<p class="bxb-soft">@if ($one['needs'] === null)Nobody on it paid in this time @elseif ($one['needs'] <= $one['services']){{ $one['needs'] === 1 ? 'One service pays' : $one['needs'].' services pay' }} for it, {{ $one['services'] }} did @else{{ $one['needs'] - $one['services'] === 1 ? 'One' : $one['needs'] - $one['services'] }} more like these would pay for it @endif</p>@endif</td><td class="is-sum">{{ $one['services'] }}</td><td class="is-sum">{{ $money($one['net']) }}</td><td class="is-sum">{{ $money($one['costs']) }}</td><td class="is-sum"><b class="{{ $word($one['left']) }}">{{ $money($one['left']) }}</b></td></tr>@endforeach
            </tbody></table></div>
            @else <p class="bxb-soft">{{ $by === 'nodes' ? 'No node is known yet. Bridge 1.1.1 and Machines tell where each server stands, and a cost can be written down for a node.' : 'Nothing was paid in this time.' }}</p> @endif
            <p class="bxb-soft">After fees, without tax. @if ($by === 'products' && abs($n['shop']) >= .005){{ $money($n['shop']) }} of costs are for the whole shop and stand with no product. @endif @if ($by === 'products' && abs($n['credit']) >= .005){{ $money($n['credit']) }} {{ $n['credit'] > 0 ? 'was loaded as credit and is not used yet.' : 'more credit was used than loaded.' }} @endif @if ($by === 'products' && abs($n['other']) >= .005){{ $money($n['other']) }} came from bills without a product.@endif</p>
        @endif
    </section>
    @if ($n['kinds'])
    <section class="bxb-box"><h2>Where the money goes</h2>
        <ul class="bxb-list">@foreach ($n['kinds'] as $name => $sum)<li><div><span>{{ $name }}</span><b>{{ $money($sum) }}</b></div><p class="bxb-bar"><i style="width: {{ round(max(0, $sum) / max(1, ...array_values($n['kinds'])) * 100, 1) }}%"></i></p></li>@endforeach</ul>
    </section>
    @endif
    @include('bxbooks::by')
</div>
</x-filament-panels::page>

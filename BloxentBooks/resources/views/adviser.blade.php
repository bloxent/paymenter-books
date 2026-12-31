<x-filament-panels::page>
@include('bxbooks::kit')
<div class="bxb">
    <section class="bxb-box"><h2>Files</h2>
        <div class="bxb-fields">
            <label>First day<input type="date" wire:model="from"></label><label>Last day<input type="date" wire:model="to"></label>
            @if (count($currencies) > 1)<label>Money<select wire:model="in">@foreach ($currencies as $one)<option>{{ $one }}</option>@endforeach</select></label>@endif
        </div>
        @error('from')<p class="bxb-soft is-bad">{{ $message }}</p>@enderror @error('to')<p class="bxb-soft is-bad">{{ $message }}</p>@enderror
        <ul class="bxb-list">
            <li><div><span><b>A table</b><p class="bxb-soft">Income, money given back, fees and costs, one line each. Opens in every table program.</p></span><span><x-filament::button color="gray" wire:click="table">Download</x-filament::button></span></div></li>
            <li><div><span><b>Everything in one file</b><p class="bxb-soft">The table, and the bills you added to your costs.</p></span><span><x-filament::button color="gray" wire:click="everything">Download</x-filament::button></span></div></li>
            <li><div><span><b>DATEV</b><p class="bxb-soft">A booking batch in euros, for tax advisers in Germany. {{ $ready ? '' : 'It needs their account numbers first.' }}</p></span><span class="bxb-set">{{ $this->accountsAction }} @if ($ready)<x-filament::button color="gray" wire:click="datev">Download</x-filament::button>@endif</span></div>
                @if ($notes)<ul>@foreach ($notes as $one)<li class="bxb-state is-no">{{ $one }}</li>@endforeach</ul>@endif</li>
        </ul>
    </section>
    <div class="bxb-two">
        <section class="bxb-box"><h2>Closed months</h2>
            <p class="bxb-state {{ $closed ? 'is-on' : 'is-off' }}">{{ $closed ? 'Closed up to and with '.\Illuminate\Support\Carbon::parse($closed)->translatedFormat('j F Y') : 'Nothing is closed' }}</p>
            <p class="bxb-soft">In a closed time no cost can be added, changed or deleted. What your tax adviser has stays true.</p>
            <div class="bxb-set" style="gap: 1rem">{{ $this->closeAction }} @if ($this->openAction->isVisible()){{ $this->openAction }}@endif</div>
        </section>
        <section class="bxb-box"><h2>Lexware Office</h2>
            <p class="bxb-state {{ $on ? ($said ? 'is-no' : 'is-on') : 'is-off' }}">{{ $on ? ($said['word'] ?? 'Connected') : 'Not connected' }}</p>
            <p class="bxb-soft">{{ $on ? "$there bills and costs are there. New ones follow every five minutes." : 'Paid bills and costs go there by themselves, with their files. Formerly lexoffice.' }}</p>
            <div class="bxb-set" style="gap: 1rem">{{ $this->connectAction }} @if ($this->partAction->isVisible()){{ $this->partAction }}@endif</div>
        </section>
    </div>
    @if ($refused)
    <section class="bxb-box"><h2>Not taken by Lexware</h2>
        <ul class="bxb-list">@foreach ($refused as $one)<li><div><span><b>{{ $one['name'] }}</b><p class="bxb-soft">{{ $one['said'] }}</p></span>@if (\Paymenter\Extensions\Others\BloxentBooks\Admin\Pages\Adviser::may())<span><x-filament::button color="gray" size="sm" wire:click="again({{ $one['id'] }})">Try again</x-filament::button></span>@endif</div></li>@endforeach</ul>
    </section>
    @endif
    @include('bxbooks::by')
</div>
</x-filament-panels::page>

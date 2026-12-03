<x-filament-panels::page>
    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: end;">
        @if ($hasAccountFilter)
            <label style="min-width: 16rem; font-size: 0.8rem;">Akun
                <x-filament::input.wrapper><x-filament::input.select wire:model.live="accountId">
                    <option value="">Pilih akun…</option>
                    @foreach ($accounts as $a) <option value="{{ $a->id }}">{{ $a->code }} · {{ $a->name }}</option> @endforeach
                </x-filament::input.select></x-filament::input.wrapper>
            </label>
        @endif
        @unless ($asOfOnly || $noRange)
            <label style="font-size: 0.8rem;">Dari <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper></label>
        @endunless
        @unless ($noRange)<label style="font-size: 0.8rem;">{{ $asOfOnly ? 'Per tanggal' : 'Sampai' }} <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper></label>@endunless
    </div>
    <x-filament::section compact>
        <div style="overflow-x: auto;">@include($body)</div>
    </x-filament::section>
</x-filament-panels::page>

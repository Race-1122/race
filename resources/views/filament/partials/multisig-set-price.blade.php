@php
    $live = $live ?? [];
    $hub = \App\Filament\Pages\MultisigControlCenter::getUrl();
@endphp

<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url ?? $hub" color="gray" size="sm">← {{ __('Control Center') }}</x-filament::button>
</div>

@include('orchid.multisig-set-price-status', ['live' => $live, 'back_url' => $back_url ?? $hub])

<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Set price (Multisig)') }}</x-slot>
    <form class="grid gap-3 md:grid-cols-2 items-end">
        <div>
            <label class="text-sm font-medium">{{ __('USDT per 1 RACE') }}</label>
            <input type="text" wire:model="price" class="fi-input w-full mt-1 rounded-lg font-mono" placeholder="0.4" required>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-filament::button type="button" wire:click="prepare">{{ __('Prepare Multisig tx') }}</x-filament::button>
            <x-filament::button type="button" wire:click="prepareFromLp" color="success">{{ __('Use LP ratio') }}</x-filament::button>
            <x-filament::button type="button" wire:click="clearPrepared" color="gray">{{ __('Clear') }}</x-filament::button>
        </div>
    </form>
</x-filament::section>

@include('orchid.multisig-ops-page', array_merge(get_defined_vars(), ['hide_multisig_back' => true]))
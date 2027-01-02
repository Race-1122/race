@php
    $hub = \App\Filament\Pages\MultisigControlCenter::getUrl();
@endphp

<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url ?? $hub" color="gray" size="sm">← {{ __('Control Center') }}</x-filament::button>
</div>

<x-filament::section class="mb-4">
    <x-slot name="heading">{{ $page_title ?? __('Withdraw funds') }}</x-slot>
    <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">{{ $page_note ?? '' }}</p>
    <form wire:submit.prevent="prepare" class="grid gap-3 md:grid-cols-3">
        @csrf
        <div>
            <label class="text-sm font-medium">{{ __('Asset') }}</label>
            <select name="asset" class="fi-select w-full mt-1 rounded-lg" required>
                <option value="race">RACE</option>
                <option value="usdt">USDT</option>
                <option value="bnb">BNB</option>
            </select>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('To wallet') }}</label>
            <input type="text" name="to" class="fi-input w-full mt-1 rounded-lg" placeholder="0x…" required>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Amount') }}</label>
            <input type="text" name="amount" class="fi-input w-full mt-1 rounded-lg" placeholder="100" required>
        </div>
        <div class="md:col-span-3 flex gap-2">
            <x-filament::button type="submit">{{ __('Prepare Multisig tx') }}</x-filament::button>
            <x-filament::button type="button" wire:click="clearPrepared" color="gray">{{ __('Clear') }}</x-filament::button>
        </div>
    </form>
</x-filament::section>

@include('orchid.multisig-ops-page', array_merge(get_defined_vars(), ['hide_multisig_back' => true]))
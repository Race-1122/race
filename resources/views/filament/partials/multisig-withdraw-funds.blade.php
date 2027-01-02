@include('filament.partials.multisig.back', ['back_url' => $back_url ?? null])

<x-filament::section class="mb-4">
    <x-slot name="heading">{{ $page_title ?? __('Withdraw funds') }}</x-slot>
    @if (! empty($page_note))
        <x-slot name="description">{{ $page_note }}</x-slot>
    @endif
    <form wire:submit.prevent="prepare" class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="text-sm font-medium">{{ __('Asset') }}</label>
            <select wire:model="asset" class="fi-select w-full mt-1 rounded-lg" required>
                <option value="race">RACE</option>
                <option value="usdt">USDT</option>
                <option value="bnb">BNB</option>
            </select>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('To wallet') }}</label>
            <input type="text" wire:model="to" class="fi-input w-full mt-1 rounded-lg font-mono" placeholder="0x…" required>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Amount') }}</label>
            <input type="text" wire:model="amount" class="fi-input w-full mt-1 rounded-lg" placeholder="100" required>
        </div>
        <div class="md:col-span-3 flex flex-wrap gap-2">
            <x-filament::button type="submit">{{ __('Prepare Multisig tx') }}</x-filament::button>
            <x-filament::button type="button" wire:click="clearPrepared" color="gray">{{ __('Clear') }}</x-filament::button>
        </div>
    </form>
</x-filament::section>

@include('filament.partials.multisig.ops-tail', array_merge(get_defined_vars(), ['hide_page_heading' => true]))
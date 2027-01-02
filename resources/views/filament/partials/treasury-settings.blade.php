<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section>
    <x-slot name="heading">{{ __('Treasury deposit address') }}</x-slot>
    <form wire:submit.prevent="save" class="grid gap-3 max-w-xl">
        <div>
            <label class="text-sm font-medium">{{ __('Deposit address') }}</label>
            <input type="text" name="address" value="{{ $address ?? '' }}" class="fi-input w-full mt-1 font-mono" required>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Network label') }}</label>
            <input type="text" name="network_label" value="{{ $network_label ?? '' }}" class="fi-input w-full mt-1" required>
        </div>
        <x-filament::button type="submit">{{ __('Save') }}</x-filament::button>
    </form>
</x-filament::section>
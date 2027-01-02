<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Change team structure') }}</x-slot>
    <div class="grid gap-3 md:grid-cols-2 max-w-3xl">
        <div>
            <label class="text-sm font-medium">{{ __('Member user ID') }}</label>
            <input type="number" wire:model="user_id" name="user_id" class="fi-input w-full mt-1">
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('New sponsor user ID') }}</label>
            <input type="number" wire:model="new_sponsor_user_id" name="new_sponsor_user_id" class="fi-input w-full mt-1">
        </div>
        <div class="md:col-span-2 flex gap-2">
            <x-filament::button type="button" wire:click="load">{{ __('Load') }}</x-filament::button>
            <x-filament::button type="button" wire:click="save" color="success">{{ __('Save new sponsor') }}</x-filament::button>
        </div>
    </div>
    <p class="text-sm mt-3 text-gray-600">{{ $member_preview ?? '' }}</p>
    <p class="text-sm text-gray-600">{{ $sponsor_preview ?? '' }}</p>
</x-filament::section>
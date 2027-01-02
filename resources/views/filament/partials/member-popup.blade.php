<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section>
    <x-slot name="heading">{{ __('Member popup') }}</x-slot>
    <form wire:submit.prevent="save" class="grid gap-3 max-w-xl">
        <label class="flex gap-2 items-center text-sm">
            <input type="checkbox" name="enabled" value="1" @checked($enabled ?? false)>
            {{ __('Enable popup for all members') }}
        </label>
        <div>
            <label class="text-sm font-medium">{{ __('Title') }}</label>
            <input type="text" name="title" value="{{ $title ?? '' }}" class="fi-input w-full mt-1">
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Message') }}</label>
            <textarea name="message" rows="5" class="fi-input w-full mt-1">{{ $message ?? '' }}</textarea>
        </div>
        <x-filament::button type="submit">{{ __('Save') }}</x-filament::button>
    </form>
</x-filament::section>
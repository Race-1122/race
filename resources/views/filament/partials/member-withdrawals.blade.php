<div class="mb-4">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('All admin tools') }}</x-filament::button>
</div>
<x-filament::section class="mb-4">
    <p class="text-sm font-medium mb-3">{{ $status_preview ?? '' }}</p>
    <x-filament::button wire:click="startNow" color="success" class="mb-4">{{ __('GLOBAL withdrawals ON now') }}</x-filament::button>
    <form wire:submit.prevent="save" class="grid gap-3 max-w-lg">
        <label class="flex gap-2 text-sm"><input type="checkbox" name="withdrawals_disabled" value="1" @checked($withdrawals_disabled ?? false)> {{ __('Global permanent OFF') }}</label>
        <div>
            <label class="text-sm">{{ __('Lock hours') }}</label>
            <input type="number" name="lock_hours" class="fi-input w-full mt-1" value="{{ $lock_hours ?? '' }}">
        </div>
        <div>
            <label class="text-sm">{{ __('Locked until (datetime)') }}</label>
            <input type="datetime-local" name="withdrawals_locked_until" class="fi-input w-full mt-1"
                   value="{{ isset($withdrawals_locked_until) && $withdrawals_locked_until ? $withdrawals_locked_until->format('Y-m-d\TH:i') : '' }}">
        </div>
        <label class="flex gap-2 text-sm"><input type="checkbox" name="clear_timed_lock" value="1"> {{ __('Clear timed global lock') }}</label>
        <label class="flex gap-2 text-sm"><input type="checkbox" name="clear_all_personal_locks" value="1" @checked($clear_all_personal_locks ?? true)> {{ __('Clear all personal locks when global ON') }}</label>
        <x-filament::button type="submit">{{ __('Save withdrawal policy') }}</x-filament::button>
    </form>
</x-filament::section>
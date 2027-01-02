<div class="mb-4 flex flex-wrap gap-2 items-center">
    <x-filament::button tag="a" :href="$back_url" color="gray" size="sm">← {{ __('User Full Data') }}</x-filament::button>
    <x-filament::button wire:click="disableWithdrawals" color="warning" size="sm">{{ __('Temporary withdraw OFF') }}</x-filament::button>
    <x-filament::button wire:click="enableWithdrawals" color="success" size="sm">{{ __('Withdraw ON') }}</x-filament::button>
    <x-filament::button wire:click="loginAsViewOnly" size="sm">{{ __('View as member') }}</x-filament::button>
</div>
@include('orchid.user-dossier-summary', get_defined_vars())
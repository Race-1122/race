<x-filament::section>
    <x-slot name="heading">{{ __('Saari admin powers — ek index') }}</x-slot>
    <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
        {{ __('Purane Orchid panel ke') }} <strong>{{ __('har menu point') }}</strong>
        {{ __('yahan list hain: multisig, ICO, income, members, reports — sab links.') }}
    </p>
    <x-filament::button tag="a" :href="$url" size="lg">
        {{ __('Open: All admin tools') }}
    </x-filament::button>
</x-filament::section>
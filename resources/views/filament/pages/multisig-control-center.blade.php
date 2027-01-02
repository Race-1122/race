<x-filament-panels::page>
    <x-filament::section class="mb-6">
        <x-slot name="heading">{{ __('Multisig V3 control center') }}</x-slot>
        <x-slot name="description">
            {{ __('Pause / unpause / freeze / token / swap / treasury / wiring — saari Multisig chain ops YAHIN se. Pool add/remove/set price → ') }}
            <a href="{{ $liquidity_hub_url }}" class="text-primary-600 dark:text-primary-400 underline">{{ __('Liquidity hub') }}</a>
            {{ __(' (alag page).') }}
        </x-slot>
        <div class="flex flex-wrap gap-2 text-xs">
            <x-filament::badge color="warning">3-of-5</x-filament::badge>
            <x-filament::badge color="gray">TIMELOCK 0</x-filament::badge>
            <x-filament::badge color="gray">BSC {{ $chain_id ?? 56 }}</x-filament::badge>
        </div>
    </x-filament::section>

    @include('filament.partials.multisig.contracts', get_defined_vars())

    @foreach ($page_groups ?? [] as $groupName => $groupPages)
        <x-filament::section class="mb-6">
            <x-slot name="heading">{{ $groupName }}</x-slot>
            <div class="fi-sc fi-grid lg:fi-grid-cols-2 xl:fi-grid-cols-3 fi-gap-4">
                @foreach ($groupPages as $page)
                    <a href="{{ $page['url'] }}" class="block rounded-xl border border-gray-200 dark:border-white/10 p-4 hover:border-primary-500/50 transition-colors">
                        <h3 class="font-semibold text-sm mb-2">{{ $page['title'] }}</h3>
                        <p class="text-sm text-gray-600 dark:text-gray-300 min-h-[2.5rem] mb-3">{{ $page['desc'] }}</p>
                        <span class="text-xs font-medium text-primary-600 dark:text-primary-400">{{ __('Open →') }}</span>
                    </a>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
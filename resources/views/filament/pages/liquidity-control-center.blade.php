<x-filament-panels::page>
    <x-filament::section class="mb-6">
        <x-slot name="heading">{{ __('InternalSwap liquidity hub') }}</x-slot>
        <x-slot name="description">
            {{ __('Yahan sirf pool liquidity: Add = deploy-admin wallet (Multisig nahi). Set price / Remove = Multisig 3-of-5. Pause, token, treasury — ') }}
            <a href="{{ $multisig_hub_url }}" class="text-primary-600 dark:text-primary-400 underline">{{ __('Multisig V3 control center') }}</a>.
        </x-slot>
    </x-filament::section>

    @include('filament.partials.multisig.contracts', get_defined_vars())

    @foreach ($page_groups ?? [] as $groupName => $groupPages)
        <x-filament::section class="mb-6">
            <x-slot name="heading">{{ $groupName }}</x-slot>
            <div class="fi-sc fi-grid lg:fi-grid-cols-2 xl:fi-grid-cols-3 fi-gap-4">
                @foreach ($groupPages as $page)
                    <a href="{{ $page['url'] }}" class="block rounded-xl border border-gray-200 dark:border-white/10 p-4 hover:border-primary-500/50 transition-colors">
                        <div class="flex flex-wrap gap-2 mb-2">
                            @if (! empty($page['multisig']))
                                <x-filament::badge color="warning" size="sm">Multisig 3/5</x-filament::badge>
                            @else
                                <x-filament::badge color="success" size="sm">{{ __('Admin wallet') }}</x-filament::badge>
                            @endif
                        </div>
                        <h3 class="font-semibold text-sm mb-2">{{ $page['title'] }}</h3>
                        <p class="text-sm text-gray-600 dark:text-gray-300 min-h-[2.5rem] mb-3">{{ $page['desc'] }}</p>
                        <span class="text-xs font-medium text-primary-600 dark:text-primary-400">{{ __('Open →') }}</span>
                    </a>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
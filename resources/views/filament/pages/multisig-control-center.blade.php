<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('Multisig V3 control center') }}</x-slot>
        <dl class="grid gap-3 text-sm md:grid-cols-2">
            <div><dt class="text-gray-500">{{ __('Multisig') }}</dt><dd class="font-mono text-xs break-all">{{ $multisig }}</dd></div>
            <div><dt class="text-gray-500">{{ __('RaceCoin') }}</dt><dd class="font-mono text-xs break-all">{{ $race_token ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">{{ __('Controller') }}</dt><dd class="font-mono text-xs break-all">{{ $swap_controller ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">{{ __('Internal swap') }}</dt><dd class="font-mono text-xs break-all">{{ $internal_swap ?: '—' }}</dd></div>
            <div class="md:col-span-2"><dt class="text-gray-500">{{ __('Income module') }}</dt><dd class="font-mono text-xs break-all">{{ $income_module ?: '—' }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-gray-500">3-of-5 · TIMELOCK=0</p>
    </x-filament::section>

    @if (! empty($pages))
        <div class="fi-sc fi-grid lg:fi-grid-cols-2 fi-gap-6 mt-6">
            @foreach ($pages as $page)
                <x-filament::section>
                    <x-slot name="heading">{{ $page['title'] }}</x-slot>
                    <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">{{ $page['desc'] }}</p>
                    <x-filament::button tag="a" :href="$page['url']">{{ __('Open') }}</x-filament::button>
                </x-filament::section>
            @endforeach
        </div>
    @endif

    <x-filament::section class="mt-6" icon="heroicon-o-information-circle">
        <x-slot name="heading">{{ __('How it works') }}</x-slot>
        <p class="text-sm text-gray-600 dark:text-gray-300">
            {{ __('Each action uses Multisig: Submit → Confirm → Execute. The site does not move Multisig funds — it only builds calldata and wallet buttons.') }}
        </p>
    </x-filament::section>
</x-filament-panels::page>
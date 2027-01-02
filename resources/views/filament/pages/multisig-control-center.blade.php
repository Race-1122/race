<x-filament-panels::page>
    <x-filament::section class="mb-6">
        <x-slot name="heading">{{ __('Multisig V3 control center') }}</x-slot>
        <x-slot name="description">{{ __('Connect signer wallet on each page → Submit → Confirm (3-of-5) → Execute. Site never moves Multisig funds automatically.') }}</x-slot>
        <dl class="grid gap-3 text-sm md:grid-cols-2">
            <div><dt class="text-gray-500">{{ __('Multisig') }}</dt><dd class="font-mono text-xs break-all">{{ $multisig }}</dd></div>
            <div><dt class="text-gray-500">{{ __('RaceCoin') }}</dt><dd class="font-mono text-xs break-all">{{ $race_token ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">{{ __('Controller') }}</dt><dd class="font-mono text-xs break-all">{{ $swap_controller ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">{{ __('Internal swap') }}</dt><dd class="font-mono text-xs break-all">{{ $internal_swap ?: '—' }}</dd></div>
            <div class="md:col-span-2"><dt class="text-gray-500">{{ __('Income module') }}</dt><dd class="font-mono text-xs break-all">{{ $income_module ?: '—' }}</dd></div>
        </dl>
        <p class="text-xs text-gray-500 mt-2">3-of-5 · TIMELOCK=0 · Chain {{ $chain_id ?? 56 }}</p>
    </x-filament::section>

    <div class="fi-sc fi-grid lg:fi-grid-cols-2 xl:fi-grid-cols-3 fi-gap-4">
        @foreach ($pages as $page)
            <x-filament::section>
                <x-slot name="heading">{{ $page['title'] }}</x-slot>
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-3 min-h-[3rem]">{{ $page['desc'] }}</p>
                <x-filament::button tag="a" :href="$page['url']" size="sm">{{ __('Open') }}</x-filament::button>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
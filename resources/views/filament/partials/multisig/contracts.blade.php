<x-filament::section class="mb-4" collapsible collapsed>
    <x-slot name="heading">{{ __('V3 contracts (BSC mainnet)') }}</x-slot>
    <x-slot name="description">{{ __('3-of-5 Multisig · TIMELOCK 0 · chain :id', ['id' => $chain_id ?? 56]) }}</x-slot>
    <dl class="grid gap-2 text-sm md:grid-cols-2">
        @foreach ([
            __('Multisig') => $multisig ?? '',
            __('RaceCoin') => $race_token ?? '',
            __('Swap controller') => $swap_controller ?? '',
            __('Internal swap') => $internal_swap ?? '',
            __('Income module') => $income_module ?? '',
            __('USDT') => $usdt ?? '',
        ] as $label => $addr)
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                <dd class="font-mono text-xs break-all select-all">{{ $addr !== '' ? $addr : '—' }}</dd>
            </div>
        @endforeach
    </dl>
</x-filament::section>
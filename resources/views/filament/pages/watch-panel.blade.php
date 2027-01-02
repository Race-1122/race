<x-filament-panels::page>
    @if ($is_watch_only ?? false)
        <x-filament::section icon="heroicon-o-eye" class="mb-6">
            <x-slot name="heading">{{ __('Watch mode') }}</x-slot>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ __('View-only. Browse all data; no edits, approvals, or Multisig actions.') }}
            </p>
        </x-filament::section>
    @endif

    <div class="fi-sc fi-grid lg:fi-grid-cols-3 xl:fi-grid-cols-5 fi-gap-4">
        @foreach ([
            ['label' => __('Members'), 'key' => 'users'],
            ['label' => __('Active packages'), 'key' => 'active_investments'],
            ['label' => __('On-chain stakes'), 'key' => 'engine_stakes'],
            ['label' => __('Withdrawals done'), 'key' => 'withdrawals_completed'],
            ['label' => __('Ledger rows'), 'key' => 'ledger_rows'],
        ] as $card)
            <x-filament::section>
                <x-slot name="heading">{{ $card['label'] }}</x-slot>
                <p class="text-2xl font-semibold">{{ number_format((int) ($stats[$card['key']] ?? 0)) }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section class="mt-6">
        <x-slot name="heading">{{ __('Income today (IST)') }}</x-slot>
        @if (($ledgerToday ?? collect())->isEmpty())
            <p class="text-sm text-gray-500">{{ __('No positive income ledger rows today.') }}</p>
        @else
            {{ $this->table }}
        @endif
    </x-filament::section>
</x-filament-panels::page>
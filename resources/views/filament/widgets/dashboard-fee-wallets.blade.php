<x-filament::section>
    <x-slot name="heading">{{ __('Fee wallets — live on-chain') }}</x-slot>
    <x-slot name="description">
        {{ __('SELL par 2% USDT fee recipient; RACE transfer par 4% (har wallet 1%). Dashboard open / Refresh par chain se padha gaya.') }}
        <span class="text-gray-500 dark:text-gray-400"> · {{ __('Fetched') }}: {{ $fetchedAt }}</span>
    </x-slot>

    <div class="flex flex-wrap gap-2 mb-4">
        <x-filament::button wire:click="$refresh" size="sm" color="gray" icon="heroicon-o-arrow-path">
            {{ __('Refresh on-chain') }}
        </x-filament::button>
        <x-filament::button tag="a" :href="$detailUrl" size="sm" color="gray" icon="heroicon-o-wallet">
            {{ __('Full RACE fee wallets page') }}
        </x-filament::button>
    </div>

    <h4 class="text-sm font-semibold mb-2">{{ __('Swap SELL — USDT fee (2%)') }}</h4>
    @if (! empty($sellUsdtFee['error']) && ! ($sellUsdtFee['ok'] ?? false))
        <p class="text-sm text-warning-600 dark:text-warning-400 mb-3">{{ $sellUsdtFee['error'] }}</p>
    @endif
    <div class="overflow-x-auto rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10 mb-6">
        <table class="w-full text-sm text-start divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 font-medium">{{ __('Source') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('Fee') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('Fee recipient') }}</th>
                    <th class="px-3 py-2 font-medium text-end">{{ __('USDT on-chain') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                @forelse ($sellUsdtFee['rows'] ?? [] as $row)
                    <tr wire:key="sell-fee-{{ $loop->index }}">
                        <td class="px-3 py-2">{{ $row['label'] }}</td>
                        <td class="px-3 py-2 text-xs">{{ $row['share'] }}</td>
                        <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">
                            @php($addr = $row['address'] ?? '')
                            @if ($addr !== '' && $addr !== '0x0000000000000000000000000000000000000000')
                                <a href="https://bscscan.com/address/{{ $addr }}" target="_blank" rel="noreferrer" class="text-primary-600 hover:underline dark:text-primary-400">{{ substr($addr, 0, 6) }}…{{ substr($addr, -4) }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-3 py-2 text-end font-semibold tabular-nums">
                            @if (($row['usdt'] ?? '—') !== '—')
                                ${{ $row['usdt'] }}
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-3 text-gray-500">—</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h4 class="text-sm font-semibold mb-1">{{ __('RACE transfer — 4% fee (4 wallets)') }}</h4>
    @if (($raceTransferFee['total_race'] ?? null) !== null)
        <p class="text-xs text-gray-600 dark:text-gray-400 mb-2">
            {{ __('Total in these 4 wallets') }}: <strong>{{ $raceTransferFee['total_race'] }} RACE</strong>
        </p>
    @endif
    @if (! empty($raceTransferFee['error']))
        <p class="text-sm text-warning-600 dark:text-warning-400 mb-3">{{ $raceTransferFee['error'] }}</p>
    @endif
    <div class="overflow-x-auto rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
        <table class="w-full text-sm text-start divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 font-medium">{{ __('Wallet') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('Share') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('Address') }}</th>
                    <th class="px-3 py-2 font-medium text-end">{{ __('RACE on-chain') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                @forelse ($raceTransferFee['recipients'] ?? [] as $row)
                    <tr wire:key="race-fee-{{ $row['key'] ?? $loop->index }}">
                        <td class="px-3 py-2">
                            <span class="font-medium">{{ $row['label'] }}</span>
                            <span class="block text-xs text-gray-500">{{ $row['role'] ?? '' }}</span>
                        </td>
                        <td class="px-3 py-2 text-xs">{{ $row['share'] ?? '' }}</td>
                        <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">
                            @php($addr = $row['address'] ?? '')
                            @if ($addr !== '' && $addr !== '0x0000000000000000000000000000000000000000')
                                <a href="https://bscscan.com/address/{{ $addr }}" target="_blank" rel="noreferrer" class="text-primary-600 hover:underline dark:text-primary-400">{{ substr($addr, 0, 6) }}…{{ substr($addr, -4) }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-3 py-2 text-end font-semibold tabular-nums">
                            {{ $row['balance'] !== null ? $row['balance'].' RACE' : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-3 text-gray-500">{{ __('Balances are not available yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament::section>
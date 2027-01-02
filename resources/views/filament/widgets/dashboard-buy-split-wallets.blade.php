<x-filament::section>
    <x-slot name="heading">{{ __('Swap USDT — liquidity, BUY split & fees (live on-chain)') }}</x-slot>
    <x-slot name="description">
        {{ __('BUY: 55% pool + 45% wallets; SELL: 2% USDT fee wallet. Har dashboard open par chain se padha gaya.') }}
        <span class="text-gray-500 dark:text-gray-400"> · {{ __('Fetched') }}: {{ $fetchedAt }}</span>
    </x-slot>

    <div class="flex flex-wrap gap-2 mb-4" wire:key="buy-split-actions">
        <x-filament::button wire:click="$refresh" size="sm" color="gray" icon="heroicon-o-arrow-path">
            {{ __('Refresh on-chain') }}
        </x-filament::button>
        <x-filament::button tag="a" :href="$configUrl" size="sm" color="gray" icon="heroicon-o-cog-6-tooth">
            {{ __('Multisig: BUY 55/45 wallets') }}
        </x-filament::button>
    </div>

    @if (! empty($buySplit['error']))
        <p class="text-sm text-warning-600 dark:text-warning-400 mb-3">{{ $buySplit['error'] }}</p>
    @endif
    @if (! empty($swapFees['error']) && ! ($swapFees['ok'] ?? false))
        <p class="text-sm text-warning-600 dark:text-warning-400 mb-3">{{ $swapFees['error'] }}</p>
    @endif

    <div class="overflow-x-auto rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
        <table class="w-full text-sm text-start divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 font-medium">{{ __('Wallet') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('Share / fee') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('Address') }}</th>
                    <th class="px-3 py-2 font-medium text-end">{{ __('USDT on-chain') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                @forelse ($buySplit['rows'] ?? [] as $row)
                    <tr wire:key="buy-split-row-{{ $loop->index }}">
                        <td class="px-3 py-2">{{ $row['label'] }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $row['share'] }}</td>
                        <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">
                            @php($addr = $row['address'] ?? '')
                            @if ($addr !== '' && $addr !== '0x0000000000000000000000000000000000000000')
                                <a
                                    href="https://bscscan.com/address/{{ $addr }}"
                                    target="_blank"
                                    rel="noreferrer"
                                    class="text-primary-600 hover:underline dark:text-primary-400"
                                >
                                    {{ substr($addr, 0, 6) }}…{{ substr($addr, -4) }}
                                </a>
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
                    <tr>
                        <td colspan="4" class="px-3 py-4 text-gray-500">{{ __('Balances are not available yet.') }}</td>
                    </tr>
                @endforelse

                @if (! empty($swapFees['rows']))
                    <tr class="bg-gray-50/80 dark:bg-white/5">
                        <td colspan="4" class="px-3 py-2 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-400">
                            {{ __('BUY / SELL fee wallets') }}
                        </td>
                    </tr>
                    @foreach ($swapFees['rows'] as $row)
                        <tr wire:key="swap-fee-row-{{ $loop->index }}">
                            <td class="px-3 py-2">{{ $row['label'] }}</td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $row['share'] }}</td>
                            <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">
                                @php($addr = $row['address'] ?? '')
                                @if ($addr !== '' && $addr !== '0x0000000000000000000000000000000000000000')
                                    <a
                                        href="https://bscscan.com/address/{{ $addr }}"
                                        target="_blank"
                                        rel="noreferrer"
                                        class="text-primary-600 hover:underline dark:text-primary-400"
                                    >
                                        {{ substr($addr, 0, 6) }}…{{ substr($addr, -4) }}
                                    </a>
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
                    @endforeach
                @endif
            </tbody>
        </table>
    </div>
</x-filament::section>
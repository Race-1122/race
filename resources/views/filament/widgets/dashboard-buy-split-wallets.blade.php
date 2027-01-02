<div class="rx-onchain-wallets">
    <div class="rx-dash-section rx-dash-section--flush">
        <div class="rx-dash-section__head">
            <h3 class="rx-dash-section__title">{{ __('Swap USDT — liquidity, BUY split & fees') }}</h3>
            <p class="rx-dash-section__desc">
                {{ __('Live on-chain USDT balances. BUY: 55% pool + 45% wallets; SELL: 2% fee wallet.') }}
                <span class="rx-onchain-wallets__fetched"> · {{ __('Fetched') }}: {{ $fetchedAt }}</span>
            </p>
        </div>

        <div class="rx-onchain-wallets__actions">
            <x-filament::button wire:click="$refresh" size="sm" color="gray" icon="heroicon-o-arrow-path">
                {{ __('Refresh on-chain') }}
            </x-filament::button>
            <x-filament::button tag="a" :href="$configUrl" size="sm" color="gray" icon="heroicon-o-cog-6-tooth">
                {{ __('Multisig: BUY 55/45') }}
            </x-filament::button>
        </div>

        @if (! empty($buySplit['error']))
            <p class="rx-onchain-wallets__alert">{{ $buySplit['error'] }}</p>
        @endif
        @if (! empty($swapFees['error']) && ! ($swapFees['ok'] ?? false))
            <p class="rx-onchain-wallets__alert">{{ $swapFees['error'] }}</p>
        @endif

        @php
            $fc = $feeCollected ?? ['ok' => false];
            $fcBuy = $fc['buy'] ?? ['total_usdt' => '0.00', 'today_usdt' => '0.00', 'count' => 0, 'today_count' => 0];
            $fcSell = $fc['sell'] ?? ['total_usdt' => '0.00', 'today_usdt' => '0.00', 'count' => 0, 'today_count' => 0];
            $sellWallet = $swapFees['sell_wallet'] ?? null;
            $platformWallet = $swapFees['platform_wallet'] ?? null;
        @endphp

        @if (is_array($sellWallet) && ($sellWallet['address'] ?? '') !== '')
            <div class="rx-onchain-sell-fee-banner">
                <div class="rx-onchain-sell-fee-banner__head">
                    <span class="rx-onchain-sell-fee-banner__title">{{ __('Swap SELL fee') }}</span>
                    <span class="rx-admin-badge rx-admin-badge--gold">2% USDT</span>
                </div>
                <p class="rx-onchain-sell-fee-banner__source">{{ __('Address from') }}: {{ $sellWallet['source'] ?? 'chain' }}</p>
                <a
                    href="https://bscscan.com/address/{{ $sellWallet['address'] }}"
                    target="_blank"
                    rel="noreferrer"
                    class="rx-onchain-sell-fee-banner__addr"
                >{{ $sellWallet['address'] }}</a>
                <div class="rx-onchain-sell-fee-banner__metrics">
                    <span>{{ __('USDT on-chain now') }}: <strong class="rx-onchain-balance">${{ $sellWallet['usdt'] ?? '—' }}</strong></span>
                    @if ($fc['ok'] ?? false)
                        <span>{{ __('Fee collected (records)') }}: <strong class="rx-onchain-collected">${{ $fcSell['total_usdt'] }}</strong></span>
                    @endif
                </div>
                @if (! empty($sellWallet['controller']) || ! empty($sellWallet['internal']))
                    <p class="rx-onchain-sell-fee-banner__contracts">
                        @if (! empty($sellWallet['controller']))
                            {{ __('SwapController feeRecipient') }}: <code>{{ $sellWallet['controller'] }}</code>
                        @endif
                        @if (! empty($sellWallet['internal']))
                            · {{ __('InternalSwap feeRecipient') }}: <code>{{ $sellWallet['internal'] }}</code>
                        @endif
                    </p>
                @endif
            </div>
        @endif

        @if (
            is_array($platformWallet)
            && ($platformWallet['address'] ?? '') !== ''
            && strtolower((string) ($platformWallet['address'] ?? '')) !== strtolower((string) ($sellWallet['address'] ?? ''))
        )
            <div class="rx-onchain-sell-fee-banner rx-onchain-sell-fee-banner--platform">
                <div class="rx-onchain-sell-fee-banner__head">
                    <span class="rx-onchain-sell-fee-banner__title">{{ $platformWallet['label'] ?? __('Platform fee wallet') }}</span>
                    <span class="rx-admin-badge rx-admin-badge--vip">0x9E6f</span>
                </div>
                <p class="rx-onchain-sell-fee-banner__source">{{ $platformWallet['note'] ?? '' }}</p>
                <a
                    href="https://bscscan.com/address/{{ $platformWallet['address'] }}"
                    target="_blank"
                    rel="noreferrer"
                    class="rx-onchain-sell-fee-banner__addr"
                >{{ $platformWallet['address'] }}</a>
                <div class="rx-onchain-sell-fee-banner__metrics">
                    <span>{{ __('USDT on-chain now') }}: <strong class="rx-onchain-balance">${{ $platformWallet['usdt'] ?? '—' }}</strong></span>
                </div>
            </div>
        @endif

        @if ($fc['ok'] ?? false)
            <div class="rx-onchain-fee-totals">
                <div class="rx-onchain-fee-totals__card">
                    <span class="rx-onchain-fee-totals__label">{{ __('BUY fee collected') }}</span>
                    <span class="rx-onchain-fee-totals__value">${{ $fcBuy['total_usdt'] }}</span>
                    <span class="rx-onchain-fee-totals__meta">
                        {{ __('Today') }} ${{ $fcBuy['today_usdt'] }}
                        · {{ number_format($fcBuy['count']) }} {{ __('swaps') }}
                    </span>
                </div>
                <div class="rx-onchain-fee-totals__card rx-onchain-fee-totals__card--sell">
                    <span class="rx-onchain-fee-totals__label">{{ __('SELL fee collected') }}</span>
                    <span class="rx-onchain-fee-totals__value">${{ $fcSell['total_usdt'] }}</span>
                    <span class="rx-onchain-fee-totals__meta">
                        {{ __('Today') }} ${{ $fcSell['today_usdt'] }}
                        · {{ number_format($fcSell['count']) }} {{ __('swaps') }}
                    </span>
                </div>
                <div class="rx-onchain-fee-totals__card rx-onchain-fee-totals__card--sum">
                    <span class="rx-onchain-fee-totals__label">{{ __('Total fees') }}</span>
                    <span class="rx-onchain-fee-totals__value">${{ $fc['combined_usdt'] ?? '0.00' }}</span>
                    <span class="rx-onchain-fee-totals__meta">{{ __('From confirmed swap records') }}</span>
                </div>
            </div>
        @elseif (! empty($fc['error']))
            <p class="rx-onchain-wallets__alert rx-onchain-wallets__alert--muted">{{ $fc['error'] }}</p>
        @endif

        <div class="rx-admin-table-panel">
            <div class="rx-admin-table-wrap">
                <table class="table rx-admin-table table-striped table-hover mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('Wallet') }}</th>
                            <th>{{ __('Share / fee') }}</th>
                            <th>{{ __('Address') }}</th>
                            <th class="text-end">{{ __('USDT on-chain') }}</th>
                            <th class="text-end">{{ __('Fee collected') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($buySplit['rows'] ?? [] as $row)
                            @php
                                $isPool = $loop->first;
                                $addr = $row['address'] ?? '';
                            @endphp
                            <tr wire:key="buy-split-row-{{ $loop->index }}" class="rx-admin-table__row">
                                <td>
                                    <span class="rx-onchain-wallet-name">{{ $row['label'] }}</span>
                                </td>
                                <td>
                                    <span @class([
                                        'rx-admin-badge',
                                        'rx-admin-badge--gold' => $isPool,
                                        'rx-admin-badge--share' => ! $isPool,
                                    ])>{{ $row['share'] }}</span>
                                </td>
                                <td>
                                    @if ($addr !== '' && $addr !== '0x0000000000000000000000000000000000000000')
                                        <a
                                            href="https://bscscan.com/address/{{ $addr }}"
                                            target="_blank"
                                            rel="noreferrer"
                                            class="rx-onchain-addr"
                                            title="{{ $addr }}"
                                        >{{ substr($addr, 0, 8) }}…{{ substr($addr, -6) }}</a>
                                    @else
                                        <span class="text-gray-500">—</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if (($row['usdt'] ?? '—') !== '—')
                                        <span class="rx-onchain-balance">${{ $row['usdt'] }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-end text-gray-500">—</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-gray-500">{{ __('Balances are not available yet.') }}</td>
                            </tr>
                        @endforelse

                        @if (! empty($swapFees['rows']))
                            <tr class="rx-onchain-subhead">
                                <td colspan="5">{{ __('BUY / SELL fees') }}</td>
                            </tr>
                            @foreach ($swapFees['rows'] as $row)
                                @php($addr = $row['address'] ?? '')
                                @php($isFeeWallet = str_contains((string) ($row['label'] ?? ''), 'SELL'))
                                @php($isBuyFeeRow = str_contains((string) ($row['label'] ?? ''), 'BUY fee'))
                                <tr
                                    wire:key="swap-fee-row-{{ $loop->index }}"
                                    @class(['rx-admin-table__row', 'rx-onchain-fee-row' => $isFeeWallet])
                                >
                                    <td><span class="rx-onchain-wallet-name">{{ $row['label'] }}</span></td>
                                    <td><span class="rx-admin-badge rx-admin-badge--muted">{{ $row['share'] }}</span></td>
                                    <td>
                                        @if ($addr !== '' && $addr !== '0x0000000000000000000000000000000000000000')
                                            <a
                                                href="https://bscscan.com/address/{{ $addr }}"
                                                target="_blank"
                                                rel="noreferrer"
                                                class="rx-onchain-addr rx-onchain-addr--fee rx-onchain-addr--full"
                                                title="{{ $addr }}"
                                            >{{ $addr }}</a>
                                        @elseif (! empty($row['address_hint']))
                                            <span class="rx-onchain-addr-hint">{{ $row['address_hint'] }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if (($row['usdt'] ?? '—') !== '—')
                                            <span class="rx-onchain-balance">${{ $row['usdt'] }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if (($fc['ok'] ?? false) && $isBuyFeeRow)
                                            <span class="rx-onchain-collected">${{ $fcBuy['total_usdt'] }}</span>
                                            <span class="rx-onchain-collected-sub">{{ __('today') }} ${{ $fcBuy['today_usdt'] }}</span>
                                        @elseif (($fc['ok'] ?? false) && $isFeeWallet)
                                            <span class="rx-onchain-collected">${{ $fcSell['total_usdt'] }}</span>
                                            <span class="rx-onchain-collected-sub">{{ __('today') }} ${{ $fcSell['today_usdt'] }}</span>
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
        </div>
    </div>
</div>
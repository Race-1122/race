@php
    $deposits = $dashboard['deposits'] ?? [];
    $withdrawals = $dashboard['withdrawals'] ?? [];
    $liquidity = $dashboard['liquidity'] ?? [];
    $livePrice = $dashboard['live_price'] ?? [];
    $priceLabel = ! empty($livePrice['price_usd'])
        ? '$'.number_format((float) $livePrice['price_usd'], 6, '.', ',')
        : '—';

    $cashFlow = [
        [
            'label' => __('Today deposit'),
            'value' => '$'.($deposits['today_amount'] ?? '0.00'),
            'sub' => number_format($deposits['today_count'] ?? 0).' '.__('txns'),
            'tone' => 'in',
        ],
        [
            'label' => __('Today withdraw'),
            'value' => '$'.($withdrawals['today_amount'] ?? '0.00'),
            'sub' => number_format($withdrawals['today_count'] ?? 0).' '.__('txns'),
            'tone' => 'out',
        ],
        [
            'label' => __('Total deposit'),
            'value' => '$'.($deposits['total_amount'] ?? '0.00'),
            'sub' => number_format($deposits['total_count'] ?? 0).' '.__('txns'),
            'tone' => 'in',
        ],
        [
            'label' => __('Total withdraw'),
            'value' => '$'.($withdrawals['total_amount'] ?? '0.00'),
            'sub' => number_format($withdrawals['total_count'] ?? 0).' '.__('txns'),
            'tone' => 'out',
        ],
        [
            'label' => __('Today swap USDT in'),
            'value' => '$'.($companySwap['buy_today'] ?? '0.00'),
            'sub' => __('Member buy — enters company'),
            'tone' => 'in',
        ],
        [
            'label' => __('Today swap USDT out'),
            'value' => '$'.($companySwap['sell_today'] ?? '0.00'),
            'sub' => __('Member sell — leaves company'),
            'tone' => 'out',
        ],
        [
            'label' => __('Today company net'),
            'value' => '$'.($companySwap['net_today'] ?? '0.00'),
            'sub' => number_format($companySwap['today_count'] ?? 0).' '.__('swaps'),
            'tone' => 'in',
        ],
        [
            'label' => __('Company swap net'),
            'value' => '$'.($companySwap['net_total'] ?? '0.00'),
            'sub' => number_format($companySwap['total_count'] ?? 0).' '.__('swaps'),
            'tone' => 'in',
        ],
    ];

    $companySwap = $dashboard['company_swap'] ?? [];
    $buySplit = $dashboard['buy_split'] ?? ['ok' => false, 'error' => null, 'rows' => []];

    $cards = [
        'users' => [
            'label' => __('Users'),
            'icon' => 'bs.people',
            'tone' => 'vip',
            'route' => 'platform.systems.users',
            'hint' => __('Registrations'),
        ],
        'ico_stakes' => [
            'label' => __('ICO stake'),
            'icon' => 'bs.stack',
            'tone' => 'ico',
            'route' => 'platform.data.blockchain-stakes',
            'hint' => __('Member IDs staked from ICO'),
        ],
        'investments' => [
            'label' => __('Investments'),
            'icon' => 'bs.cash-stack',
            'tone' => 'gold',
            'route' => 'platform.data.investments',
            'hint' => __('Growth plans'),
        ],
        'income_payouts' => [
            'label' => __('Income payouts'),
            'icon' => 'bs.graph-up-arrow',
            'tone' => 'income',
            'route' => 'platform.data.ledger-entries',
            'hint' => __('ROI & commissions'),
        ],
        'race_coin_swaps' => [
            'label' => __('Race Coin swaps'),
            'icon' => 'bs.arrow-left-right',
            'tone' => 'vip',
            'route' => 'platform.data.race-coin-swaps',
            'hint' => __('USDT → Race Coin'),
        ],
        'race_coin_supply' => [
            'label' => __('Race Coin supply'),
            'icon' => 'bs.cash-coin',
            'tone' => 'gold',
            'route' => 'platform.data.race-coin-swaps',
            'hint' => __('In member wallets'),
            'race_coin' => true,
        ],
    ];
@endphp

<section class="rx-dash" aria-label="{{ __('Admin overview') }}">
    <header class="rx-dash-hero">
        <div class="rx-dash-hero__brand">
            <img src="{{ asset('images/Race  Logo.png') }}" alt="" width="48" height="48" class="rx-dash-hero__logo">
            <div>
                <p class="rx-dash-hero__eyebrow">{{ config('app.name') }} · {{ __('Admin') }}</p>
                <h2 class="rx-dash-hero__title">{{ __('Platform overview') }}</h2>
                <p class="rx-dash-hero__meta">
                    {{ __('Cash flow · Swap liquidity · Live price') }} · {{ now()->timezone(config('income.claim.timezone', 'Asia/Kolkata'))->format('l, M j, Y') }}
                </p>
            </div>
        </div>
        <div class="rx-dash-hero__chips">
            <span class="rx-dash-chip rx-dash-chip--price" title="{{ __('InternalSwap live price') }}">
                <span class="rx-dash-chip__label">{{ __('RACE price') }}</span>
                <strong>{{ $priceLabel }}</strong>
                <span class="rx-dash-chip__unit">USDT</span>
            </span>
            <span class="rx-dash-chip rx-dash-chip--live">
                <span class="rx-dash-chip__dot"></span>{{ __('Live data') }}
            </span>
            <span class="rx-dash-chip">{{ __('Updated') }} {{ now()->timezone(config('income.claim.timezone', 'Asia/Kolkata'))->format('H:i') }} IST</span>
        </div>
    </header>

    {{-- Cash flow: today / total deposit & withdraw --}}
    <div class="rx-dash-section">
        <div class="rx-dash-section__head">
            <h3 class="rx-dash-section__title">{{ __('Cash flow') }}</h3>
            <p class="rx-dash-section__desc">{{ __('Today and lifetime wallet deposits / member withdrawals (USD).') }}</p>
        </div>
        <div class="rx-dash-cash">
            @foreach ($cashFlow as $item)
                <article class="rx-dash-cash__card rx-dash-cash__card--{{ $item['tone'] }}">
                    <p class="rx-dash-cash__label">{{ $item['label'] }}</p>
                    <p class="rx-dash-cash__value">{{ $item['value'] }}</p>
                    <p class="rx-dash-cash__sub">{{ $item['sub'] }}</p>
                </article>
            @endforeach
        </div>
    </div>

    {{-- Internal Swap / ICO-side liquidity pool --}}
    <div class="rx-dash-section">
        <div class="rx-dash-section__head">
            <h3 class="rx-dash-section__title">{{ __('Swap liquidity pool') }}</h3>
            <p class="rx-dash-section__desc">
                {{ __('InternalSwap vault — RACE & USDT reserves used for member BUY/SELL (ICO-era liquidity).') }}
            </p>
        </div>

        <div class="rx-dash-liq">
            <div class="rx-dash-liq__main">
                <div class="rx-dash-liq__cell">
                    <span class="rx-dash-liq__kicker">{{ __('RACE in pool') }}</span>
                    <span class="rx-dash-liq__num">{{ $liquidity['reserve_race'] ?? '—' }}</span>
                    <span class="rx-dash-liq__unit">RACE</span>
                </div>
                <div class="rx-dash-liq__divider" aria-hidden="true"></div>
                <div class="rx-dash-liq__cell">
                    <span class="rx-dash-liq__kicker">{{ __('USDT in pool') }}</span>
                    <span class="rx-dash-liq__num">{{ $liquidity['reserve_usdt'] ?? '—' }}</span>
                    <span class="rx-dash-liq__unit">USDT</span>
                </div>
                <div class="rx-dash-liq__divider" aria-hidden="true"></div>
                <div class="rx-dash-liq__cell">
                    <span class="rx-dash-liq__kicker">{{ __('Live price') }}</span>
                    <span class="rx-dash-liq__num rx-dash-liq__num--price">{{ $priceLabel }}</span>
                    <span class="rx-dash-liq__unit">USDT / 1 RACE</span>
                </div>
                <div class="rx-dash-liq__divider" aria-hidden="true"></div>
                <div class="rx-dash-liq__cell">
                    <span class="rx-dash-liq__kicker">{{ __('Est. TVL') }}</span>
                    <span class="rx-dash-liq__num">{{ isset($liquidity['tvl_usdt']) ? '$'.$liquidity['tvl_usdt'] : '—' }}</span>
                    <span class="rx-dash-liq__unit">USDT</span>
                </div>
            </div>
            <div class="rx-dash-liq__foot">
                @if (! empty($liquidity['ok']))
                    <span class="rx-dash-liq__status rx-dash-liq__status--ok">{{ __('On-chain synced') }}</span>
                @else
                    <span class="rx-dash-liq__status rx-dash-liq__status--warn">
                        {{ $liquidity['error'] ?? __('Liquidity data unavailable') }}
                    </span>
                @endif
                @if (! empty($liquidity['internal_swap']))
                    <code class="rx-dash-liq__addr" title="{{ $liquidity['internal_swap'] }}">
                        {{ Str::limit($liquidity['internal_swap'], 14, '…'.substr($liquidity['internal_swap'], -6)) }}
                    </code>
                @endif
                @if (Route::has('platform.data.add-liquidity'))
                    <a href="{{ route('platform.data.add-liquidity') }}" class="rx-dash-liq__link">
                        {{ __('Manage liquidity') }}
                        <x-orchid-icon path="bs.arrow-right" class="rx-dash-card__link-icon"/>
                    </a>
                @endif
            </div>
        </div>
    </div>

    <div class="rx-dash-section">
        <div class="rx-dash-section__head">
            <h3 class="rx-dash-section__title">{{ __('BUY split wallets') }}</h3>
            <p class="rx-dash-section__desc">{{ __('Live USDT sitting in the 55% liquidity pool and the four BUY wallets. Read from the chain when this page opens.') }}</p>
        </div>
        @if (! empty($buySplit['error']))
            <p class="text-muted">{{ $buySplit['error'] }}</p>
        @endif
        <div class="table-responsive rx-admin-table-wrap">
            <table class="table rx-admin-table table-sm mb-0">
                <thead>
                    <tr>
                        <th>{{ __('Wallet') }}</th>
                        <th>{{ __('Share') }}</th>
                        <th>{{ __('Address') }}</th>
                        <th class="text-end">{{ __('USDT now') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($buySplit['rows'] ?? [] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['share'] }}</td>
                            <td class="text-nowrap">
                                @if (! empty($row['address']) && $row['address'] !== '0x0000000000000000000000000000000000000000')
                                    <a href="https://bscscan.com/address/{{ $row['address'] }}" target="_blank" rel="noreferrer">{{ substr($row['address'], 0, 6) }}…{{ substr($row['address'], -4) }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-end">{{ $row['usdt'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">{{ __('Balances are not available yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rx-dash-section">
        <div class="rx-dash-section__head">
            <h3 class="rx-dash-section__title">{{ __('Other metrics') }}</h3>
            <p class="rx-dash-section__desc">{{ __('Amounts in USD unless noted. Demo ledger rows excluded.') }}</p>
        </div>

        <div class="rx-dash-grid">
            @foreach ($cards as $key => $meta)
                @php
                    $row = $dashboard[$key] ?? [];
                    $countOnly = ! empty($row['is_count_only']);
                    $isRaceCoin = ! empty($meta['race_coin']) || ! empty($row['is_race_coin']);
                    $todayVal = $countOnly
                        ? number_format($row['today_count'] ?? 0)
                        : ($isRaceCoin
                            ? ($row['today_amount'] ?? '0.0000 RC')
                            : '$'.($row['today_amount'] ?? '0.00'));
                    $totalVal = $countOnly
                        ? number_format($row['total_count'] ?? 0)
                        : ($isRaceCoin
                            ? ($row['total_amount'] ?? '0.0000 RC')
                            : '$'.($row['total_amount'] ?? '0.00'));
                @endphp
                <article class="rx-dash-card rx-dash-card--{{ $meta['tone'] }}">
                    <div class="rx-dash-card__glow" aria-hidden="true"></div>
                    <div class="rx-dash-card__top">
                        <div class="rx-dash-card__icon-wrap">
                            <x-orchid-icon :path="$meta['icon']" class="rx-dash-card__icon"/>
                        </div>
                        <div class="rx-dash-card__titles">
                            <h4 class="rx-dash-card__name">{{ $meta['label'] }}</h4>
                            <p class="rx-dash-card__hint">{{ $meta['hint'] }}</p>
                        </div>
                    </div>

                    <div class="rx-dash-card__metrics">
                        <div class="rx-dash-metric">
                            <span class="rx-dash-metric__pill">{{ __('Today') }}</span>
                            <span class="rx-dash-metric__value">{{ $todayVal }}</span>
                            <span class="rx-dash-metric__sub">
                                @if ($countOnly)
                                    {{ __('new members') }}
                                @else
                                    {{ number_format($row['today_count'] ?? 0) }} {{ __($row['count_label'] ?? 'txns') }}
                                @endif
                            </span>
                        </div>
                        <div class="rx-dash-metric rx-dash-metric--total">
                            <span class="rx-dash-metric__pill">{{ __('Total') }}</span>
                            <span class="rx-dash-metric__value">{{ $totalVal }}</span>
                            <span class="rx-dash-metric__sub">
                                @if ($countOnly)
                                    {{ __('all members') }}
                                @else
                                    {{ number_format($row['total_count'] ?? 0) }} {{ __($row['count_label'] ?? 'txns') }}
                                @endif
                            </span>
                        </div>
                    </div>

                    @if (Route::has($meta['route']))
                        <a href="{{ route($meta['route']) }}" class="rx-dash-card__link">
                            {{ __('View details') }}
                            <x-orchid-icon path="bs.arrow-right" class="rx-dash-card__link-icon"/>
                        </a>
                    @endif
                </article>
            @endforeach
        </div>
    </div>

    <div class="rx-dash-section rx-dash-section--links">
        <div class="rx-dash-section__head">
            <h3 class="rx-dash-section__title">{{ __('Quick access') }}</h3>
        </div>
        <div class="rx-dash-links">
            <a href="{{ route('platform.data.blockchain-overview') }}" class="rx-dash-link">
                <x-orchid-icon path="bs.graph-up"/><span>{{ __('Blockchain / ICO') }}</span>
            </a>
            <a href="{{ route('platform.data.blockchain-stakes') }}" class="rx-dash-link">
                <x-orchid-icon path="bs.stack"/><span>{{ __('On-chain stakes') }}</span>
            </a>
            <a href="{{ route('platform.data.contracts-watch') }}" class="rx-dash-link">
                <x-orchid-icon path="bs.eye"/><span>{{ __('Contracts') }}</span>
            </a>
            <a href="{{ route('platform.data.team') }}" class="rx-dash-link">
                <x-orchid-icon path="bs.diagram-3"/><span>{{ __('Team structure') }}</span>
            </a>
            <a href="{{ route('platform.data.treasury') }}" class="rx-dash-link">
                <x-orchid-icon path="bs.wallet2"/><span>{{ __('Treasury') }}</span>
            </a>
            <a href="{{ route('platform.data.race-coin-swaps') }}" class="rx-dash-link">
                <x-orchid-icon path="bs.arrow-left-right"/><span>{{ __('Race Coin swaps') }}</span>
            </a>
        </div>
    </div>
</section>

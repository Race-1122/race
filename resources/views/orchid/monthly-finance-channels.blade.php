@php
    $channels = is_array($report ?? null) ? ($report['channels'] ?? null) : null;
@endphp

@if (is_array($channels))
    <div class="mb-3">
        <h6 class="text-uppercase text-muted mb-2">{{ __('Deposit channels (same dates)') }}</h6>
        <div class="row g-2 small">
            <div class="col-md-6">
                <div class="border rounded p-2 h-100 bg-light">
                    <div class="fw-semibold mb-1">{{ __('ICO — on-chain buys') }}</div>
                    <div>
                        {{ $channels['ico_purchases']['count'] ?? 0 }} {{ __('buys') }}
                        · <strong>{{ number_format((float) ($channels['ico_purchases']['race'] ?? 0), 4) }}</strong> RACE
                        · <strong>${{ $channels['ico_purchases']['usdt'] ?? '0.00' }}</strong> USDT
                    </div>
                    <div class="text-muted">{{ __(':n members', ['n' => $channels['ico_purchases']['members'] ?? 0]) }}</div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="border rounded p-2 h-100">
                    <div class="fw-semibold mb-1">{{ __('ICO — stakes created') }}</div>
                    {{ $channels['ico_stakes']['count'] ?? 0 }} {{ __('stakes') }}
                    · <strong>{{ number_format((float) ($channels['ico_stakes']['race'] ?? 0), 4) }}</strong> RACE
                    · <strong>${{ $channels['ico_stakes']['usdt'] ?? '0.00' }}</strong> {{ __('fund USDT') }}
                    <div class="text-muted">{{ __(':n members', ['n' => $channels['ico_stakes']['members'] ?? 0]) }}</div>
                </div>
            </div>
            <div class="col-md-12">
                @php
                    $swap = is_array($swap_totals ?? null) ? $swap_totals : ($channels['wallet_race_stakes'] ?? []);
                    $swapFiltered = is_array($swap_totals ?? null) && trim((string) ($search ?? '')) !== '';
                @endphp
                <div class="border rounded p-2 border-info">
                    <div class="fw-semibold mb-1">{{ __('RACE swap / wallet — then stake') }}</div>
                    {{ $swap['count'] ?? 0 }} {{ __('stakes') }}
                    · <strong>{{ number_format((float) ($swap['race'] ?? 0), 4) }}</strong> RACE
                    · <strong>${{ $swap['usdt'] ?? '0.00' }}</strong> {{ __('fund USDT to system') }}
                    · {{ __(':n members', ['n' => $swap['members'] ?? 0]) }}
                    @if ($swapFiltered)
                        <div class="text-muted mt-1">{{ __('Totals for search + dates (swap stakes only).') }}</div>
                    @elseif (($stake_channel ?? 'all') === 'wallet_race')
                        <div class="text-muted mt-1">{{ __('List below shows only swap stakes in this period.') }}</div>
                    @endif
                </div>
            </div>
        </div>
        <p class="text-muted small mt-2 mb-0">
            {{ __('Stake fund USDT uses indexed participation principal when present. ICO buys and ICO stakes are separate rows (buy time vs stake time).') }}
        </p>
    </div>
@endif
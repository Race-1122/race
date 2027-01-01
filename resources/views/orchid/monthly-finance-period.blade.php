@php
    $report = is_array($report ?? null) ? $report : null;
    $error = is_array($report) ? ($report['error'] ?? null) : null;
    $withdrawLine = function (array $wd): string {
        return __(':count completed · $:gross requested · $:paid paid out', [
            'count' => $wd['completed_count'] ?? $wd['request_count'],
            'gross' => $wd['gross_usd'],
            'paid' => $wd['paid_net_usd'] ?? $wd['net_usd'],
        ]);
    };
@endphp

@if ($error)
    <div class="alert alert-danger mb-3">{{ $error }}</div>
@elseif ($report && isset($report['period'], $report['deposit']))
    <div class="mb-3">
        <h5 class="mb-2">{{ __('Period report') }}</h5>
        <p class="mb-0 fw-semibold">{{ $report['period']['label'] }}</p>
        <p class="mb-0 text-muted small">
            {{ __(':days calendar days · indexed on-chain stakes created in this window (all RACE stakes, ICO or Engine). Utility price is per row below.', ['days' => $report['period']['days_inclusive'] ?? '—']) }}
        </p>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100 border-primary">
                <div class="card-body">
                    <div class="text-muted small text-uppercase mb-1">{{ __('On-chain stakes (RACE Engine)') }}</div>
                    <div class="fs-5 fw-semibold">
                        {{ $report['deposit']['engine_stake_count'] }} {{ __('stakes') }}
                        · <strong>${{ $report['deposit']['engine_stake_usd'] }} USDT</strong>
                    </div>
                    <p class="mb-1 small">
                        {{ __('RACE staked') }}:
                        <strong>{{ number_format((float) ($report['deposit']['engine_stake_race'] ?? 0), 4) }}</strong>
                        · {{ __(':n members', ['n' => $report['deposit']['engine_stake_unique_users']]) }}
                    </p>
                    @if ((int) ($report['deposit']['investment_package_count'] ?? 0) > 0)
                        <p class="mb-0 small text-muted">
                            {{ __('Legacy off-chain packages in same dates') }}:
                            {{ $report['deposit']['investment_package_count'] }}
                            · ${{ $report['deposit']['investment_package_usd'] }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100 border-danger">
                <div class="card-body">
                    <div class="text-muted small text-uppercase mb-1">{{ __('Withdrawals (same period)') }}</div>
                    <div class="fs-5 fw-semibold">${{ $report['withdrawal']['paid_net_usd'] ?? $report['withdrawal']['net_usd'] }} USDT {{ __('paid out') }}</div>
                    <p class="mb-1 small">{{ $withdrawLine($report['withdrawal']) }}</p>
                    <p class="mb-0 small text-muted">
                        {{ __('Fees') }}:
                        {{ __('team') }} ${{ $report['withdrawal']['team_reward_usd'] ?? '0.00' }}
                        · {{ __('admin') }} ${{ $report['withdrawal']['admin_fee_usd'] ?? '0.00' }}
                        @if ((int) ($report['withdrawal']['pending_count'] ?? 0) > 0)
                            · {{ __('pending gross') }} ${{ $report['withdrawal']['pending_gross_usd'] }}
                        @endif
                    </p>
                </div>
            </div>
        </div>
    </div>
@endif
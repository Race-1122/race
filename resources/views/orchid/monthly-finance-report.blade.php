@php
    $depositLine = function (array $deposit): string {
        return __(':count stakes · $:usd USDT', [
            'count' => $deposit['total_stake_count'],
            'usd' => $deposit['total_stake_usd'],
        ]);
    };
    $withdrawLine = function (array $wd): string {
        return __(':count requests · $:gross gross · $:net net', [
            'count' => $wd['request_count'],
            'gross' => $wd['gross_usd'],
            'net' => $wd['net_usd'],
        ]);
    };
@endphp

@if (is_array($this_month ?? null) && isset($this_month['deposit']))
    <div class="mb-4">
        <h5 class="mb-2">{{ __('This month (automatic)') }} — {{ $this_month_label ?? '' }}</h5>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="card h-100 border-primary">
                    <div class="card-body">
                        <div class="text-muted small text-uppercase mb-1">{{ __('Deposit (new stakes)') }}</div>
                        <div class="fs-5 fw-semibold">${{ $this_month['deposit']['total_stake_usd'] }} USDT</div>
                        <p class="mb-0 small">{{ $depositLine($this_month['deposit']) }}</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100 border-danger">
                    <div class="card-body">
                        <div class="text-muted small text-uppercase mb-1">{{ __('Withdrawals') }}</div>
                        <div class="fs-5 fw-semibold">${{ $this_month['withdrawal']['net_usd'] }} USDT {{ __('net') }}</div>
                        <p class="mb-0 small">{{ $withdrawLine($this_month['withdrawal']) }}</p>
                    </div>
                </div>
            </div>
        </div>
        <p class="text-muted small mt-2 mb-0">
            {{ __('Calendar month in :tz. Deposit = indexed on-chain stakes plus legacy investment packages.', ['tz' => $this_month['period']['timezone'] ?? 'Asia/Kolkata']) }}
        </p>
    </div>
    <hr class="mb-4">
@endif

@php
    $report = is_array($report ?? null) ? $report : null;
    $error = is_array($report) ? ($report['error'] ?? null) : null;
@endphp

@if ($error)
    <div class="alert alert-danger mb-3">{{ $error }}</div>
@elseif ($report && isset($report['period']))
    <div class="mb-3">
        <h5 class="mb-2">{{ __('Selected period summary') }}</h5>
        <p class="mb-0 fw-semibold">{{ $report['period']['label'] }}</p>
        <p class="mb-0 text-muted small">
            {{ __(':days calendar days · totals below; stake rows list utility price at creation time.', ['days' => $report['period']['days_inclusive'] ?? '—']) }}
        </p>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="card h-100 border-primary">
                <div class="card-body">
                    <div class="text-muted small text-uppercase mb-1">{{ __('Deposit (stakes)') }}</div>
                    <div class="fs-5 fw-semibold">${{ $report['deposit']['total_stake_usd'] }} USDT</div>
                    <p class="mb-1 small">
                        {{ __('Engine stakes') }}:
                        {{ $report['deposit']['engine_stake_count'] }} · ${{ $report['deposit']['engine_stake_usd'] }}
                    </p>
                    <p class="mb-0 small text-muted">
                        {{ __('Packages') }}:
                        {{ $report['deposit']['investment_package_count'] }} · ${{ $report['deposit']['investment_package_usd'] }}
                    </p>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100 border-danger">
                <div class="card-body">
                    <div class="text-muted small text-uppercase mb-1">{{ __('Withdrawals') }}</div>
                    <div class="fs-5 fw-semibold">${{ $report['withdrawal']['net_usd'] }} USDT {{ __('net') }}</div>
                    <p class="mb-0 small">{{ $withdrawLine($report['withdrawal']) }}</p>
                </div>
            </div>
        </div>
    </div>
@else
    <p class="text-muted">{{ __('Use the form below to change the period. Default is the current month.') }}</p>
@endif
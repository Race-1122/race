@php
    $depositLine = function (array $deposit): string {
        return __(':count stakes · $:usd USDT', [
            'count' => $deposit['total_stake_count'],
            'usd' => $deposit['total_stake_usd'],
        ]);
    };
    $withdrawLine = function (array $wd): string {
        return __(':count paid · $:gross gross · $:paid paid', [
            'count' => $wd['completed_count'] ?? 0,
            'gross' => $wd['gross_usd'],
            'paid' => $wd['paid_net_usd'] ?? $wd['net_usd'],
        ]);
    };
@endphp

@if (is_array($this_month ?? null) && isset($this_month['deposit']))
    <div class="mb-2">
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
                        <div class="fs-5 fw-semibold">${{ $this_month['withdrawal']['paid_net_usd'] ?? $this_month['withdrawal']['net_usd'] }} USDT {{ __('paid out') }}</div>
                        <p class="mb-0 small">{{ $withdrawLine($this_month['withdrawal']) }}</p>
                    </div>
                </div>
            </div>
        </div>
        <p class="text-muted small mt-2 mb-0">
            {{ __('Current calendar month only (:tz). Historical ranges use the form below.', ['tz' => $this_month['period']['timezone'] ?? 'Asia/Kolkata']) }}
        </p>
    </div>
@endif
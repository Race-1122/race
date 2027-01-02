@php
    $fund = is_array($this_month ?? null) ? ($this_month['company_fund'] ?? null) : null;
    $wd = is_array($this_month ?? null) ? ($this_month['withdrawal'] ?? null) : null;
    $compound = is_array($this_month ?? null) ? ($this_month['compound'] ?? null) : null;
@endphp

@if ($fund && $wd)
    <div class="mb-2">
        <h5 class="mb-2">{{ __('This month (automatic)') }} — {{ $this_month_label ?? '' }}</h5>
        <div class="row g-2">
            <div class="col-md-4">
                <div class="card h-100 border-success">
                    <div class="card-body py-3">
                        <div class="small text-muted text-uppercase">{{ __('New fund IN') }}</div>
                        <div class="fs-5 fw-semibold text-success">${{ $fund['stake_fund_usd'] }}</div>
                        <div class="small">{{ $fund['stake_fund_rows'] }} {{ __('stakes') }} · {{ __('not compounds') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 border-danger">
                    <div class="card-body py-3">
                        <div class="small text-muted text-uppercase">{{ __('Fund OUT') }}</div>
                        <div class="fs-5 fw-semibold text-danger">${{ $wd['paid_net_usd'] }}</div>
                        <div class="small">{{ $wd['completed_count'] }} {{ __('withdrawals paid') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 border-info">
                    <div class="card-body py-3">
                        <div class="small text-muted text-uppercase">{{ __('Compounds') }}</div>
                        <div class="fs-5 fw-semibold">${{ $compound['usdt_usd'] ?? '0.00' }}</div>
                        <div class="small">{{ $compound['unique_members'] ?? 0 }} {{ __('members') }}</div>
                    </div>
                </div>
            </div>
        </div>
        <p class="text-muted small mt-2 mb-0">
            {{ __('Calendar month only. Use the form below for any date range and detailed lists.') }}
        </p>
    </div>
@endif
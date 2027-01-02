@php
    $report = is_array($report ?? null) ? $report : null;
    $error = is_array($report) ? ($report['error'] ?? null) : null;
    $fund = is_array($report) ? ($report['company_fund'] ?? null) : null;
    $wd = is_array($report) ? ($report['withdrawal'] ?? null) : null;
    $compound = is_array($report) ? ($report['compound'] ?? null) : null;
    $tab = in_array($report_tab ?? 'stakes', ['stakes', 'withdrawals', 'compounds', 'swaps', 'breakdown'], true)
        ? ($report_tab ?? 'stakes')
        : 'stakes';
    $q = array_filter(request()->except('tab'), static fn ($v) => $v !== null && $v !== '');
    $base = $report_route_base ?? \App\Filament\Pages\CompanyFundReport::getUrl();
    $link = static function (string $name) use ($q, $base): string {
        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query(array_merge($q, ['tab' => $name]));
    };
@endphp

@if ($error)
    <div class="alert alert-danger mb-3">{{ $error }}</div>
@elseif ($report && isset($report['period'], $fund, $wd))
    <div class="mb-3">
        <h5 class="mb-1">{{ __('Company fund report') }}</h5>
        <p class="mb-0 fw-semibold">{{ $report['period']['label'] }}</p>
        <p class="mb-0 text-muted small">
            {{ __('Partner fund IN = new on-chain stakes only (ICO + swap→stake). Compounds = internal income re-stake — not partner IN.') }}
        </p>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="card border-success h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('New fund IN (partner)') }}</div>
                    <div class="fs-4 fw-bold text-success">${{ $fund['stake_fund_usd'] }}</div>
                    <div class="small">
                        {{ $fund['stake_fund_rows'] }} {{ __('stakes') }}
                        · {{ $fund['stake_fund_members'] }} {{ __('members') }}
                    </div>
                    <div class="small text-muted mt-1">
                        ICO ${{ $fund['fund_in_ico_usdt'] ?? '0.00' }}
                        · {{ __('Swap→stake') }} ${{ $fund['fund_in_wallet_race_usdt'] ?? '0.00' }}
                        @if ((int) ($fund['swap_stake_with_prior_swap'] ?? 0) > 0)
                            · {{ $fund['swap_stake_with_prior_swap'] }} {{ __('with swap tx') }}
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-danger h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Fund OUT') }}</div>
                    <div class="fs-4 fw-bold text-danger">${{ $wd['paid_net_usd'] }}</div>
                    <div class="small">
                        {{ __('Gross') }} ${{ $wd['gross_usd'] }}
                        · {{ $wd['completed_count'] }} {{ __('paid') }}
                        @if (! empty($wd['list_reconciled']))
                            · <span class="text-success">{{ __('list OK') }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-secondary h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Compounds (not partner IN)') }}</div>
                    <div class="fs-4 fw-bold">${{ $compound['usdt_usd'] ?? '0.00' }}</div>
                    <div class="small">
                        {{ $compound['event_count'] ?? 0 }} {{ __('events') }}
                        · {{ $compound['unique_members'] ?? 0 }} {{ __('members') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="btn-group mb-3 flex-wrap" role="group">
        <a href="{{ $link('stakes') }}" class="btn btn-sm {{ $tab === 'stakes' ? 'btn-primary' : 'btn-outline-primary' }}">{{ __('Stakes') }}</a>
        <a href="{{ $link('swaps') }}" class="btn btn-sm {{ $tab === 'swaps' ? 'btn-primary' : 'btn-outline-primary' }}">{{ __('Swaps') }}</a>
        <a href="{{ $link('compounds') }}" class="btn btn-sm {{ $tab === 'compounds' ? 'btn-primary' : 'btn-outline-primary' }}">{{ __('Compounds') }}</a>
        <a href="{{ $link('withdrawals') }}" class="btn btn-sm {{ $tab === 'withdrawals' ? 'btn-primary' : 'btn-outline-primary' }}">{{ __('Withdrawals') }}</a>
        <a href="{{ $link('breakdown') }}" class="btn btn-sm {{ $tab === 'breakdown' ? 'btn-primary' : 'btn-outline-primary' }}">{{ __('ICO') }}</a>
    </div>
@endif
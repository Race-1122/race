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
    $link = static function (string $name) use ($q): string {
        return route('platform.data.monthly-report', array_merge($q, ['tab' => $name]));
    };
@endphp

@if ($error)
    <div class="alert alert-danger mb-3">{{ $error }}</div>
@elseif ($report && isset($report['period'], $fund, $wd))
    <div class="mb-3">
        <h5 class="mb-1">{{ __('Company fund report') }}</h5>
        <p class="mb-0 fw-semibold">{{ $report['period']['label'] }}</p>
        <p class="mb-0 text-muted small">
            {{ __('Fund IN = new USDT indexed on stake (participations). Compounds = members re-staked existing income (not new fund IN). Swaps = USDT before wallet stake.') }}
        </p>
        @if (isset($report['deposit']['new_member_fund_usd']))
            <p class="mb-0 text-muted small">
                {{ __('Members') }}:
                {{ __('new') }} ${{ $report['deposit']['new_member_fund_usd'] }}
                ({{ $report['deposit']['new_member_stake_count'] }} {{ __('stakes') }})
                · {{ __('returning') }} ${{ $report['deposit']['returning_member_fund_usd'] }}
                ({{ $report['deposit']['returning_member_stake_count'] }} {{ __('stakes') }})
            </p>
        @endif
    </div>

    <div class="row g-2 mb-3">
        <div class="col-md-3">
            <div class="card border-success h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Fund IN (stakes)') }}</div>
                    <div class="fs-5 fw-bold text-success">${{ $fund['stake_fund_usd'] }}</div>
                    <div class="small">
                        {{ $fund['stake_fund_rows'] }} {{ __('indexes') }}
                        · {{ $fund['stake_fund_members'] }} {{ __('members') }}
                    </div>
                    <div class="small text-muted mt-1">
                        ICO ${{ $fund['fund_in_ico_usdt'] ?? '0.00' }}
                        · {{ __('swap stake') }} ${{ $fund['fund_in_wallet_race_usdt'] ?? '0.00' }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-primary h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Swap USDT IN') }}</div>
                    <div class="fs-5 fw-bold">${{ $fund['ledger_swap_usd'] }}</div>
                    <div class="small">{{ $fund['ledger_swap_count'] }} {{ __('swaps') }}</div>
                    <a href="{{ $link('swaps') }}" class="small">{{ __('View swap list') }} →</a>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-info h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Compounds (re-stake)') }}</div>
                    <div class="fs-5 fw-bold">${{ $compound['usdt_usd'] ?? '0.00' }}</div>
                    <div class="small">
                        {{ $compound['event_count'] ?? 0 }} {{ __('events') }}
                        · {{ $compound['unique_members'] ?? 0 }} {{ __('members') }}
                    </div>
                    <a href="{{ $link('compounds') }}" class="small">{{ __('View compound list') }} →</a>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-danger h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Fund OUT') }}</div>
                    <div class="fs-5 fw-bold text-danger">${{ $wd['paid_net_usd'] }}</div>
                    <div class="small">
                        {{ __('gross') }} ${{ $wd['gross_usd'] }}
                        · {{ $wd['completed_count'] }} {{ __('paid') }}
                    </div>
                    <a href="{{ $link('withdrawals') }}" class="small">{{ __('View withdrawals') }} →</a>
                </div>
            </div>
        </div>
    </div>

    <div class="btn-group mb-3 flex-wrap" role="group">
        <a href="{{ $link('stakes') }}" class="btn btn-sm {{ $tab === 'stakes' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('Stakes') }}
        </a>
        <a href="{{ $link('swaps') }}" class="btn btn-sm {{ $tab === 'swaps' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('Swaps') }}
        </a>
        <a href="{{ $link('compounds') }}" class="btn btn-sm {{ $tab === 'compounds' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('Compounds') }}
        </a>
        <a href="{{ $link('withdrawals') }}" class="btn btn-sm {{ $tab === 'withdrawals' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('Withdrawals') }}
        </a>
        <a href="{{ $link('breakdown') }}" class="btn btn-sm {{ $tab === 'breakdown' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('ICO breakdown') }}
        </a>
    </div>

    <p class="text-muted small">
        {{ __('Do not add swap USDT + stake fund IN for the same member flow — swap is USDT to pool, stake index is when RACE is locked on Engine.') }}
    </p>
@endif
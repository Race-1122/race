@php
    $report = is_array($report ?? null) ? $report : null;
    $error = is_array($report) ? ($report['error'] ?? null) : null;
    $fund = is_array($report) ? ($report['company_fund'] ?? null) : null;
    $wd = is_array($report) ? ($report['withdrawal'] ?? null) : null;
    $compound = is_array($report) ? ($report['compound'] ?? null) : null;
    $tab = in_array($report_tab ?? 'stakes', ['stakes', 'withdrawals', 'breakdown'], true)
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
            {{ __(':days days (IST). Fund IN = indexed stake USDT in range. Fund OUT = completed withdrawals by paid date (updated_at).', ['days' => $report['period']['days_inclusive'] ?? '—']) }}
        </p>
        @if (isset($report['deposit']['new_member_fund_usd']))
            <p class="mb-0 text-muted small">
                {{ __('Fund IN members') }}:
                {{ __('new signups') }} ${{ $report['deposit']['new_member_fund_usd'] }}
                ({{ $report['deposit']['new_member_stake_count'] }} {{ __('stakes') }},
                {{ $report['deposit']['new_member_count'] }} {{ __('members') }})
                · {{ __('returning') }} ${{ $report['deposit']['returning_member_fund_usd'] }}
                ({{ $report['deposit']['returning_member_stake_count'] }} {{ __('stakes') }},
                {{ $report['deposit']['returning_member_count'] }} {{ __('members') }})
            </p>
        @endif
    </div>

    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="card border-success h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Fund IN (stakes)') }}</div>
                    <div class="fs-4 fw-bold text-success">${{ $fund['stake_fund_usd'] }}</div>
                    <div class="small">
                        {{ $fund['stake_fund_rows'] }} {{ __('indexed stakes') }}
                        · {{ __(':n members', ['n' => $fund['stake_fund_members']]) }}
                    </div>
                    <div class="small text-muted mt-1">
                        {{ __('Ledger check (ico_stake)') }}: ${{ $fund['ledger_stake_usd'] }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-danger h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Fund OUT (withdrawals)') }}</div>
                    <div class="fs-4 fw-bold text-danger">${{ $wd['paid_net_usd'] }}</div>
                    <div class="small">
                        {{ __('gross') }} ${{ $wd['gross_usd'] }}
                        · {{ $wd['completed_count'] }} {{ __('paid') }}
                    </div>
                    <div class="small text-muted mt-1">
                        {{ __('Fees') }}: {{ __('team') }} ${{ $wd['team_reward_usd'] }}
                        · {{ __('admin') }} ${{ $wd['admin_fee_usd'] }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-info h-100">
                <div class="card-body py-3">
                    <div class="small text-uppercase text-muted">{{ __('Compounds (income → stake)') }}</div>
                    <div class="fs-4 fw-bold">${{ $compound['usdt_usd'] ?? '0.00' }}</div>
                    <div class="small">
                        {{ $compound['event_count'] ?? 0 }} {{ __('events') }}
                        · {{ __(':n members', ['n' => $compound['unique_members'] ?? 0]) }}
                    </div>
                    <div class="small text-muted mt-1">
                        {{ __('RACE swap USDT') }}: ${{ $fund['ledger_swap_usd'] }}
                        ({{ $fund['ledger_swap_count'] }} {{ __('swaps') }})
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="btn-group mb-3" role="group">
        <a href="{{ $link('stakes') }}" class="btn btn-sm {{ $tab === 'stakes' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('Stakes list') }}
        </a>
        <a href="{{ $link('withdrawals') }}" class="btn btn-sm {{ $tab === 'withdrawals' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('Withdrawals list') }}
        </a>
        <a href="{{ $link('breakdown') }}" class="btn btn-sm {{ $tab === 'breakdown' ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ __('ICO / swap breakdown') }}
        </a>
    </div>

    <p class="text-muted small">
        {{ __('Swap USDT is separate from stake fund — members swap first, then stake. Do not add both for the same flow.') }}
    </p>
@endif
@php
    $report = is_array($report ?? null) ? $report : null;
    $error = is_array($report) ? ($report['error'] ?? null) : null;
@endphp

@if ($error)
    <div class="alert alert-danger mb-3">{{ $error }}</div>
@elseif ($report && isset($report['period']))
    <div class="mb-3">
        <h5 class="mb-2">{{ __('Report period') }}</h5>
        <p class="mb-0 fw-semibold">{{ $report['period']['label'] }}</p>
        <p class="mb-0 text-muted small">
            {{ __(':days calendar days in this report.', ['days' => $report['period']['days_inclusive'] ?? '—']) }}
        </p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card h-100 border-primary">
                <div class="card-header bg-primary text-white">
                    <strong>{{ __('Company deposit (new stakes)') }}</strong>
                </div>
                <div class="card-body">
                    <p class="mb-1">
                        {{ __('Engine stakes') }}:
                        <strong>{{ $report['deposit']['engine_stake_count'] }}</strong>
                        · ${{ $report['deposit']['engine_stake_usd'] }}
                        · {{ __(':n members', ['n' => $report['deposit']['engine_stake_unique_users']]) }}
                    </p>
                    <p class="mb-1">
                        {{ __('Investment packages') }}:
                        <strong>{{ $report['deposit']['investment_package_count'] }}</strong>
                        · ${{ $report['deposit']['investment_package_usd'] }}
                        · {{ __(':n members', ['n' => $report['deposit']['investment_package_unique_users']]) }}
                    </p>
                    <hr class="my-2">
                    <p class="mb-0 fs-5">
                        {{ __('Total new stakes') }}:
                        <strong>{{ $report['deposit']['total_stake_count'] }}</strong>
                        · <strong>${{ $report['deposit']['total_stake_usd'] }} USDT</strong>
                    </p>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100 border-danger">
                <div class="card-header bg-danger text-white">
                    <strong>{{ __('Withdrawals (income payout)') }}</strong>
                </div>
                <div class="card-body">
                    <p class="mb-1">
                        {{ __('Requests') }}:
                        <strong>{{ $report['withdrawal']['request_count'] }}</strong>
                        · {{ __(':n members', ['n' => $report['withdrawal']['unique_members']]) }}
                    </p>
                    <p class="mb-1">
                        {{ __('Gross USDT') }}: <strong>${{ $report['withdrawal']['gross_usd'] }}</strong>
                        · {{ __('Net USDT') }}: <strong>${{ $report['withdrawal']['net_usd'] }}</strong>
                    </p>
                    <p class="mb-0 text-muted small">
                        {{ __('Completed') }}: {{ $report['withdrawal']['completed_count'] }}
                        (${{ $report['withdrawal']['completed_gross_usd'] }} gross)
                        · {{ __('Pending') }}: {{ $report['withdrawal']['pending_count'] }}
                        · {{ __('Rejected') }}: {{ $report['withdrawal']['rejected_count'] }}
                    </p>
                </div>
            </div>
        </div>
    </div>
@else
    <p class="text-muted">{{ __('Choose start and end dates, then tap Run report. Any length works — not limited to one month.') }}</p>
@endif
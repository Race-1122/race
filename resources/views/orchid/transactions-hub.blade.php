<div class="row mb-3">
    <div class="col-lg-4 col-md-6 mb-3">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-2">{{ __('Withdrawals requested today') }} · {{ $day_label }}</h6>
            <p class="mb-1"><strong>{{ __('Count') }}:</strong> {{ $withdraw_today['count'] }}</p>
            <p class="mb-1"><strong>{{ __('Gross') }}:</strong> ${{ $withdraw_today['gross_usd'] }}</p>
            <p class="mb-0"><strong>{{ __('Paid net (completed)') }}:</strong> ${{ $withdraw_today_paid['paid_net_usd'] }}</p>
        </div>
    </div>
    <div class="col-lg-4 col-md-6 mb-3">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-2">{{ __('All withdrawals') }}</h6>
            <p class="mb-1"><strong>{{ __('Count') }}:</strong> {{ $withdraw_total['count'] }}</p>
            <p class="mb-1"><strong>{{ __('Gross') }}:</strong> ${{ $withdraw_total['gross_usd'] }}</p>
            <p class="mb-0"><strong>{{ __('Paid net (completed)') }}:</strong> ${{ $withdraw_total['paid_net_usd'] }}</p>
        </div>
    </div>
    <div class="col-lg-4 col-md-6 mb-3">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-2">{{ __('Ledger entries') }}</h6>
            <p class="mb-1"><strong>{{ __('Today') }}:</strong> {{ $ledger_today }}</p>
            <p class="mb-0"><strong>{{ __('Total') }}:</strong> {{ $ledger_total }}</p>
        </div>
    </div>
</div>

@include('orchid.partials.admin-hub-pages', ['pages' => $pages])
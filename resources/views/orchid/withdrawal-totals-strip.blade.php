<div class="row mb-3">
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('Today') }} · {{ $today_label }}</h6>
            <p class="mb-1"><strong>{{ __('Requests') }}:</strong> {{ $withdraw_today['count'] }} · ${{ $withdraw_today['gross_usd'] }} gross</p>
            <p class="mb-0"><strong>{{ __('Paid net') }}:</strong> ${{ $withdraw_today_paid['paid_net_usd'] }}</p>
        </div>
    </div>
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('All time') }}</h6>
            <p class="mb-1"><strong>{{ __('Requests') }}:</strong> {{ $withdraw_total['count'] }} · ${{ $withdraw_total['gross_usd'] }} gross</p>
            <p class="mb-0"><strong>{{ __('Paid net') }}:</strong> ${{ $withdraw_total['paid_net_usd'] }}</p>
        </div>
    </div>
</div>
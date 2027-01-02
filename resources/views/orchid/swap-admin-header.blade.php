<div class="row mb-3">
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('Today') }} · {{ $swap_today_label }}</h6>
            <p class="mb-1"><strong>{{ __('Swaps') }}:</strong> {{ $swap_today_count }}</p>
            <p class="mb-0"><strong>{{ __('BUY / SELL') }}:</strong> ${{ $swap_company_buy }} / ${{ $swap_company_sell }}</p>
        </div>
    </div>
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('All time') }}</h6>
            <p class="mb-1"><strong>{{ __('Swaps') }}:</strong> {{ $swap_total_count }}</p>
            <p class="mb-0"><strong>{{ __('BUY / SELL') }}:</strong> ${{ $swap_total_buy }} / ${{ $swap_total_sell }}</p>
        </div>
    </div>
</div>

@include('orchid.partials.admin-hub-contracts', ['contracts' => $contracts, 'contracts_title' => __('Swap contracts & addresses')])
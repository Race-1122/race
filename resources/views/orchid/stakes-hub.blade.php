<div class="row mb-3">
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('New stakes today') }} · {{ $day_label }}</h6>
            <p class="mb-1"><strong>{{ __('Count') }}:</strong> {{ $stakes_today['count'] }}</p>
            <p class="mb-0"><strong>{{ __('Principal') }}:</strong> ${{ $stakes_today['principal_usdt'] }}</p>
        </div>
    </div>
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('All indexed stakes') }}</h6>
            <p class="mb-1"><strong>{{ __('Count') }}:</strong> {{ $stakes_total['count'] }}</p>
            <p class="mb-0"><strong>{{ __('Principal') }}:</strong> ${{ $stakes_total['principal_usdt'] }}</p>
        </div>
    </div>
</div>

<p class="small text-muted mb-2">
    {{ __('List below') }}:
    <strong>{{ $scope === 'today' ? __('Today only') : __('All') }}</strong>
</p>

@include('orchid.partials.admin-hub-contracts', ['contracts' => $contracts, 'contracts_title' => __('Stake contracts')])

@include('orchid.partials.admin-hub-pages', ['pages' => $pages ?? []])
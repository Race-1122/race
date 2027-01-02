<div class="row mb-3">
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('Today') }} · {{ $day_label }}</h6>
            <p class="mb-1"><strong>{{ __('Swaps') }}:</strong> {{ $swap_today['count'] }}</p>
            <p class="mb-1"><strong>{{ __('BUY in') }}:</strong> ${{ $swap_today['buy_usdt'] }}</p>
            <p class="mb-0"><strong>{{ __('SELL out') }}:</strong> ${{ $swap_today['sell_usdt'] }}</p>
        </div>
    </div>
    <div class="col-md-6">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h6 class="text-muted mb-1">{{ __('All time') }}</h6>
            <p class="mb-1"><strong>{{ __('Swaps') }}:</strong> {{ $swap_total['count'] }}</p>
            <p class="mb-1"><strong>{{ __('BUY in') }}:</strong> ${{ $swap_total['buy_usdt'] }}</p>
            <p class="mb-0"><strong>{{ __('SELL out') }}:</strong> ${{ $swap_total['sell_usdt'] }}</p>
        </div>
    </div>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live wiring') }}</h5>
    <p class="small mb-1"><strong>Multisig:</strong> <code class="user-select-all">{{ $multisig ?: '—' }}</code></p>
    <p class="small mb-1"><strong>Controller:</strong> <code class="user-select-all">{{ $swap_controller ?: '—' }}</code></p>
    <p class="small mb-0"><strong>InternalSwap:</strong> <code class="user-select-all">{{ $internal_swap ?: '—' }}</code></p>
</div>

@include('orchid.partials.admin-hub-contracts', ['contracts' => $contracts])

@include('orchid.partials.admin-hub-pages', ['pages' => $pages])
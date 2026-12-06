@php $live = $live ?? []; @endphp

<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route($back_route ?? 'platform.data.multisig-hub') }}">← {{ __('Control Center') }}</a>
</div>

<div class="alert alert-info">
    <strong>{{ __('Naya design') }}:</strong>
    {{ __('A redeployed InternalSwap does not need an admin price — the trade price is pool USDT ÷ RACE. This page is only an emergency / empty-pool fallback.') }}
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live vault (Multisig set still works on the current contract)') }}</h5>
    <p class="small mb-2">
        {{ __('The current live InternalSwap has no auto USDT÷RACE. Set the rate here with the Multisig until the new code is deployed.') }}
    </p>
    <p class="small mb-1"><strong>{{ __('On-chain price ab') }}:</strong> {{ $live['price'] ?? '—' }} USDT / RACE</p>
    <p class="small mb-1"><strong>{{ __('Pool') }}:</strong> {{ $live['reserve_race'] ?? '—' }} RACE + {{ $live['reserve_usdt'] ?? '—' }} USDT</p>
    <p class="small mb-0">
        <strong>{{ __('LP ratio (USDT÷RACE)') }}:</strong>
        {{ $live['suggested'] ?? '—' }}
        @if (!empty($live['suggested']))
            — {{ __('this is the natural value to set (e.g. 10÷25 = 0.4)') }}
        @endif
    </p>
    @if (!empty($live['error']))
        <p class="small text-danger mt-2 mb-0">{{ $live['error'] }}</p>
    @endif
</div>

<div class="alert alert-success">
    <strong>{{ __('Easy') }}:</strong>
    {{ __('Press “Use LP ratio” above → then Multisig Submit → Confirm → Execute below. The user panel will then show the new price.') }}
</div>

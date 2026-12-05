@php $live = $live ?? []; @endphp

<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route($back_route ?? 'platform.data.multisig-hub') }}">← {{ __('Control Center') }}</a>
</div>

<div class="alert alert-info">
    <strong>{{ __('Naya design') }}:</strong>
    {{ __('Redeployed InternalSwap pe admin price set zaroori nahi — trade price auto = pool USDT ÷ RACE. Yeh page sirf emergency / empty-pool fallback hai.') }}
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live vault (purana contract pe Multisig set abhi bhi kaam karta hai)') }}</h5>
    <p class="small mb-2">
        {{ __('Purane live InternalSwap me auto USDT÷RACE nahi hai. Naya code deploy hone tak yahan Multisig se rate set karo.') }}
    </p>
    <p class="small mb-1"><strong>{{ __('On-chain price ab') }}:</strong> {{ $live['price'] ?? '—' }} USDT / RACE</p>
    <p class="small mb-1"><strong>{{ __('Pool') }}:</strong> {{ $live['reserve_race'] ?? '—' }} RACE + {{ $live['reserve_usdt'] ?? '—' }} USDT</p>
    <p class="small mb-0">
        <strong>{{ __('LP ratio (USDT÷RACE)') }}:</strong>
        {{ $live['suggested'] ?? '—' }}
        @if (!empty($live['suggested']))
            — {{ __('yahi set karna natural hai (e.g. 10÷25 = 0.4)') }}
        @endif
    </p>
    @if (!empty($live['error']))
        <p class="small text-danger mt-2 mb-0">{{ $live['error'] }}</p>
    @endif
</div>

<div class="alert alert-success">
    <strong>{{ __('Easy') }}:</strong>
    {{ __('Upar “Use LP ratio” dabao → neeche Multisig Submit → Confirm → Execute. Phir user panel naya price dikhayega.') }}
</div>

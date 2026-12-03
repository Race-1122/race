@php $live = $live ?? []; @endphp

<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route($back_route ?? 'platform.data.multisig-hub') }}">← {{ __('Control Center') }}</a>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Kyun 0.05 dikh raha hai?') }}</h5>
    <p class="small mb-2">
        {{ __('User panel on-chain InternalSwap.priceUsdtPerRace padhta hai. Deploy pe 0.05 set tha. LP add karne se rate auto change nahi hota.') }}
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

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Multisig V3 Control Center') }}</h5>
    <p class="small mb-1"><strong>Multisig:</strong> <code class="user-select-all">{{ $multisig }}</code> · 3-of-5 · TIMELOCK=0</p>
    <p class="small mb-1"><strong>RaceCoin:</strong> <code class="user-select-all">{{ $race_token ?: '—' }}</code></p>
    <p class="small mb-1"><strong>Controller:</strong> <code class="user-select-all">{{ $swap_controller ?: '—' }}</code></p>
    <p class="small mb-1"><strong>InternalSwap:</strong> <code class="user-select-all">{{ $internal_swap ?: '—' }}</code></p>
    <p class="small mb-0"><strong>IncomeModule:</strong> <code class="user-select-all">{{ $income_module ?: '—' }}</code></p>
</div>

<div class="row">
@foreach ($pages as $page)
    <div class="col-md-6 mb-3">
        <div class="bg-white rounded shadow-sm p-4 h-100">
            <h5 class="mb-2">{{ $page['title'] }}</h5>
            <p class="small text-muted mb-3">{{ $page['desc'] }}</p>
            <a class="btn btn-primary btn-sm" href="{{ route($page['route']) }}">{{ __('Open') }}</a>
        </div>
    </div>
@endforeach
</div>

<div class="alert alert-info small mb-0">
    {{ __('Each page has Multisig Approve buttons: Submit → Confirm → Execute. The website does not move funds from the Multisig — it only provides calldata and wallet buttons.') }}
</div>

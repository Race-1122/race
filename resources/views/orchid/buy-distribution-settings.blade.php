@php
    $controller = $swap_controller ?? '';
    $ms = $multisig_contract ?? '';
@endphp

<div class="bg-white rounded shadow-sm p-4 mb-3 border border-success">
    <h5 class="mb-2">{{ __('Easy setup (use this)') }}</h5>
    <p class="small mb-2">
        {{ __('4 wallets set + Multisig Submit/Confirm/Execute + START/PAUSE — ek hi page:') }}
    </p>
    <a class="btn btn-success" href="{{ \App\Filament\Pages\Multisig\MultisigBuyDistributionPage::getUrl() }}">
        {{ __('Open BUY 55/45 wallets') }}
    </a>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('On-chain targets') }}</h5>
    <p class="small mb-1"><strong>RaceSwapController:</strong> <code class="user-select-all">{{ $controller ?: '— set RACE_SWAP_CONTROLLER' }}</code></p>
    <p class="small mb-1"><strong>Multisig:</strong> <code class="user-select-all">{{ $ms ?: '— set multisig in config' }}</code></p>
    <p class="small mb-0 text-muted">{{ $note ?? '' }}</p>
</div>

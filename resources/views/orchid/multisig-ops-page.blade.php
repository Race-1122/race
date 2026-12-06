@php
    $pageTitle = $page_title ?? __('Multisig ops');
    $pageNote = $page_note ?? '';
    $backRoute = $back_route ?? 'platform.data.multisig-hub';
@endphp

<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route($backRoute) }}">← {{ __('Control Center') }}</a>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ $pageTitle }}</h5>
    @if ($pageNote !== '')
        <p class="small text-muted mb-2">{{ $pageNote }}</p>
    @endif
    <p class="small mb-0 text-primary fw-bold">
        {{ __('The yellow highlighted button below is the one to click now. The guide updates after every click.') }}
    </p>
</div>

@include('orchid.partials.multisig-approve-list', [
    'ops' => $ops ?? [],
    'multisig' => $multisig ?? '',
    'signers' => $signers ?? [],
    'chain_id' => $chain_id ?? 56,
    'storage_prefix' => $storage_prefix ?? 'race.ms.ops',
])

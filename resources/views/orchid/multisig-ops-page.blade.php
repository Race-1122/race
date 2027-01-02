@php
    $pageTitle = $page_title ?? __('Multisig ops');
    $pageNote = $page_note ?? '';
    $hub = \App\Filament\Pages\MultisigControlCenter::getUrl();
    $backHref = $back_url ?? $hub;
@endphp

@if (empty($hide_multisig_back))
<div class="mb-3">
    <x-filament::button tag="a" :href="$backHref" color="gray" size="sm">← {{ __('Control Center') }}</x-filament::button>
</div>
@endif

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

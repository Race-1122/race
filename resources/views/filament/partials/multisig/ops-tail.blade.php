@include('filament.partials.multisig.contracts', get_defined_vars())
@include('filament.partials.multisig.howto', get_defined_vars())

<p class="text-sm text-gray-500 dark:text-gray-400 mb-3" id="ms-ops-status"></p>

@include('orchid.partials.multisig-approve-list', [
    'ops' => $ops ?? [],
    'multisig' => $multisig ?? '',
    'signers' => $signers ?? [],
    'chain_id' => $chain_id ?? 56,
    'storage_prefix' => $storage_prefix ?? 'race.ms.ops',
])
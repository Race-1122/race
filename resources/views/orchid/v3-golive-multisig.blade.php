@php
    $steps = $steps ?? [];
    $live = $live ?? [];
    $signers = $signers ?? [];
    $ops = array_map(static function (array $step): array {
        return [
            'id' => $step['id'],
            'title' => $step['title'],
            'hint' => $step['hint'] ?? '',
            'target' => $step['target'],
            'calldata' => $step['calldata'],
            'value' => '0',
        ];
    }, $steps);
@endphp

<div class="mb-3">
    <x-filament::button tag="a" :href="$back_url ?? \App\Filament\Pages\MultisigControlCenter::getUrl()" color="gray" size="sm">← {{ __('Control Center') }}</x-filament::button>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('V3 contracts (user + admin already pointed here)') }}</h5>
    <p class="mb-1 small"><strong>Multisig V3:</strong> <code class="user-select-all">{{ $multisig }}</code></p>
    <p class="mb-1 small"><strong>RaceCoin:</strong> <code class="user-select-all">{{ $race_token }}</code></p>
    <p class="mb-1 small"><strong>SwapController:</strong> <code class="user-select-all">{{ $swap_controller }}</code></p>
    <p class="mb-1 small"><strong>InternalSwap:</strong> <code class="user-select-all">{{ $internal_swap }}</code></p>
    <p class="mb-1 small"><strong>IncomeModule:</strong> <code class="user-select-all">{{ $income_module }}</code></p>
    <p class="mb-1 small"><strong>Poster EOA:</strong> <code class="user-select-all">{{ $poster ?: '— set RACE_INCOME_MINTER_ADDRESS' }}</code></p>
    <p class="mb-0 small text-muted">{{ __('Old coins / old balances are not migrated here — only the new stack is wired.') }}</p>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live check') }}</h5>
    <p class="mb-1 small"><strong>incomeModule wired:</strong>
        @if ($live['income_module_wired'] === true) <span class="text-success">yes</span>
        @elseif ($live['income_module_wired'] === false) <span class="text-danger">no</span>
        @else — @endif
    </p>
    <p class="mb-1 small"><strong>tradeGateway:</strong> <code>{{ $live['trade_gateway'] ?? '—' }}</code></p>
    <p class="mb-1 small"><strong>internal executor:</strong> <code>{{ $live['executor'] ?? '—' }}</code></p>
    <p class="mb-1 small"><strong>isPoster:</strong>
        @if ($live['is_poster'] === true) <span class="text-success">true</span>
        @elseif ($live['is_poster'] === false) <span class="text-danger">false</span>
        @else — @endif
    </p>
    <p class="mb-0 small"><strong>mint-on-withdraw env:</strong>
        @if (!empty($mint_on_withdraw)) <span class="text-success">ON</span> @else <span class="text-warning">OFF</span> @endif
    </p>
    @if (!empty($live['error']))
        <p class="small text-danger mt-2 mb-0">{{ $live['error'] }}</p>
    @endif
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Why Execute was not running') }}</h5>
    <ul class="small mb-0">
        <li>{{ __('3 DIFFERENT Multisig wallets must Confirm on-chain — Execute reverts with 1 or 2 (need 3).') }}</li>
        <li>{{ __('Submit only once per step. Then Find Op / Confirm on the same Op id.') }}</li>
        <li>{{ __('The yellow button below is the one to press now. Use chain sync / Find Op.') }}</li>
    </ul>
</div>

@include('orchid.partials.multisig-approve-list', [
    'ops' => $ops,
    'multisig' => $multisig ?? '',
    'signers' => $signers,
    'chain_id' => $chain_id ?? 56,
    'storage_prefix' => 'race.v3.golive',
])

<div class="mb-4">
    <a class="btn btn-outline-primary" href="{{ url()->current() }}">{{ __('Refresh status') }}</a>
</div>

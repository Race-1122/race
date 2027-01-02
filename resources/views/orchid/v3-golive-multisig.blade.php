@php
    $steps = $steps ?? [];
    $live = $live ?? [];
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
    $storage_prefix = 'race.v3.golive';
@endphp

@include('filament.partials.multisig.back', ['back_url' => $back_url ?? null])

<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('V3 go-live wiring') }}</x-slot>
    <x-slot name="description">{{ __('User + admin config is already pointed at these contracts. Old token balances are not migrated.') }}</x-slot>
    @if (! empty($poster))
        <p class="text-xs font-mono mb-0"><strong>Poster:</strong> {{ $poster }}</p>
    @endif
</x-filament::section>

@include('filament.partials.multisig.contracts', get_defined_vars())

<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Live check') }}</x-slot>
    <dl class="grid gap-2 text-sm md:grid-cols-2">
        <div>
            <dt class="text-gray-500">{{ __('incomeModule wired') }}</dt>
            <dd>
                @if (($live['income_module_wired'] ?? null) === true) <span class="text-success-600">yes</span>
                @elseif (($live['income_module_wired'] ?? null) === false) <span class="text-danger-600">no</span>
                @else — @endif
            </dd>
        </div>
        <div>
            <dt class="text-gray-500">{{ __('isPoster') }}</dt>
            <dd>
                @if (($live['is_poster'] ?? null) === true) <span class="text-success-600">true</span>
                @elseif (($live['is_poster'] ?? null) === false) <span class="text-danger-600">false</span>
                @else — @endif
            </dd>
        </div>
        <div class="md:col-span-2">
            <dt class="text-gray-500">{{ __('tradeGateway') }}</dt>
            <dd class="font-mono text-xs break-all">{{ $live['trade_gateway'] ?? '—' }}</dd>
        </div>
        <div class="md:col-span-2">
            <dt class="text-gray-500">{{ __('internal executor') }}</dt>
            <dd class="font-mono text-xs break-all">{{ $live['executor'] ?? '—' }}</dd>
        </div>
    </dl>
    @if (! empty($live['error']))
        <p class="text-sm text-danger-600 mt-2">{{ $live['error'] }}</p>
    @endif
</x-filament::section>

@include('filament.partials.multisig.ops-tail', get_defined_vars())

<x-filament::button tag="a" :href="url()->current()" color="gray" size="sm" class="mt-2">{{ __('Refresh status') }}</x-filament::button>
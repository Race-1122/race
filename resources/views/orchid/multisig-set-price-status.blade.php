@php $live = $live ?? []; @endphp

<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Live vault') }}</x-slot>
    <x-slot name="description">{{ __('Current InternalSwap: admin set price fallback jab pool auto-ratio use na ho. Naya deploy = pool USDT÷RACE.') }}</x-slot>
    <dl class="grid gap-2 text-sm md:grid-cols-2">
        <div>
            <dt class="text-gray-500">{{ __('On-chain price') }}</dt>
            <dd>{{ $live['price'] ?? '—' }} USDT / RACE</dd>
        </div>
        <div>
            <dt class="text-gray-500">{{ __('LP ratio (suggested)') }}</dt>
            <dd>{{ $live['suggested'] ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-gray-500">{{ __('Pool RACE') }}</dt>
            <dd>{{ $live['reserve_race'] ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-gray-500">{{ __('Pool USDT') }}</dt>
            <dd>{{ $live['reserve_usdt'] ?? '—' }}</dd>
        </div>
    </dl>
    @if (! empty($live['error']))
        <p class="text-sm text-danger-600 mt-2">{{ $live['error'] }}</p>
    @endif
</x-filament::section>
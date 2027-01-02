@php
    $tz = config('income.claim.timezone', 'Asia/Kolkata');
@endphp

<div class="fi-sc fi-sc-has-gap fi-grid lg:fi-grid-cols lg:fi-grid-cols-2 fi-gap-6 mb-6">
    <x-filament::section>
        <x-slot name="heading">{{ __('New stakes today') }} · {{ $day_label }}</x-slot>
        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('Count') }}</dt>
                <dd class="text-lg font-semibold">{{ $stakes_today['count'] ?? 0 }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('Principal') }}</dt>
                <dd class="text-lg font-semibold">${{ $stakes_today['principal_usdt'] ?? '0.00' }}</dd>
            </div>
        </dl>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">{{ __('All indexed stakes') }}</x-slot>
        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('Count') }}</dt>
                <dd class="text-lg font-semibold">{{ $stakes_total['count'] ?? 0 }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('Principal') }}</dt>
                <dd class="text-lg font-semibold">${{ $stakes_total['principal_usdt'] ?? '0.00' }}</dd>
            </div>
        </dl>
    </x-filament::section>
</div>

<x-filament::section class="mb-6">
    <x-slot name="heading">{{ __('Filters') }}</x-slot>
    <form method="get" action="{{ $page_url }}" class="grid gap-4 md:grid-cols-4 items-end">
        <div class="fi-fo-field-wrp">
            <label class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Search wallet / tx / contract') }}</label>
            <input type="search" name="search" value="{{ $search }}" class="fi-input block w-full mt-1">
        </div>
        <input type="hidden" name="scope" value="{{ $scope }}">
        <div class="flex flex-wrap gap-2 items-center">
            <button type="submit" class="fi-btn fi-btn-color-primary fi-btn-size-md">{{ __('Search') }}</button>
            <a href="{{ $page_url }}?scope=today" class="fi-link text-sm @if($scope === 'today') font-semibold @endif">{{ __('Today') }}</a>
            <a href="{{ $page_url }}?scope=all" class="fi-link text-sm @if($scope === 'all') font-semibold @endif">{{ __('All') }}</a>
        </div>
    </form>
</x-filament::section>

@if (! empty($contracts))
    <x-filament::section class="mb-6">
        <x-slot name="heading">{{ __('Stake contracts') }}</x-slot>
        <div class="fi-ta-ctn overflow-x-auto">
            <table class="fi-ta-table w-full text-sm">
                <thead>
                    <tr class="fi-ta-header-row">
                        <th class="fi-ta-header-cell text-start">{{ __('Label') }}</th>
                        <th class="fi-ta-header-cell text-start">{{ __('Address') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contracts as $row)
                        <tr class="fi-ta-row">
                            <td class="fi-ta-cell">{{ $row['label'] ?? '—' }}</td>
                            <td class="fi-ta-cell"><code class="text-xs">{{ $row['address'] ?? '—' }}</code></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
@endif

<x-filament::section>
    <x-slot name="heading">{{ __('Indexed stakes') }} <span class="text-gray-500 font-normal">({{ __('newest first') }})</span></x-slot>
    <div class="fi-ta-ctn overflow-x-auto">
        <table class="fi-ta-table w-full text-sm divide-y divide-gray-200 dark:divide-white/10">
            <thead>
                <tr class="fi-ta-header-row">
                    <th class="fi-ta-header-cell text-start">{{ __('ID') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Member') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Wallet') }}</th>
                    <th class="fi-ta-header-cell text-end">{{ __('Principal') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Contract') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Tx') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Synced') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($participations as $row)
                    <tr class="fi-ta-row">
                        <td class="fi-ta-cell">{{ $row->id }}</td>
                        <td class="fi-ta-cell">{{ $row->user?->member_code ?? '#'.$row->user_id }}</td>
                        <td class="fi-ta-cell"><code class="text-xs">{{ $row->wallet_address ? substr($row->wallet_address, 0, 10).'…'.substr($row->wallet_address, -6) : '—' }}</code></td>
                        <td class="fi-ta-cell text-end">${{ $row->principal_usdt }}</td>
                        <td class="fi-ta-cell"><code class="text-xs">{{ $row->contract_address ? substr($row->contract_address, 0, 8).'…' : '—' }}</code></td>
                        <td class="fi-ta-cell"><code class="text-xs">{{ $row->tx_hash ? substr($row->tx_hash, 0, 8).'…' : '—' }}</code></td>
                        <td class="fi-ta-cell">{{ $row->synced_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr class="fi-ta-row">
                        <td class="fi-ta-cell text-gray-500" colspan="7">{{ __('No indexed stakes for this filter.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament::section>
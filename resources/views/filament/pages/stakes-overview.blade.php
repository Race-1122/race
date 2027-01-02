<x-filament-panels::page>
    <div class="fi-sc fi-sc-has-gap fi-grid lg:fi-grid-cols lg:fi-grid-cols-3 fi-gap-6">
        <x-filament::section>
            <x-slot name="heading">{{ __('Today') }} · {{ $day_label }}</x-slot>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Count') }}</dt><dd class="text-lg font-semibold">{{ $stakes_today['count'] }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Principal') }}</dt><dd class="text-lg font-semibold">${{ $stakes_today['principal_usdt'] }}</dd></div>
            </dl>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">{{ __('Before today') }}</x-slot>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Count') }}</dt><dd class="text-lg font-semibold">{{ $stakes_before['count'] }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Principal') }}</dt><dd class="text-lg font-semibold">${{ $stakes_before['principal_usdt'] }}</dd></div>
            </dl>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">{{ __('All indexed') }}</x-slot>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Count') }}</dt><dd class="text-lg font-semibold">{{ $stakes_all['count'] }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Principal') }}</dt><dd class="text-lg font-semibold">${{ $stakes_all['principal_usdt'] }}</dd></div>
            </dl>
        </x-filament::section>
    </div>

    <x-filament::section class="mt-6">
        <x-slot name="heading">{{ __('Indexed stakes') }}</x-slot>
        <x-slot name="description">{{ __('Newest first. Use filters to match dashboard Today / Before today.') }}</x-slot>
        <div class="flex flex-col gap-4 mb-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-wrap gap-2">
                @foreach (['today' => __('Today'), 'before_today' => __('Before today'), 'all' => __('All')] as $key => $label)
                    <x-filament::button
                        :color="$scope === $key ? 'primary' : 'gray'"
                        tag="button"
                        type="button"
                        wire:click="setScope('{{ $key }}')"
                    >
                        {{ $label }}
                    </x-filament::button>
                @endforeach
            </div>
            <input
                type="search"
                wire:model.live.debounce.400ms="search"
                placeholder="{{ __('Search wallet, tx, contract…') }}"
                class="fi-input block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 lg:max-w-md"
            />
        </div>
        {{ $this->table }}
    </x-filament::section>

    @if (! empty($contracts))
        <x-filament::section class="mt-6">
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
                                <td class="fi-ta-cell font-mono text-xs">{{ $row['address'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
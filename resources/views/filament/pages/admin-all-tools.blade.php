<x-filament-panels::page>
    <x-filament::section class="mb-6">
        <x-slot name="heading">{{ __('Purana admin — poori list') }}</x-slot>
        <x-slot name="description">{{ __('Har line = pehle Orchid menu wala ek kaam. Open → wallet / form / table wahi power. Multisig pages par 3-of-5 signer connect zaroori.') }}</x-slot>
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Pehle dashboard metrics ke liye sidebar mein') }} <strong>{{ __('Dashboard') }}</strong> {{ __('use karo.') }}</p>
    </x-filament::section>

    @foreach ($sections as $section)
        @if (count($section['items'] ?? []) === 0)
            @continue
        @endif
        <h2 class="fi-header-heading text-lg font-semibold mb-3 mt-6">{{ $section['title'] }}</h2>
        <div class="fi-grid gap-3 sm:grid-cols-2 xl:grid-cols-3 mb-4">
            @foreach ($section['items'] as $item)
                <x-filament::section>
                    <x-slot name="heading">{{ $item['label'] }}</x-slot>
                    <p class="text-sm text-gray-600 dark:text-gray-300 mb-2 min-h-[2.5rem]">{{ $item['desc'] }}</p>
                    <p class="text-xs text-primary-600 dark:text-primary-400 mb-3">{{ __('Power') }}: {{ $item['power'] }}</p>
                    @if (! empty($item['url']))
                        <x-filament::button tag="a" :href="$item['url']" size="sm">{{ __('Open') }}</x-filament::button>
                    @else
                        <span class="text-xs text-danger-600">{{ __('URL pending') }}</span>
                    @endif
                </x-filament::section>
            @endforeach
        </div>
    @endforeach
</x-filament-panels::page>
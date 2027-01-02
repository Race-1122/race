@php
    $hub = \App\Filament\Pages\MultisigControlCenter::getUrl();
@endphp
<div class="mb-4 flex flex-wrap items-center gap-2">
    <x-filament::button tag="a" :href="$back_url ?? $hub" color="gray" size="sm" icon="heroicon-o-arrow-left">
        {{ $back_label ?? __('Multisig hub') }}
    </x-filament::button>
    @if (! empty($extra_links) && is_array($extra_links))
        @foreach ($extra_links as $link)
            <x-filament::button tag="a" :href="$link['url']" :color="$link['color'] ?? 'gray'" size="sm">
                {{ $link['label'] }}
            </x-filament::button>
        @endforeach
    @endif
</div>
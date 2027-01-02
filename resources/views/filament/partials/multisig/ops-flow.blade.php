@unless (! empty($hide_multisig_back))
    @include('filament.partials.multisig.back', ['back_url' => $back_url ?? null, 'extra_links' => $extra_links ?? []])
@endunless

@if (empty($hide_page_heading) && ! empty($page_title))
    <x-filament::section class="mb-4">
        <x-slot name="heading">{{ $page_title }}</x-slot>
        @if (! empty($page_note))
            <x-slot name="description">{{ $page_note }}</x-slot>
        @endif
    </x-filament::section>
@endif

@include('filament.partials.multisig.ops-tail', get_defined_vars())
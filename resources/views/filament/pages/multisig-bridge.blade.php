<x-filament-panels::page>
    @include($orchid_view, array_merge($this->getViewData(), ['back_url' => $back_url ?? \App\Filament\Pages\MultisigControlCenter::getUrl()]))
</x-filament-panels::page>
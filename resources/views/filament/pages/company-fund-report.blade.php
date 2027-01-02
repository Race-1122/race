<x-filament-panels::page>
    @php
        $v = $reportView;
        extract($v, EXTR_SKIP);
        $reportPageUrl = \App\Filament\Pages\CompanyFundReport::getUrl();
    @endphp

    @include('orchid.monthly-finance-report')

    <form wire:submit.prevent="runReport" class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-4 mb-4">
        <h3 class="text-sm font-semibold mb-3">{{ __('Date range') }}</h3>
        <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="text-xs font-medium">{{ __('Start date') }}</label>
                <input type="date" wire:model="start_date" name="start_date" class="fi-input block w-full rounded-lg border-gray-300" required>
            </div>
            <div>
                <label class="text-xs font-medium">{{ __('End date') }}</label>
                <input type="date" wire:model="end_date" name="end_date" class="fi-input block w-full rounded-lg border-gray-300" required>
            </div>
            <div>
                <label class="text-xs font-medium">{{ __('Stake list filter') }}</label>
                <select wire:model="stake_channel" name="stake_channel" class="fi-select w-full rounded-lg border-gray-300">
                    <option value="pure">{{ __('New deposits (ICO + swap stake)') }}</option>
                    <option value="all">{{ __('All engine stakes') }}</option>
                    <option value="ico">{{ __('ICO stakes only') }}</option>
                    <option value="wallet_race">{{ __('Swap → stake only') }}</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-medium">{{ __('Search') }}</label>
                <input type="text" wire:model="search" name="search" class="fi-input w-full rounded-lg border-gray-300" placeholder="{{ __('Member, wallet, tx…') }}">
            </div>
        </div>
        <input type="hidden" name="tab" value="{{ $report_tab ?? 'stakes' }}">
        <button type="submit" class="fi-btn fi-btn-primary mt-3">{{ __('Run report') }}</button>
    </form>

    @if (!empty($period_requested))
        @include('orchid.finance-report-hub', ['report_route_base' => $reportPageUrl])

        @if (($report_tab ?? '') === 'breakdown')
            @include('orchid.monthly-finance-channels')
        @else
            <p class="text-sm text-gray-500">{{ __('Open the Stakes / Withdrawals / Compounds / Swaps tabs above; period lists use Filament tables in the next update.') }}</p>
        @endif
    @endif
</x-filament-panels::page>
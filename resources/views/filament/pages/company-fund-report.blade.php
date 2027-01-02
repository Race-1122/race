<x-filament-panels::page>
    @php
        $v = $reportView ?? [];
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $thisMonth = $v['this_month'] ?? null;
        $thisMonthLabel = $v['this_month_label'] ?? '';
        $fundMonth = is_array($thisMonth) ? ($thisMonth['company_fund'] ?? null) : null;
        $wdMonth = is_array($thisMonth) ? ($thisMonth['withdrawal'] ?? null) : null;
        $compoundMonth = is_array($thisMonth) ? ($thisMonth['compound'] ?? null) : null;

        $periodRequested = ! empty($v['period_requested']);
        $report = is_array($v['report'] ?? null) ? $v['report'] : null;
        $reportError = is_array($report) ? ($report['error'] ?? null) : null;
        $fund = is_array($report) ? ($report['company_fund'] ?? null) : null;
        $wd = is_array($report) ? ($report['withdrawal'] ?? null) : null;
        $compound = is_array($report) ? ($report['compound'] ?? null) : null;
        $channels = is_array($report) ? ($report['channels'] ?? null) : null;
        $reportTab = $v['report_tab'] ?? 'stakes';
        $swapTotals = $v['swap_totals'] ?? null;
        $search = $v['search'] ?? '';
        $stakeChannel = $v['stake_channel'] ?? 'pure';

        $tabs = [
            'stakes' => __('Stakes'),
            'swaps' => __('Swaps'),
            'compounds' => __('Compounds'),
            'withdrawals' => __('Withdrawals'),
            'breakdown' => __('ICO breakdown'),
        ];
    @endphp

    @if ($fundMonth && $wdMonth)
        <x-filament::section class="mb-6">
            <x-slot name="heading">{{ __('This month (automatic)') }} — {{ $thisMonthLabel }}</x-slot>
            <x-slot name="description">{{ __('Calendar month only. Use the form below for any date range and detailed lists.') }}</x-slot>
            <div class="fi-sc fi-grid lg:fi-grid-cols-3 fi-gap-4">
                <div class="rounded-xl border border-success-200 bg-success-50/50 dark:border-success-500/30 dark:bg-success-500/10 p-4">
                    <div class="text-xs font-medium uppercase text-success-700 dark:text-success-400">{{ __('New fund IN') }}</div>
                    <div class="text-2xl font-semibold text-success-700 dark:text-success-300 mt-1">${{ $fundMonth['stake_fund_usd'] ?? '0.00' }}</div>
                    <p class="text-xs text-gray-600 dark:text-gray-300 mt-1">{{ $fundMonth['stake_fund_rows'] ?? 0 }} {{ __('stakes') }} · {{ __('not compounds') }}</p>
                </div>
                <div class="rounded-xl border border-danger-200 bg-danger-50/50 dark:border-danger-500/30 dark:bg-danger-500/10 p-4">
                    <div class="text-xs font-medium uppercase text-danger-700 dark:text-danger-400">{{ __('Fund OUT') }}</div>
                    <div class="text-2xl font-semibold text-danger-700 dark:text-danger-300 mt-1">${{ $wdMonth['paid_net_usd'] ?? '0.00' }}</div>
                    <p class="text-xs text-gray-600 dark:text-gray-300 mt-1">{{ $wdMonth['completed_count'] ?? 0 }} {{ __('withdrawals paid') }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 dark:border-white/10 p-4">
                    <div class="text-xs font-medium uppercase text-gray-500">{{ __('Compounds') }}</div>
                    <div class="text-2xl font-semibold mt-1">${{ $compoundMonth['usdt_usd'] ?? '0.00' }}</div>
                    <p class="text-xs text-gray-600 dark:text-gray-300 mt-1">{{ $compoundMonth['unique_members'] ?? 0 }} {{ __('members') }}</p>
                </div>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section class="mb-6">
        <x-slot name="heading">{{ __('Date range & filters') }}</x-slot>
        <form wire:submit.prevent="runReport" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <input type="hidden" wire:model="tab">
            <div>
                <label class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Start date') }}</label>
                <input type="date" wire:model="start_date" required class="fi-input block w-full mt-1 rounded-lg">
            </div>
            <div>
                <label class="fi-fo-field-wrp-label text-sm font-medium">{{ __('End date') }}</label>
                <input type="date" wire:model="end_date" required class="fi-input block w-full mt-1 rounded-lg">
            </div>
            <div>
                <label class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Stake list filter') }}</label>
                <select wire:model="stake_channel" class="fi-select w-full mt-1 rounded-lg">
                    <option value="pure">{{ __('New deposits (ICO + swap stake)') }}</option>
                    <option value="all">{{ __('All engine stakes') }}</option>
                    <option value="ico">{{ __('ICO stakes only') }}</option>
                    <option value="wallet_race">{{ __('Swap → stake only') }}</option>
                </select>
            </div>
            <div>
                <label class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Search') }}</label>
                <input type="search" wire:model="search" placeholder="{{ __('Member, wallet, tx…') }}" class="fi-input block w-full mt-1 rounded-lg">
            </div>
            <div class="md:col-span-2 xl:col-span-4 flex flex-wrap items-center gap-2">
                <x-filament::button type="submit">{{ __('Run report') }}</x-filament::button>
                @if ($periodRequested)
                    <span class="text-xs text-gray-500">{{ __('Active tab') }}: <strong>{{ $tabs[$reportTab] ?? $reportTab }}</strong></span>
                @endif
            </div>
        </form>
    </x-filament::section>

    @if ($reportError)
        <x-filament::section class="mb-6" icon="heroicon-o-exclamation-triangle">
            <x-slot name="heading">{{ __('Report error') }}</x-slot>
            <p class="text-sm text-danger-600">{{ $reportError }}</p>
        </x-filament::section>
    @elseif ($periodRequested && $report && isset($report['period'], $fund, $wd))
        <x-filament::section class="mb-6">
            <x-slot name="heading">{{ __('Company fund report') }}</x-slot>
            <x-slot name="description">{{ $report['period']['label'] ?? '' }} — {{ __('Partner fund IN = new on-chain stakes (ICO + swap→stake). Compounds are not partner IN.') }}</x-slot>
            <div class="fi-sc fi-grid lg:fi-grid-cols-3 fi-gap-4">
                <div class="rounded-xl border border-success-200/80 dark:border-success-500/30 p-4">
                    <div class="text-xs uppercase text-gray-500">{{ __('New fund IN (partner)') }}</div>
                    <div class="text-2xl font-bold text-success-600 mt-1">${{ $fund['stake_fund_usd'] ?? '0.00' }}</div>
                    <p class="text-xs mt-2">{{ $fund['stake_fund_rows'] ?? 0 }} {{ __('stakes') }} · {{ $fund['stake_fund_members'] ?? 0 }} {{ __('members') }}</p>
                    <p class="text-xs text-gray-500 mt-1">
                        ICO ${{ $fund['fund_in_ico_usdt'] ?? '0.00' }}
                        · {{ __('Swap→stake') }} ${{ $fund['fund_in_wallet_race_usdt'] ?? '0.00' }}
                    </p>
                </div>
                <div class="rounded-xl border border-danger-200/80 dark:border-danger-500/30 p-4">
                    <div class="text-xs uppercase text-gray-500">{{ __('Fund OUT') }}</div>
                    <div class="text-2xl font-bold text-danger-600 mt-1">${{ $wd['paid_net_usd'] ?? '0.00' }}</div>
                    <p class="text-xs mt-2">{{ __('Gross') }} ${{ $wd['gross_usd'] ?? '0.00' }} · {{ $wd['completed_count'] ?? 0 }} {{ __('paid') }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 dark:border-white/10 p-4">
                    <div class="text-xs uppercase text-gray-500">{{ __('Compounds (not partner IN)') }}</div>
                    <div class="text-2xl font-bold mt-1">${{ $compound['usdt_usd'] ?? '0.00' }}</div>
                    <p class="text-xs mt-2">{{ $compound['event_count'] ?? 0 }} {{ __('events') }} · {{ $compound['unique_members'] ?? 0 }} {{ __('members') }}</p>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section class="mb-6">
            <x-slot name="heading">{{ __('Detail tabs') }}</x-slot>
            <div class="flex flex-wrap gap-2">
                @foreach ($tabs as $key => $label)
                    <x-filament::button
                        tag="a"
                        :href="$this->reportTabUrl($key)"
                        :color="$reportTab === $key ? 'primary' : 'gray'"
                        size="sm"
                    >
                        {{ $label }}
                    </x-filament::button>
                @endforeach
            </div>
        </x-filament::section>

        @if ($reportTab === 'breakdown' && is_array($channels))
            <x-filament::section class="mb-6">
                <x-slot name="heading">{{ __('Deposit channels (same dates)') }}</x-slot>
                <div class="fi-sc fi-grid lg:fi-grid-cols-2 fi-gap-4 text-sm">
                    <div class="rounded-lg border p-4 dark:border-white/10">
                        <div class="font-semibold mb-2">{{ __('ICO — on-chain buys') }}</div>
                        <p>{{ $channels['ico_purchases']['count'] ?? 0 }} {{ __('buys') }} · {{ number_format((float) ($channels['ico_purchases']['race'] ?? 0), 4) }} RACE · ${{ $channels['ico_purchases']['usdt'] ?? '0.00' }}</p>
                        <p class="text-gray-500 text-xs">{{ __(':n members', ['n' => $channels['ico_purchases']['members'] ?? 0]) }}</p>
                    </div>
                    <div class="rounded-lg border p-4 dark:border-white/10">
                        <div class="font-semibold mb-2">{{ __('ICO — stakes created') }}</div>
                        <p>{{ $channels['ico_stakes']['count'] ?? 0 }} {{ __('stakes') }} · ${{ $channels['ico_stakes']['usdt'] ?? '0.00' }} {{ __('fund USDT') }}</p>
                    </div>
                    @php $swap = is_array($swapTotals) ? $swapTotals : ($channels['wallet_race_stakes'] ?? []); @endphp
                    <div class="rounded-lg border border-info-200 p-4 lg:col-span-2 dark:border-info-500/30">
                        <div class="font-semibold mb-2">{{ __('RACE swap / wallet — then stake') }}</div>
                        <p>{{ $swap['count'] ?? 0 }} {{ __('stakes') }} · ${{ $swap['usdt'] ?? '0.00' }} {{ __('fund USDT') }} · {{ __(':n members', ['n' => $swap['members'] ?? 0]) }}</p>
                    </div>
                </div>
            </x-filament::section>
        @else
            <x-filament::section>
                <x-slot name="heading">{{ $tabs[$reportTab] ?? __('List') }}</x-slot>
                <x-slot name="description">{{ __('Newest first · paginated') }}</x-slot>

                @if ($reportTab === 'stakes' && ($v['period_stakes'] ?? null))
                    @include('filament.partials.company-fund-period-list', [
                        'paginator' => $v['period_stakes'],
                        'columns' => [
                            ['label' => __('ID'), 'key' => 'id'],
                            ['label' => __('Member'), 'render' => fn ($r) => e($r->user?->member_number ? '#'.$r->user->member_number : '#'.$r->user_id)],
                            ['label' => __('Wallet'), 'render' => fn ($r) => '<code>'.e(substr((string) $r->wallet_address, 0, 10).'…').'</code>', 'mono' => true],
                            ['label' => __('Fund USDT'), 'align' => 'end', 'render' => fn ($r) => '$'.number_format((float) ($r->report_fund_usdt ?? $r->principal_usdt ?? 0), 2)],
                            ['label' => __('RACE'), 'align' => 'end', 'render' => fn ($r) => number_format((float) ($r->staked_race ?? 0), 4)],
                            ['label' => __('Source'), 'key' => 'source_type'],
                            ['label' => __('Created'), 'render' => fn ($r) => $r->created_at?->timezone($tz)->format('Y-m-d H:i') ?? '—'],
                        ],
                    ])
                @elseif ($reportTab === 'withdrawals' && ($v['period_withdrawals'] ?? null))
                    @include('filament.partials.company-fund-period-list', [
                        'paginator' => $v['period_withdrawals'],
                        'columns' => [
                            ['label' => __('ID'), 'key' => 'id'],
                            ['label' => __('Member'), 'render' => fn ($r) => e($r->user?->name ?? '#'.$r->user_id)],
                            ['label' => __('Gross'), 'align' => 'end', 'render' => fn ($r) => '$'.number_format((float) $r->amount_usd, 2)],
                            ['label' => __('Paid net'), 'align' => 'end', 'render' => fn ($r) => '$'.$r->paidNetUsd()],
                            ['label' => __('Paid at'), 'render' => fn ($r) => $r->updated_at?->timezone($tz)->format('Y-m-d H:i') ?? '—'],
                        ],
                    ])
                @elseif ($reportTab === 'compounds' && ($v['period_compounds'] ?? null))
                    @include('filament.partials.company-fund-period-list', [
                        'paginator' => $v['period_compounds'],
                        'columns' => [
                            ['label' => __('ID'), 'key' => 'id'],
                            ['label' => __('Member'), 'render' => fn ($r) => e($r->user?->name ?? '#'.$r->user_id)],
                            ['label' => __('USDT'), 'align' => 'end', 'render' => fn ($r) => '$'.number_format((float) $r->usdt_amount, 2)],
                            ['label' => __('RACE'), 'align' => 'end', 'render' => fn ($r) => number_format((float) $r->race_amount, 4)],
                            ['label' => __('Status'), 'key' => 'status'],
                            ['label' => __('Created'), 'render' => fn ($r) => $r->created_at?->timezone($tz)->format('Y-m-d H:i') ?? '—'],
                        ],
                    ])
                @elseif ($reportTab === 'swaps' && ($v['period_swaps'] ?? null))
                    @include('filament.partials.company-fund-period-list', [
                        'paginator' => $v['period_swaps'],
                        'columns' => [
                            ['label' => __('ID'), 'key' => 'id'],
                            ['label' => __('Member'), 'render' => fn ($r) => e($r->user?->name ?? '#'.$r->user_id)],
                            ['label' => __('USD'), 'align' => 'end', 'render' => fn ($r) => '$'.number_format((float) $r->amount_usd, 2)],
                            ['label' => __('RACE'), 'align' => 'end', 'render' => fn ($r) => number_format((float) ($r->amount_race ?? 0), 4)],
                            ['label' => __('Title'), 'key' => 'title'],
                            ['label' => __('Created'), 'render' => fn ($r) => $r->created_at?->timezone($tz)->format('Y-m-d H:i') ?? '—'],
                        ],
                    ])
                @endif
            </x-filament::section>
        @endif
    @elseif (! $periodRequested)
        <x-filament::section icon="heroicon-o-information-circle">
            <x-slot name="heading">{{ __('Get started') }}</x-slot>
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Choose start and end dates, then run the report to see fund IN/OUT and row-level lists.') }}</p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
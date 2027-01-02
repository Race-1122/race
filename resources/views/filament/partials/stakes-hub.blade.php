@include('orchid.stakes-hub')

<form method="get" action="{{ $page_url }}" class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-4 mb-3">
    <div class="grid gap-3 md:grid-cols-4 items-end">
        <div>
            <label class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Search wallet / tx / contract') }}</label>
            <input type="search" name="search" value="{{ $search }}" class="fi-input block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 mt-1">
        </div>
        <div>
            <input type="hidden" name="scope" value="{{ $scope }}">
            <button type="submit" class="fi-btn fi-btn-primary">{{ __('Search') }}</button>
        </div>
        <div class="md:col-span-2 text-sm">
            <a href="{{ $page_url }}?scope=today" class="fi-link mr-3 @if($scope === 'today') font-bold @endif">{{ __('Today') }}</a>
            <a href="{{ $page_url }}?scope=all" class="fi-link @if($scope === 'all') font-bold @endif">{{ __('All') }}</a>
        </div>
    </div>
</form>

<div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-4 overflow-x-auto">
    <h3 class="text-sm font-semibold mb-3">{{ __('Indexed stakes') }} ({{ __('max 100') }})</h3>
    <table class="w-full text-sm rx-admin-table">
        <thead>
        <tr class="text-left border-b border-gray-200 dark:border-gray-700">
            <th class="py-2 pr-2">{{ __('ID') }}</th>
            <th class="py-2 pr-2">{{ __('Member') }}</th>
            <th class="py-2 pr-2">{{ __('Wallet') }}</th>
            <th class="py-2 pr-2 text-end">{{ __('Principal') }}</th>
            <th class="py-2 pr-2">{{ __('Contract') }}</th>
            <th class="py-2 pr-2">{{ __('Tx') }}</th>
            <th class="py-2">{{ __('Synced') }}</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($participations as $row)
            <tr class="border-b border-gray-100 dark:border-gray-800">
                <td class="py-2 pr-2">{{ $row->id }}</td>
                <td class="py-2 pr-2">{{ $row->user?->member_code ?? '#'.$row->user_id }}</td>
                <td class="py-2 pr-2"><code class="text-xs">{{ $row->wallet_address ? substr($row->wallet_address, 0, 10).'…'.substr($row->wallet_address, -6) : '—' }}</code></td>
                <td class="py-2 pr-2 text-end">${{ $row->principal_usdt }}</td>
                <td class="py-2 pr-2"><code class="text-xs">{{ $row->contract_address ? substr($row->contract_address, 0, 8).'…' : '—' }}</code></td>
                <td class="py-2 pr-2"><code class="text-xs">{{ $row->tx_hash ? substr($row->tx_hash, 0, 8).'…' : '—' }}</code></td>
                <td class="py-2">{{ $row->synced_at?->timezone(config('income.claim.timezone', 'Asia/Kolkata'))->format('Y-m-d H:i') ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-4 text-gray-500">{{ __('No indexed stakes for this filter.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
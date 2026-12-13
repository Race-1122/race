@php
    $stats = $stats ?? [];
    $ledgerToday = $ledger_today ?? collect();
    $isWatchOnly = (bool) ($is_watch_only ?? false);
@endphp

@if ($isWatchOnly)
    <div class="alert alert-info mb-3" role="alert">
        <strong>{{ __('Watch Panel') }}</strong> —
        {{ __('View-only. You can browse all data; you cannot edit, approve, or run Multisig actions.') }}
    </div>
@endif

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-3">{{ __('System snapshot') }}</h5>
    <div class="row g-3">
        <div class="col-6 col-md-4 col-lg-2">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">{{ __('Members') }}</div>
                <div class="fs-4 fw-bold">{{ number_format((int) ($stats['users'] ?? 0)) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">{{ __('Active packages') }}</div>
                <div class="fs-4 fw-bold">{{ number_format((int) ($stats['active_investments'] ?? 0)) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">{{ __('On-chain stakes') }}</div>
                <div class="fs-4 fw-bold">{{ number_format((int) ($stats['engine_stakes'] ?? 0)) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">{{ __('Withdrawals done') }}</div>
                <div class="fs-4 fw-bold">{{ number_format((int) ($stats['withdrawals_completed'] ?? 0)) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">{{ __('Ledger rows') }}</div>
                <div class="fs-4 fw-bold">{{ number_format((int) ($stats['ledger_rows'] ?? 0)) }}</div>
            </div>
        </div>
    </div>
</div>

<div class="bg-white rounded shadow-sm p-4">
    <h5 class="mb-3">{{ __('Income today (IST)') }}</h5>
    @if ($ledgerToday->isEmpty())
        <p class="text-muted mb-0">{{ __('No positive income ledger rows today.') }}</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>{{ __('Type') }}</th>
                        <th class="text-end">{{ __('Count') }}</th>
                        <th class="text-end">{{ __('Sum USD') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ledgerToday as $row)
                        <tr>
                            <td><code>{{ $row->entry_type }}</code></td>
                            <td class="text-end">{{ number_format((int) $row->c) }}</td>
                            <td class="text-end">${{ number_format((float) $row->s, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

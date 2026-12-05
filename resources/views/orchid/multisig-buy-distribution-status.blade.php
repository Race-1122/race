@php
    $live = $live ?? [];
    $cats = $categories ?? [];
    $bps = $default_bps ?? [5500, 2000, 1000, 1000, 500];
    $liveWallets = $live['wallets'] ?? null;
    $liveBps = $live['bps'] ?? null;
@endphp

<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route($back_route ?? 'platform.data.multisig-hub') }}">← {{ __('Control Center') }}</a>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Yahan kya set hota hai') }}</h5>
    <p class="small mb-2">
        {{ __('User jab BUY kare: USDT ka 55% InternalSwap liquidity me, baaki 45% neeche 4 wallets me (20% + 10% + 10% + 5%). % locked hain — sirf addresses Multisig se set.') }}
    </p>
    <ol class="small mb-0">
        <li>{{ __('4 wallets bharo → “1) Prepare: set 4 wallets” → Submit/Confirm/Execute') }}</li>
        <li>{{ __('Phir “2) Prepare: START split” → Submit/Confirm/Execute — tab se har BUY pe split') }}</li>
        <li>{{ __('PAUSE split = distribution OFF. Swap PAUSE = Controller pause (buy/sell band)') }}</li>
    </ol>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live on-chain (RaceSwapController)') }}</h5>
    <p class="small mb-1"><strong>Controller:</strong> <code class="user-select-all">{{ $swap_controller ?? '' }}</code></p>
    <p class="small mb-1">
        <strong>Split:</strong>
        @if (($live['enabled'] ?? null) === true)
            <span class="badge bg-success">ON — START</span>
        @elseif (($live['enabled'] ?? null) === false)
            <span class="badge bg-secondary">OFF — PAUSE</span>
        @else
            <span class="text-muted">—</span>
        @endif
        &nbsp;
        <strong>Controller paused:</strong>
        @if (($live['paused'] ?? null) === true)
            <span class="badge bg-danger">YES</span>
        @elseif (($live['paused'] ?? null) === false)
            <span class="badge bg-success">NO</span>
        @else
            <span class="text-muted">—</span>
        @endif
    </p>
    @if (!empty($live['error']))
        <p class="small text-danger mb-2">{{ $live['error'] }}</p>
    @endif
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
            <thead>
            <tr>
                <th>#</th>
                <th>{{ __('Bucket') }}</th>
                <th>%</th>
                <th>{{ __('On-chain wallet') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($cats as $i => $label)
                <tr>
                    <td>{{ $i }}</td>
                    <td>{{ $label }}</td>
                    <td>{{ isset($bps[$i]) ? number_format($bps[$i] / 100, 0).'%' : '—' }}</td>
                    <td>
                        @if (is_array($liveWallets) && isset($liveWallets[$i]))
                            <code class="user-select-all">{{ $liveWallets[$i] }}</code>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="small text-muted mt-2 mb-0">
        {{ __('Liquidity row hamesha 0x0 rehti hai — 55% seedha InternalSwap vault me jata hai, alag EOA nahi.') }}
    </p>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3 border border-primary">
    <h5 class="mb-2 text-primary">{{ __('Step guide') }}</h5>
    <p class="small mb-1"><strong>1.</strong> {{ __('Neeche 4 address bharo') }}</p>
    <p class="small mb-1"><strong>2.</strong> {{ __('Upar “1) Prepare: set 4 wallets”') }}</p>
    <p class="small mb-1"><strong>3.</strong> {{ __('Page ke neeche yellow button: Submit → Confirm → Execute') }}</p>
    <p class="small mb-0"><strong>4.</strong> {{ __('Phir “2) Prepare: START split” same Multisig flow') }}</p>
</div>

@php
    $live = $live ?? [];
    $cats = $categories ?? [];
    $bps = $default_bps ?? [5500, 2000, 1000, 1000, 500];
    $liveWallets = $live['wallets'] ?? null;
    $draft = $draft ?? [];
    $walletsOnChain = is_array($liveWallets)
        && ($liveWallets[1] ?? '0x0000000000000000000000000000000000000000') !== '0x0000000000000000000000000000000000000000'
        && ($liveWallets[2] ?? '0x0000000000000000000000000000000000000000') !== '0x0000000000000000000000000000000000000000'
        && ($liveWallets[3] ?? '0x0000000000000000000000000000000000000000') !== '0x0000000000000000000000000000000000000000'
        && ($liveWallets[4] ?? '0x0000000000000000000000000000000000000000') !== '0x0000000000000000000000000000000000000000';
    $splitOn = ($live['enabled'] ?? null) === true;
    $prepared = is_array($ops ?? null) && count($ops) > 0;
    $preparedTitle = $prepared ? (string) ($ops[0]['title'] ?? '') : '';
    $step1Done = $walletsOnChain;
    $step2Done = $splitOn;
    $nextStep = ! $step1Done ? 1 : (! $step2Done ? 2 : 0);
@endphp

<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route($back_route ?? 'platform.data.multisig-hub') }}">← {{ __('Control Center') }}</a>
</div>

{{-- Multisig status --}}
<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-3">{{ __('Multisig status (on-chain)') }}</h5>
    <div class="row g-3">
        <div class="col-md-6">
            <div class="border rounded p-3 h-100 {{ $step1Done ? 'border-success bg-success bg-opacity-10' : 'border-warning bg-warning bg-opacity-10' }}">
                <p class="mb-1 fw-bold">{{ __('STEP 1 — 4 wallets Multisig') }}</p>
                @if ($step1Done)
                    <p class="mb-0"><span class="badge bg-success">{{ __('LAGI HUI — wallets on-chain set') }}</span></p>
                @else
                    <p class="mb-0"><span class="badge bg-warning text-dark">{{ __('NAHI LAGI — pehle wallets set karo') }}</span></p>
                @endif
            </div>
        </div>
        <div class="col-md-6">
            <div class="border rounded p-3 h-100 {{ $step2Done ? 'border-success bg-success bg-opacity-10' : 'border-secondary' }}">
                <p class="mb-1 fw-bold">{{ __('STEP 2 — START split Multisig') }}</p>
                @if ($step2Done)
                    <p class="mb-0"><span class="badge bg-success">{{ __('LAGI HUI — split ON (BUY pe 55/45)') }}</span></p>
                @else
                    <p class="mb-0"><span class="badge bg-secondary">{{ __('NAHI LAGI — START abhi pending') }}</span></p>
                @endif
            </div>
        </div>
    </div>
    <p class="small text-muted mt-3 mb-0">
        {{ __('Controller paused') }}:
        @if (($live['paused'] ?? null) === true)
            <span class="badge bg-danger">YES</span>
        @elseif (($live['paused'] ?? null) === false)
            <span class="badge bg-success">NO</span>
        @else
            —
        @endif
        · Controller: <code class="user-select-all">{{ $swap_controller ?? '' }}</code>
    </p>
    @if (!empty($live['error']))
        <p class="small text-danger mt-2 mb-0">{{ $live['error'] }}</p>
    @endif
</div>

{{-- Live table --}}
<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live wallets on-chain') }}</h5>
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
            <thead>
            <tr>
                <th>#</th>
                <th>{{ __('Bucket') }}</th>
                <th>%</th>
                <th>{{ __('Address') }}</th>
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
</div>

{{-- 4 boxes + 2 big step buttons --}}
<div class="bg-white rounded shadow-sm p-4 mb-3 border border-primary">
    <h5 class="mb-1">{{ __('4 addresses yahan daalo (45%)') }}</h5>
    <p class="small text-muted mb-3">
        {{ __('55% liquidity automatically InternalSwap me jati hai — uske liye address nahi chahiye.') }}
    </p>

    <div class="mb-3">
        <label class="form-label fw-bold">1) Treasury — 20%</label>
        <input type="text" name="treasury" class="form-control font-monospace"
               value="{{ old('treasury', $draft['treasury'] ?? '') }}"
               placeholder="0x..." pattern="0x[a-fA-F0-9]{40}">
    </div>
    <div class="mb-3">
        <label class="form-label fw-bold">2) BTC / Crypto / Forex — 10%</label>
        <input type="text" name="trading" class="form-control font-monospace"
               value="{{ old('trading', $draft['trading'] ?? '') }}"
               placeholder="0x..." pattern="0x[a-fA-F0-9]{40}">
    </div>
    <div class="mb-3">
        <label class="form-label fw-bold">3) Personal expense — 10%</label>
        <input type="text" name="expense" class="form-control font-monospace"
               value="{{ old('expense', $draft['expense'] ?? '') }}"
               placeholder="0x..." pattern="0x[a-fA-F0-9]{40}">
    </div>
    <div class="mb-4">
        <label class="form-label fw-bold">4) Validators — 5%</label>
        <input type="text" name="validator" class="form-control font-monospace"
               value="{{ old('validator', $draft['validator'] ?? '') }}"
               placeholder="0x..." pattern="0x[a-fA-F0-9]{40}">
    </div>

    <div class="alert {{ $nextStep === 1 ? 'alert-warning' : ($nextStep === 2 ? 'alert-success' : 'alert-secondary') }} py-2">
        @if ($nextStep === 1)
            <strong>{{ __('ABHI PEHLE BUTTON ① CLICK KARO') }}</strong>
            — {{ __('wallets Multisig pe set. Phir neeche Submit → Confirm → Execute.') }}
        @elseif ($nextStep === 2)
            <strong>{{ __('ABHI DOOSRA BUTTON ② CLICK KARO') }}</strong>
            — {{ __('START split. Phir neeche Submit → Confirm → Execute.') }}
        @else
            <strong>{{ __('Dono Multisig lag chuke') }}</strong>
            — {{ __('BUY pe 55/45 chal raha hai. Neeche Pause / Swap controls optional.') }}
        @endif
    </div>

    <div class="d-grid gap-3">
        <button type="submit"
                formaction="{{ route('platform.data.multisig-buy-distribution', 'prepareWallets') }}"
                formmethod="post"
                class="btn btn-lg {{ $nextStep === 1 ? 'btn-warning' : 'btn-outline-primary' }} text-start py-3"
                style="{{ $nextStep === 1 ? 'outline:4px solid #ffc107; box-shadow:0 0 0 4px rgba(255,193,7,.35);' : '' }}">
            <span class="fs-4 fw-bold d-block">① {{ __('PEHLE YE CLICK — wallets Multisig set') }}</span>
            <span class="small d-block mt-1">
                {{ __('4 address prepare → neeche Multisig 3/3 Execute. Status:') }}
                @if ($step1Done)
                    <span class="badge bg-success">{{ __('Multisig LAGI') }}</span>
                @else
                    <span class="badge bg-dark">{{ __('Multisig NAHI') }}</span>
                @endif
            </span>
        </button>

        <button type="submit"
                formaction="{{ route('platform.data.multisig-buy-distribution', 'prepareStart') }}"
                formmethod="post"
                class="btn btn-lg {{ $nextStep === 2 ? 'btn-success' : 'btn-outline-success' }} text-start py-3"
                style="{{ $nextStep === 2 ? 'outline:4px solid #198754; box-shadow:0 0 0 4px rgba(25,135,84,.35);' : '' }}"
                @if (! $step1Done) title="{{ __('Pehle STEP 1 complete karo') }}" @endif>
            <span class="fs-4 fw-bold d-block">② {{ __('PHIR YE CLICK — START split') }}</span>
            <span class="small d-block mt-1">
                {{ __('Split ON prepare → neeche Multisig 3/3 Execute. Status:') }}
                @if ($step2Done)
                    <span class="badge bg-success">{{ __('Multisig LAGI (ON)') }}</span>
                @else
                    <span class="badge bg-dark">{{ __('Multisig NAHI / OFF') }}</span>
                @endif
            </span>
        </button>
    </div>

    <hr class="my-4">

    <p class="small text-muted mb-2">{{ __('Extra (optional)') }}</p>
    <div class="d-flex flex-wrap gap-2">
        <button type="submit" formaction="{{ route('platform.data.multisig-buy-distribution', 'preparePause') }}" formmethod="post" class="btn btn-outline-warning btn-sm">
            {{ __('PAUSE split') }}
        </button>
        <button type="submit" formaction="{{ route('platform.data.multisig-buy-distribution', 'prepareSwapStart') }}" formmethod="post" class="btn btn-outline-success btn-sm">
            {{ __('Swap START (unpause)') }}
        </button>
        <button type="submit" formaction="{{ route('platform.data.multisig-buy-distribution', 'prepareSwapPause') }}" formmethod="post" class="btn btn-outline-danger btn-sm">
            {{ __('Swap PAUSE') }}
        </button>
        <button type="submit" formaction="{{ route('platform.data.multisig-buy-distribution', 'clearPrepared') }}" formmethod="post" class="btn btn-outline-secondary btn-sm">
            {{ __('Clear prepared') }}
        </button>
    </div>
</div>

@if ($prepared)
<div class="alert alert-info">
    <strong>{{ __('Prepared Multisig op ready') }}:</strong> {{ $preparedTitle }}
    <br>
    <span class="small">{{ __('Ab neeche yellow highlight: 1 Submit → 2 Confirm → 3 Execute. Jab tak Execute nahi, Multisig chain pe “lagi” nahi maani jayegi.') }}</span>
</div>
@endif

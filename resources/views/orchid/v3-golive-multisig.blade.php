@php
    $steps = $steps ?? [];
    $live = $live ?? [];
    $signers = $signers ?? [];
@endphp

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('V3 contracts (user + admin already pointed here)') }}</h5>
    <p class="mb-1 small"><strong>Multisig V3:</strong> <code class="user-select-all">{{ $multisig }}</code></p>
    <p class="mb-1 small"><strong>RaceCoin:</strong> <code class="user-select-all">{{ $race_token }}</code></p>
    <p class="mb-1 small"><strong>SwapController:</strong> <code class="user-select-all">{{ $swap_controller }}</code></p>
    <p class="mb-1 small"><strong>InternalSwap:</strong> <code class="user-select-all">{{ $internal_swap }}</code></p>
    <p class="mb-1 small"><strong>IncomeModule:</strong> <code class="user-select-all">{{ $income_module }}</code></p>
    <p class="mb-1 small"><strong>Poster EOA:</strong> <code class="user-select-all">{{ $poster ?: '— set RACE_INCOME_MINTER_ADDRESS' }}</code></p>
    <p class="mb-0 small text-muted">{{ __('Purane coins / old balances yahan migrate nahi ho rahe — sirf naya stack wire.') }}</p>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live check') }}</h5>
    <p class="mb-1 small"><strong>incomeModule wired:</strong>
        @if ($live['income_module_wired'] === true) <span class="text-success">yes</span>
        @elseif ($live['income_module_wired'] === false) <span class="text-danger">no</span>
        @else — @endif
    </p>
    <p class="mb-1 small"><strong>tradeGateway:</strong> <code>{{ $live['trade_gateway'] ?? '—' }}</code></p>
    <p class="mb-1 small"><strong>internal executor:</strong> <code>{{ $live['executor'] ?? '—' }}</code></p>
    <p class="mb-1 small"><strong>isPoster:</strong>
        @if ($live['is_poster'] === true) <span class="text-success">true</span>
        @elseif ($live['is_poster'] === false) <span class="text-danger">false</span>
        @else — @endif
    </p>
    <p class="mb-0 small"><strong>mint-on-withdraw env:</strong>
        @if (!empty($mint_on_withdraw)) <span class="text-success">ON</span> @else <span class="text-warning">OFF</span> @endif
    </p>
    @if (!empty($live['error']))
        <p class="small text-danger mt-2 mb-0">{{ $live['error'] }}</p>
    @endif
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Kaise use karein (3 wallets)') }}</h5>
    <ol class="small mb-2">
        <li>{{ __('TokenPocket / MetaMask se Multisig signer wallet connect karo (5 mein se).') }}</li>
        <li>{{ __('Har step pe: 1) Submit — 2) Confirm (alag-alag 3 signers) — 3) Execute.') }}</li>
        <li>{{ __('V3 TIMELOCK=0 — 3 confirms ke baad turant Execute.') }}</li>
        <li>{{ __('Neeche Refresh dabao status dekhne ke liye.') }}</li>
    </ol>
    <p class="small mb-1"><strong>{{ __('Signers') }}:</strong></p>
    <ul class="small mb-0">
        @foreach ($signers as $s)
            <li><code class="user-select-all">{{ $s }}</code></li>
        @endforeach
    </ul>
</div>

<p class="small mb-2" id="v3-ms-status"></p>

@foreach ($steps as $step)
<div class="bg-white rounded shadow-sm p-4 mb-3 v3-ms-step"
     data-step-id="{{ $step['id'] }}"
     data-target="{{ $step['target'] }}"
     data-calldata="{{ $step['calldata'] }}">
    <h5 class="mb-1">{{ $step['title'] }}</h5>
    <p class="small text-muted mb-2">{{ $step['hint'] }}</p>
    <p class="small mb-1"><strong>Target:</strong> <code class="user-select-all">{{ $step['target'] }}</code></p>
    <p class="small mb-2" style="word-break:break-all"><strong>Data:</strong> <code class="user-select-all">{{ $step['calldata'] }}</code></p>
    <p class="small mb-2">
        <strong>Op id:</strong>
        <span class="fs-5 fw-bold user-select-all v3-ms-opid">—</span>
        <span class="ms-2 small text-muted v3-ms-meta"></span>
    </p>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-success btn-sm v3-ms-submit">{{ __('1. Submit') }}</button>
        <button type="button" class="btn btn-outline-success btn-sm v3-ms-confirm">{{ __('2. Confirm') }}</button>
        <button type="button" class="btn btn-primary btn-sm v3-ms-execute">{{ __('3. Execute') }}</button>
    </div>
</div>
@endforeach

@if (count($steps) === 0)
<div class="alert alert-warning">{{ __('.env mein RaceCoin / Controller / Internal / Module addresses missing hain.') }}</div>
@endif

<div class="mb-4">
    <a class="btn btn-outline-primary" href="{{ url()->current() }}">{{ __('Refresh status') }}</a>
</div>

<script>
(function () {
    const multiSig = String(@json($multisig ?? '') || '').toLowerCase();
    const chainId = Number(@json($chain_id ?? 56));
    const signers = (@json($signers ?? [])).map((s) => String(s).toLowerCase());

    // RaceMultiSigV3
    const SEL = {
        submit: '7f596f15',
        confirm: 'fc4ce362',
        execute: '0e70306d',
        operationCount: '0x23d3c142',
        isSigner: '0x7df73e27',
    };

    const statusEl = document.getElementById('v3-ms-status');
    function setStatus(msg) { if (statusEl) statusEl.textContent = msg || ''; }

    function padAddr(addr) {
        return String(addr).toLowerCase().replace(/^0x/, '').padStart(64, '0');
    }
    function padUint(dec) {
        return BigInt(dec).toString(16).padStart(64, '0');
    }
    function encodeSubmit(to, innerData) {
        const raw = String(innerData || '').replace(/^0x/, '');
        const padBytes = (32 - ((raw.length / 2) % 32)) % 32;
        return '0x' + SEL.submit + padAddr(to) + padUint(0) + padUint(96) + padUint(raw.length / 2) + raw + '00'.repeat(padBytes);
    }
    function encodeConfirm(id) { return '0x' + SEL.confirm + padUint(id); }
    function encodeExecute(id) { return '0x' + SEL.execute + padUint(id); }

    function storageKey(stepId) { return 'race.v3.ms.' + stepId + '.opId'; }

    async function ethCall(to, data) {
        return window.ethereum.request({ method: 'eth_call', params: [{ to, data }, 'latest'] });
    }

    async function waitReceipt(hash) {
        for (let i = 0; i < 45; i++) {
            const receipt = await window.ethereum.request({ method: 'eth_getTransactionReceipt', params: [hash] });
            if (receipt && receipt.blockNumber) {
                if (receipt.status === '0x0') throw new Error('Reverted: ' + hash);
                return receipt;
            }
            await new Promise((r) => setTimeout(r, 2500));
        }
        throw new Error('Not mined yet: ' + hash);
    }

    async function connectSigner() {
        if (!window.ethereum) throw new Error('Open in TokenPocket / MetaMask DApp browser.');
        if (!multiSig) throw new Error('Multisig missing.');
        const accounts = await window.ethereum.request({ method: 'eth_requestAccounts' });
        const from = (accounts[0] || '').toLowerCase();
        const liveChain = await window.ethereum.request({ method: 'eth_chainId' });
        if (Number(liveChain) !== chainId) {
            await window.ethereum.request({
                method: 'wallet_switchEthereumChain',
                params: [{ chainId: '0x' + chainId.toString(16) }],
            });
        }
        const ok = await ethCall(multiSig, SEL.isSigner + padAddr(from));
        const isSigner = BigInt(ok || '0x0') === 1n;
        if (!isSigner) {
            throw new Error('Connected wallet is not a Multisig signer: ' + from);
        }
        return from;
    }

    async function send(from, data) {
        const hash = await window.ethereum.request({
            method: 'eth_sendTransaction',
            params: [{ from, to: multiSig, data, value: '0x0' }],
        });
        setStatus('Tx sent: ' + hash);
        await waitReceipt(hash);
        return hash;
    }

    async function latestOpId() {
        const hex = await ethCall(multiSig, SEL.operationCount);
        const count = Number(BigInt(hex || '0x0'));
        if (count < 1) throw new Error('No Multisig ops yet.');
        return String(count - 1);
    }

    document.querySelectorAll('.v3-ms-step').forEach((card) => {
        const stepId = card.getAttribute('data-step-id');
        const target = (card.getAttribute('data-target') || '').toLowerCase();
        const calldata = (card.getAttribute('data-calldata') || '').toLowerCase();
        const opEl = card.querySelector('.v3-ms-opid');
        const metaEl = card.querySelector('.v3-ms-meta');

        try {
            const saved = localStorage.getItem(storageKey(stepId));
            if (saved && opEl) opEl.textContent = saved;
        } catch (e) {}

        function showOp(id) {
            if (opEl) opEl.textContent = String(id);
            try { localStorage.setItem(storageKey(stepId), String(id)); } catch (e) {}
        }

        card.querySelector('.v3-ms-submit')?.addEventListener('click', async () => {
            try {
                setStatus('Connecting…');
                const from = await connectSigner();
                setStatus('Submitting ' + stepId + '…');
                await send(from, encodeSubmit(target, calldata));
                const id = await latestOpId();
                showOp(id);
                if (metaEl) metaEl.textContent = '(submitted — ab 3 Confirm)';
                setStatus('Submitted op #' + id + '. Same/other signers: Confirm.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });

        card.querySelector('.v3-ms-confirm')?.addEventListener('click', async () => {
            try {
                const from = await connectSigner();
                let id = (opEl?.textContent || '').trim();
                if (!/^\d+$/.test(id)) {
                    id = await latestOpId();
                    showOp(id);
                }
                setStatus('Confirming op #' + id + '…');
                await send(from, encodeConfirm(id));
                if (metaEl) metaEl.textContent = '(confirmed by ' + from.slice(0, 8) + '…)';
                setStatus('Confirmed op #' + id + '. Need 3 unique confirms, then Execute.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });

        card.querySelector('.v3-ms-execute')?.addEventListener('click', async () => {
            try {
                const from = await connectSigner();
                let id = (opEl?.textContent || '').trim();
                if (!/^\d+$/.test(id)) throw new Error('Op id missing — Submit/Confirm pehle.');
                setStatus('Executing op #' + id + '…');
                await send(from, encodeExecute(id));
                if (metaEl) metaEl.textContent = '(executed ✔)';
                setStatus('Executed op #' + id + '. Refresh page for live check.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });
    });
})();
</script>

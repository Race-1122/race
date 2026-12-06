@php
    $ready = !empty($transfer_calldata) && !empty($race_token) && !empty($multisig_contract);
@endphp

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live status') }}</h5>
    <p class="mb-1 small"><strong>{{ __('Multisig V3') }}:</strong>
        <code class="user-select-all">{{ $multisig_contract ?? '' }}</code>
    </p>
    <p class="mb-1 small"><strong>{{ __('RaceCoin') }}:</strong>
        <code class="user-select-all">{{ $race_token ?? '' }}</code>
    </p>
    <p class="mb-1 small"><strong>{{ __('Multisig RACE balance') }}:</strong>
        @if ($multisig_balance_race !== null)
            <span class="fw-bold">{{ $multisig_balance_race }}</span> RACE
            <span class="text-muted">(wei <code class="user-select-all">{{ $multisig_balance_wei }}</code>)</span>
        @else
            <span class="text-muted">—</span>
        @endif
    </p>
    @if (!empty($rpc_error))
        <p class="small text-danger mt-2 mb-0">{{ __('RPC') }}: {{ $rpc_error }}</p>
    @endif
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('What this does') }}</h5>
    <ol class="small mb-0">
        <li>{{ __('Multisig holds RACE. There is no MetaMask “Withdraw” on the Multisig address.') }}</li>
        <li>{{ __('3 Multisig signers: Submit → Confirm → Execute RaceCoin.transfer(to, amount).') }}</li>
        <li>{{ __('V3 TIMELOCK = 0 — after 3 confirms, Execute immediately.') }}</li>
        <li>{{ __('Default below: 10,000,000 RACE → deployer wallet. Change fields then Rebuild if needed.') }}</li>
    </ol>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-3">{{ __('Transfer form') }}</h5>
    <form method="get" action="{{ url()->current() }}" class="row g-3">
        <div class="col-md-8">
            <label class="form-label small">{{ __('Destination wallet') }}</label>
            <input type="text" name="to" class="form-control font-monospace"
                   value="{{ $default_to ?? '' }}"
                   pattern="0x[a-fA-F0-9]{40}" required>
        </div>
        <div class="col-md-4">
            <label class="form-label small">{{ __('Amount (RACE)') }}</label>
            <input type="text" name="amount" class="form-control"
                   value="{{ $default_amount_race ?? '10000000' }}" required>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('Rebuild calldata') }}</button>
            <a class="btn btn-outline-secondary btn-sm" href="{{ url()->current() }}">{{ __('Reset 10M default') }}</a>
        </div>
    </form>
</div>

@if ($ready)
<div class="bg-white rounded shadow-sm p-4 mb-3" id="ms-race-withdraw-card"
     data-target="{{ $race_token }}"
     data-calldata="{{ $transfer_calldata }}">
    <h5 class="mb-2">{{ __('Multisig — RaceCoin.transfer') }}</h5>
    <p class="small mb-1">
        {{ __('Inner call') }}:
        <code>transfer({{ $default_to }}, {{ $default_amount_race }} RACE)</code>
    </p>
    <p class="small mb-1"><strong>Wei:</strong> <code class="user-select-all">{{ $amount_wei }}</code></p>
    <p class="small mb-3" style="word-break:break-all">
        <strong>Data:</strong> <code class="user-select-all">{{ $transfer_calldata }}</code>
    </p>
    <ol class="small mb-3">
        <li>{{ __('Open this page in TokenPocket / MetaMask with a Multisig signer (1 of 5).') }}</li>
        <li>{{ __('1. Submit — transaction To address must be Multisig.') }}</li>
        <li>{{ __('2. Confirm — two more distinct signers (3 total).') }}</li>
        <li>{{ __('3. Execute — RACE leaves Multisig to destination.') }}</li>
    </ol>
    <p class="small mb-2"><strong>{{ __('Signers') }}:</strong></p>
    <ul class="small mb-3">
        @foreach ($multisig_signers ?? [] as $signer)
            <li><code class="user-select-all">{{ $signer }}</code></li>
        @endforeach
    </ul>

    <p class="small mb-2" id="ms-race-status"></p>
    <p class="small mb-3">
        <strong>{{ __('Op id') }}:</strong>
        <span class="fs-4 fw-bold user-select-all" id="ms-race-opid">—</span>
        <span class="ms-2 small text-muted" id="ms-race-meta"></span>
    </p>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-success" id="ms-race-submit">{{ __('1. Submit transfer') }}</button>
        <button type="button" class="btn btn-outline-success" id="ms-race-confirm">{{ __('2. Confirm') }}</button>
        <button type="button" class="btn btn-primary" id="ms-race-execute">{{ __('3. Execute') }}</button>
        <a class="btn btn-outline-primary" href="{{ url()->current() }}?to={{ urlencode($default_to) }}&amount={{ urlencode($default_amount_race) }}">{{ __('Refresh balance') }}</a>
    </div>
</div>
@endif

<script>
(function () {
    const multiSig = String(@json($multisig_contract ?? '') || '').toLowerCase();
    const raceToken = String(@json($race_token ?? '') || '').toLowerCase();
    const calldata = String(@json($transfer_calldata ?? '') || '').toLowerCase();
    const chainId = Number(@json($chain_id ?? 56));
    const signers = (@json($multisig_signers ?? [])).map((s) => String(s).toLowerCase());
    const storageKey = 'race.v3.ms.raceTransfer.opId';

    // RaceMultiSigV3
    const SEL = {
        submit: '7f596f15',
        confirm: 'fc4ce362',
        execute: '0e70306d',
        operationCount: '0x23d3c142',
        isSigner: '0x7df73e27',
    };

    const statusEl = document.getElementById('ms-race-status');
    const opEl = document.getElementById('ms-race-opid');
    const metaEl = document.getElementById('ms-race-meta');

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

    function showOp(id) {
        if (opEl) opEl.textContent = String(id);
        try { localStorage.setItem(storageKey, String(id)); } catch (e) {}
    }
    try {
        const saved = localStorage.getItem(storageKey);
        if (saved && opEl) opEl.textContent = saved;
    } catch (e) {}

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
        if (!raceToken || !calldata) throw new Error('Rebuild calldata first.');
        const accounts = await window.ethereum.request({ method: 'eth_requestAccounts' });
        const from = (accounts[0] || '').toLowerCase();
        const liveChain = await window.ethereum.request({ method: 'eth_chainId' });
        if (Number(liveChain) !== chainId) {
            await window.ethereum.request({
                method: 'wallet_switchEthereumChain',
                params: [{ chainId: '0x' + chainId.toString(16) }],
            });
        }
        if (signers.length && !signers.includes(from)) {
            throw new Error('Wrong wallet. Use one of the 5 Multisig signers.');
        }
        const ok = await ethCall(multiSig, SEL.isSigner + padAddr(from));
        if (BigInt(ok || '0x0') !== 1n) {
            throw new Error('Not a Multisig signer on-chain: ' + from);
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

    const submitBtn = document.getElementById('ms-race-submit');
    const confirmBtn = document.getElementById('ms-race-confirm');
    const executeBtn = document.getElementById('ms-race-execute');

    if (submitBtn) {
        submitBtn.addEventListener('click', async () => {
            try {
                const from = await connectSigner();
                setStatus('Submitting RaceCoin.transfer via Multisig…');
                await send(from, encodeSubmit(raceToken, calldata));
                const id = await latestOpId();
                showOp(id);
                if (metaEl) metaEl.textContent = '(submitted — need 3 Confirm)';
                setStatus('Submitted op #' + id + '. Other signers: Confirm.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });
    }
    if (confirmBtn) {
        confirmBtn.addEventListener('click', async () => {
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
    }
    if (executeBtn) {
        executeBtn.addEventListener('click', async () => {
            try {
                const from = await connectSigner();
                let id = (opEl?.textContent || '').trim();
                if (!/^\d+$/.test(id)) throw new Error('Op id missing — Submit/Confirm first.');
                setStatus('Executing op #' + id + '…');
                await send(from, encodeExecute(id));
                if (metaEl) metaEl.textContent = '(executed ✔)';
                setStatus('Executed op #' + id + '. Refresh balance — RACE should leave Multisig.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });
    }
})();
</script>

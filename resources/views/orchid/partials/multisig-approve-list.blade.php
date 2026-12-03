{{-- Shared Multisig V3: Submit → Confirm → Execute list --}}
@php
    $ops = $ops ?? [];
    $multisig = $multisig ?? '';
    $signers = $signers ?? [];
    $chainId = (int) ($chain_id ?? 56);
    $storagePrefix = $storage_prefix ?? 'race.ms.ops';
@endphp

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Multisig approve (3-of-5)') }}</h5>
    <ol class="small mb-2">
        <li>{{ __('Sirf Multisig signer wallet connect karo (5 mein se).') }}</li>
        <li>{{ __('Wallet A: Submit dabao (auto Confirm bhi ho jayega = 1/3).') }}</li>
        <li>{{ __('Wallet B + Wallet C: sirf Confirm dabao — naya Submit mat karo. Same Op id pe.') }}</li>
        <li>{{ __('Jab 3/3 confirms hon, kisi bhi signer se Execute. Ek wallet akela Execute nahi kar sakta.') }}</li>
    </ol>
    <p class="small text-danger mb-2">{{ __('Error “need 3” = abhi 3 unique confirms nahi hue. Purane incomplete ops ignore karke naya Prepare + ek hi Op use karo.') }}</p>
    <p class="small mb-1"><strong>Multisig:</strong> <code class="user-select-all">{{ $multisig }}</code></p>
    <p class="small mb-1"><strong>{{ __('Signers') }}:</strong></p>
    <ul class="small mb-0">
        @foreach ($signers as $s)
            <li><code class="user-select-all">{{ $s }}</code></li>
        @endforeach
    </ul>
</div>

<p class="small mb-2 text-muted" id="ms-ops-status"></p>

@forelse ($ops as $op)
<div class="bg-white rounded shadow-sm p-4 mb-3 ms-op-card"
     data-op-id="{{ $op['id'] }}"
     data-target="{{ $op['target'] }}"
     data-calldata="{{ $op['calldata'] }}"
     data-value="{{ $op['value'] ?? '0' }}">
    <h5 class="mb-1">{{ $op['title'] }}</h5>
    @if (!empty($op['hint']))
        <p class="small text-muted mb-2">{{ $op['hint'] }}</p>
    @endif
    <p class="small mb-1"><strong>Target:</strong> <code class="user-select-all">{{ $op['target'] }}</code></p>
    @if (($op['value'] ?? '0') !== '0' && ($op['value'] ?? '0') !== '')
        <p class="small mb-1"><strong>BNB value (wei):</strong> <code class="user-select-all">{{ $op['value'] }}</code></p>
    @endif
    <p class="small mb-2" style="word-break:break-all"><strong>Data:</strong> <code class="user-select-all">{{ $op['calldata'] ?: '0x' }}</code></p>
    <p class="small mb-2">
        <strong>Op id:</strong>
        <span class="fs-5 fw-bold user-select-all ms-opid">—</span>
        <span class="ms-2 small text-muted ms-meta"></span>
    </p>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-success btn-sm ms-submit">{{ __('1. Submit') }}</button>
        <button type="button" class="btn btn-outline-success btn-sm ms-confirm">{{ __('2. Confirm') }}</button>
        <button type="button" class="btn btn-primary btn-sm ms-execute">{{ __('3. Execute') }}</button>
    </div>
</div>
@empty
<div class="alert alert-warning">{{ __('Is page pe abhi koi Multisig op nahi — pehle form bharo / addresses check karo.') }}</div>
@endforelse

<script>
(function () {
    const multiSig = String(@json($multisig) || '').toLowerCase();
    const chainId = Number(@json($chainId));
    const storagePrefix = String(@json($storagePrefix));

    const SEL = {
        submit: '7f596f15',
        confirm: 'fc4ce362',
        execute: '0e70306d',
        operationCount: '0x23d3c142',
        isSigner: '0x7df73e27',
    };

    const statusEl = document.getElementById('ms-ops-status');
    function setStatus(msg) { if (statusEl) statusEl.textContent = msg || ''; }

    function padAddr(addr) {
        return String(addr).toLowerCase().replace(/^0x/, '').padStart(64, '0');
    }
    function padUint(dec) {
        return BigInt(dec || 0).toString(16).padStart(64, '0');
    }
    function encodeSubmit(to, valueWei, innerData) {
        const raw = String(innerData || '0x').replace(/^0x/, '');
        const padBytes = (32 - ((raw.length / 2) % 32)) % 32;
        return '0x' + SEL.submit + padAddr(to) + padUint(valueWei || 0) + padUint(96)
            + padUint(raw.length / 2) + raw + '00'.repeat(padBytes);
    }
    function encodeConfirm(id) { return '0x' + SEL.confirm + padUint(id); }
    function encodeExecute(id) { return '0x' + SEL.execute + padUint(id); }
    function storageKey(opId) { return storagePrefix + '.' + opId + '.opId'; }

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
        if (BigInt(ok || '0x0') !== 1n) {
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

    document.querySelectorAll('.ms-op-card').forEach((card) => {
        const opKey = card.getAttribute('data-op-id');
        const target = (card.getAttribute('data-target') || '').toLowerCase();
        const calldata = (card.getAttribute('data-calldata') || '0x').toLowerCase();
        const valueWei = String(card.getAttribute('data-value') || '0');
        const opEl = card.querySelector('.ms-opid');
        const metaEl = card.querySelector('.ms-meta');

        try {
            const saved = localStorage.getItem(storageKey(opKey));
            if (saved && opEl) opEl.textContent = saved;
        } catch (e) {}

        function showOp(id) {
            if (opEl) opEl.textContent = String(id);
            try { localStorage.setItem(storageKey(opKey), String(id)); } catch (e) {}
        }

        card.querySelector('.ms-submit')?.addEventListener('click', async () => {
            try {
                const from = await connectSigner();
                setStatus('Submitting ' + opKey + '…');
                await send(from, encodeSubmit(target, valueWei, calldata === '0x' ? '' : calldata));
                const id = await latestOpId();
                showOp(id);
                // V3 submit does NOT auto-approve — confirm once with same wallet (= 1/3).
                setStatus('Auto-confirming op #' + id + ' as submitter (1/3)…');
                await send(from, encodeConfirm(id));
                if (metaEl) metaEl.textContent = '(1/3 — ab 2 AUR signers sirf Confirm)';
                setStatus('Op #' + id + ' = 1/3. Do dusre Multisig wallets se sirf Confirm, phir Execute.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });

        card.querySelector('.ms-confirm')?.addEventListener('click', async () => {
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
                setStatus('Confirmed op #' + id + '. Need 3 unique, then Execute.');
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });

        card.querySelector('.ms-execute')?.addEventListener('click', async () => {
            try {
                const from = await connectSigner();
                let id = (opEl?.textContent || '').trim();
                if (!/^\d+$/.test(id)) throw new Error('Op id missing — pehle Submit/Confirm.');
                setStatus('Executing op #' + id + '…');
                await send(from, encodeExecute(id));
                if (metaEl) metaEl.textContent = '(executed ✔)';
                setStatus('Executed op #' + id);
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });
    });
})();
</script>

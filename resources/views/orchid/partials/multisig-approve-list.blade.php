{{-- Shared Multisig V3: guided Submit → Confirm → Execute --}}
@php
    $ops = $ops ?? [];
    $multisig = $multisig ?? '';
    $signers = $signers ?? [];
    $chainId = (int) ($chain_id ?? 56);
    $storagePrefix = $storage_prefix ?? 'race.ms.ops';
@endphp

<style>
.ms-guide-box { border: 2px solid #0d6efd; background: #e7f1ff; }
.ms-guide-box.ms-warn { border-color: #fd7e14; background: #fff3e6; }
.ms-guide-box.ms-ok { border-color: #198754; background: #e8f6ee; }
.ms-step-pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700; margin-right:6px; background:#dee2e6; color:#495057; }
.ms-step-pill.active { background:#0d6efd; color:#fff; box-shadow:0 0 0 3px rgba(13,110,253,.25); }
.ms-step-pill.done { background:#198754; color:#fff; }
.ms-btn-next { outline:3px solid #ffc107 !important; box-shadow:0 0 0 4px rgba(255,193,7,.35); transform:scale(1.03); }
.ms-btn-wait { opacity:.45; }
</style>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Kaise chalega (simple)') }}</h5>
    <table class="table table-sm table-bordered small mb-3">
        <thead>
            <tr>
                <th>{{ __('Button') }}</th>
                <th>{{ __('Kitni baar / kaun') }}</th>
                <th>{{ __('Kya hota hai') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>1. Submit</strong></td>
                <td>{{ __('Sirf 1 baar — Wallet A') }}</td>
                <td>{{ __('Naya Multisig op banega + auto Confirm = 1/3. Dobara Submit mat dabao.') }}</td>
            </tr>
            <tr>
                <td><strong>2. Confirm</strong></td>
                <td>{{ __('Aur 2 baar — Wallet B phir Wallet C') }}</td>
                <td>{{ __('Same Op id pe. Har naya signer ek Confirm. Total 3 unique = ready.') }}</td>
            </tr>
            <tr>
                <td><strong>3. Execute</strong></td>
                <td>{{ __('1 baar — jab 3/3 ho') }}</td>
                <td>{{ __('Tabhi dabao. Pehle dabaya to error “need 3” aayega.') }}</td>
            </tr>
        </tbody>
    </table>
    <p class="small text-danger mb-2">
        {{ __('Ek wallet akela complete NAHI kar sakta. 3 alag Multisig signers chahiye. Purane incomplete Op ignore karke naya Prepare + ek hi card use karo.') }}
    </p>
    <p class="small mb-1"><strong>Multisig:</strong> <code class="user-select-all">{{ $multisig }}</code></p>
    <p class="small mb-1"><strong>{{ __('Signers (3 of these)') }}:</strong></p>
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

    <div class="rounded p-3 mb-3 ms-guide-box ms-guide">
        <div class="mb-2 ms-pills">
            <span class="ms-step-pill ms-pill-submit active">1 Submit</span>
            <span class="ms-step-pill ms-pill-confirm">2 Confirm (×2 aur)</span>
            <span class="ms-step-pill ms-pill-execute">3 Execute</span>
        </div>
        <p class="mb-1 fw-bold ms-next-title">{{ __('ABHI YE CLICK KARO → 1. Submit') }}</p>
        <p class="small mb-0 ms-next-detail">{{ __('Wallet A connect karke pehla button dabao. Submit ke baad auto Confirm ho jayega (1/3).') }}</p>
        <p class="small mt-2 mb-0"><strong>Progress:</strong> <span class="ms-progress">0/3 confirms · Execute band</span></p>
    </div>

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
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <button type="button" class="btn btn-success btn-sm ms-submit ms-btn-next">{{ __('1. Submit (Wallet A — 1 baar)') }}</button>
        <button type="button" class="btn btn-outline-success btn-sm ms-confirm ms-btn-wait">{{ __('2. Confirm (Wallet B/C)') }}</button>
        <button type="button" class="btn btn-primary btn-sm ms-execute ms-btn-wait" disabled>{{ __('3. Execute (sirf 3/3 ke baad)') }}</button>
        <button type="button" class="btn btn-outline-secondary btn-sm ms-reset-guide">{{ __('Guide reset') }}</button>
    </div>
</div>
@empty
<div class="alert alert-warning">{{ __('Is page pe abhi koi Multisig op nahi — pehle form bharo / Prepare dabao / addresses check karo.') }}</div>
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
        approvalCount: '0x6a407888', // may differ — we track local + optional chain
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
    function storageKey(opKey) { return storagePrefix + '.' + opKey; }
    function loadState(opKey) {
        try {
            return JSON.parse(localStorage.getItem(storageKey(opKey)) || '{}') || {};
        } catch (e) { return {}; }
    }
    function saveState(opKey, state) {
        try { localStorage.setItem(storageKey(opKey), JSON.stringify(state)); } catch (e) {}
    }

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
            throw new Error('Connected wallet Multisig signer nahi hai: ' + from);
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

    function applyGuide(card, state) {
        const confirms = Number(state.confirms || 0);
        const executed = !!state.executed;
        const guide = card.querySelector('.ms-guide');
        const title = card.querySelector('.ms-next-title');
        const detail = card.querySelector('.ms-next-detail');
        const progress = card.querySelector('.ms-progress');
        const metaEl = card.querySelector('.ms-meta');
        const btnSubmit = card.querySelector('.ms-submit');
        const btnConfirm = card.querySelector('.ms-confirm');
        const btnExecute = card.querySelector('.ms-execute');
        const pillS = card.querySelector('.ms-pill-submit');
        const pillC = card.querySelector('.ms-pill-confirm');
        const pillE = card.querySelector('.ms-pill-execute');

        [btnSubmit, btnConfirm, btnExecute].forEach((b) => {
            b?.classList.remove('ms-btn-next', 'ms-btn-wait');
            if (b) b.disabled = false;
        });
        [pillS, pillC, pillE].forEach((p) => p?.classList.remove('active', 'done'));
        guide?.classList.remove('ms-warn', 'ms-ok');

        if (executed) {
            guide?.classList.add('ms-ok');
            pillS?.classList.add('done');
            pillC?.classList.add('done');
            pillE?.classList.add('done');
            if (title) title.textContent = 'HO GAYA ✔ Execute complete';
            if (detail) detail.textContent = 'Is op ka kaam chain pe complete hai. Naya kaam ke liye naya Prepare karo.';
            if (progress) progress.textContent = '3/3 · Executed';
            if (metaEl) metaEl.textContent = '(executed ✔)';
            btnSubmit?.classList.add('ms-btn-wait');
            btnConfirm?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (btnSubmit) btnSubmit.disabled = true;
            if (btnConfirm) btnConfirm.disabled = true;
            if (btnExecute) btnExecute.disabled = true;
            return;
        }

        if (confirms <= 0) {
            pillS?.classList.add('active');
            if (title) title.textContent = 'ABHI YE CLICK KARO → 1. Submit (Wallet A)';
            if (detail) detail.textContent = 'Sirf ek baar. Submit ke baad system auto Confirm karega = 1/3. Phir Wallet B/C se Confirm.';
            if (progress) progress.textContent = '0/3 confirms · Execute mat dabao';
            btnSubmit?.classList.add('ms-btn-next');
            btnConfirm?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (btnExecute) btnExecute.disabled = true;
            if (metaEl) metaEl.textContent = '(start: pehle Submit)';
            return;
        }

        if (confirms === 1) {
            guide?.classList.add('ms-warn');
            pillS?.classList.add('done');
            pillC?.classList.add('active');
            if (title) title.textContent = 'ABHI YE CLICK KARO → 2. Confirm (Wallet B — alag signer)';
            if (detail) detail.textContent = 'Wallet A hatao. Dusra Multisig signer connect karo. Sirf Confirm. Submit DOBARA MAT dabao.';
            if (progress) progress.textContent = '1/3 confirms · abhi Execute mat dabao';
            btnConfirm?.classList.add('ms-btn-next');
            btnSubmit?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (btnSubmit) btnSubmit.disabled = true;
            if (btnExecute) btnExecute.disabled = true;
            if (metaEl) metaEl.textContent = '(1/3 — Wallet B Confirm)';
            return;
        }

        if (confirms === 2) {
            guide?.classList.add('ms-warn');
            pillS?.classList.add('done');
            pillC?.classList.add('active');
            if (title) title.textContent = 'ABHI YE CLICK KARO → 2. Confirm (Wallet C — teesra signer)';
            if (detail) detail.textContent = 'Teesra alag Multisig wallet connect karo. Sirf Confirm. Same Op id. Submit mat dabao.';
            if (progress) progress.textContent = '2/3 confirms · Execute abhi bhi mat dabao';
            btnConfirm?.classList.add('ms-btn-next');
            btnSubmit?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (btnSubmit) btnSubmit.disabled = true;
            if (btnExecute) btnExecute.disabled = true;
            if (metaEl) metaEl.textContent = '(2/3 — Wallet C Confirm)';
            return;
        }

        // confirms >= 3
        pillS?.classList.add('done');
        pillC?.classList.add('done');
        pillE?.classList.add('active');
        guide?.classList.add('ms-ok');
        if (title) title.textContent = 'ABHI YE CLICK KARO → 3. Execute';
        if (detail) detail.textContent = '3/3 ho chuka. Kisi bhi Multisig signer se Execute dabao — tabhi funds/action complete hoga.';
        if (progress) progress.textContent = '3/3 confirms · Execute ready';
        btnExecute?.classList.add('ms-btn-next');
        btnSubmit?.classList.add('ms-btn-wait');
        btnConfirm?.classList.add('ms-btn-wait');
        if (btnSubmit) btnSubmit.disabled = true;
        if (metaEl) metaEl.textContent = '(3/3 — Execute now)';
    }

    document.querySelectorAll('.ms-op-card').forEach((card) => {
        const opKey = card.getAttribute('data-op-id');
        const target = (card.getAttribute('data-target') || '').toLowerCase();
        const calldata = (card.getAttribute('data-calldata') || '0x').toLowerCase();
        const valueWei = String(card.getAttribute('data-value') || '0');
        const opEl = card.querySelector('.ms-opid');

        let state = loadState(opKey);
        if (state.chainOpId && opEl) opEl.textContent = String(state.chainOpId);
        applyGuide(card, state);

        function showOp(id) {
            if (opEl) opEl.textContent = String(id);
            state.chainOpId = String(id);
            saveState(opKey, state);
        }
        function bump(confirms, extra) {
            state = Object.assign({}, state, extra || {}, { confirms: confirms });
            saveState(opKey, state);
            applyGuide(card, state);
        }

        card.querySelector('.ms-reset-guide')?.addEventListener('click', () => {
            state = {};
            saveState(opKey, state);
            if (opEl) opEl.textContent = '—';
            applyGuide(card, state);
            setStatus('Guide reset. Naya Submit se shuru karo.');
        });

        card.querySelector('.ms-submit')?.addEventListener('click', async () => {
            try {
                if ((state.confirms || 0) > 0 && !state.executed) {
                    throw new Error('Is op pe Submit pehle ho chuka. Ab dusre wallet se sirf Confirm dabao. (Naya Submit mat karo)');
                }
                const from = await connectSigner();
                setStatus('Step 1/3: Submit…');
                await send(from, encodeSubmit(target, valueWei, calldata === '0x' ? '' : calldata));
                const id = await latestOpId();
                showOp(id);
                setStatus('Step 1/3: Auto-Confirm (submitter)…');
                await send(from, encodeConfirm(id));
                bump(1, { submitter: from });
                setStatus('DONE Submit. ABHI: Wallet B se sirf CONFIRM dabao (Submit nahi).');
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
                if ((state.confirms || 0) <= 0) {
                    throw new Error('Pehle Wallet A se Submit karo.');
                }
                if (state.submitter && from === String(state.submitter).toLowerCase() && (state.confirms || 0) >= 1) {
                    throw new Error('Yeh Wallet A pehle confirm kar chuka. ALAG Multisig wallet connect karo (B ya C).');
                }
                if (Array.isArray(state.confirmedBy) && state.confirmedBy.includes(from)) {
                    throw new Error('Is wallet ne pehle Confirm kar diya. Teesra ALAG signer use karo.');
                }
                setStatus('Confirming op #' + id + '…');
                await send(from, encodeConfirm(id));
                const list = Array.isArray(state.confirmedBy) ? state.confirmedBy.slice() : [];
                if (state.submitter) list.push(String(state.submitter).toLowerCase());
                list.push(from);
                const unique = Array.from(new Set(list));
                const next = Math.min(3, Math.max(Number(state.confirms || 1) + 1, unique.length));
                bump(next, { confirmedBy: unique });
                if (next < 3) {
                    setStatus('Confirm OK (' + next + '/3). ABHI: agli ALAG Multisig wallet se sirf CONFIRM.');
                } else {
                    setStatus('3/3 ready. ABHI: EXECUTE dabao.');
                }
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });

        card.querySelector('.ms-execute')?.addEventListener('click', async () => {
            try {
                if ((state.confirms || 0) < 3) {
                    throw new Error('Execute abhi nahi. Pehle 3/3 Confirm chahiye. Abhi ' + (state.confirms || 0) + '/3. Error “need 3” yahi se aata hai.');
                }
                const from = await connectSigner();
                let id = (opEl?.textContent || '').trim();
                if (!/^\d+$/.test(id)) throw new Error('Op id missing.');
                setStatus('Executing op #' + id + '…');
                await send(from, encodeExecute(id));
                bump(3, { executed: true });
                setStatus('Execute SUCCESS ✔ Op #' + id);
            } catch (e) {
                setStatus(e.message || String(e));
            }
        });
    });
})();
</script>

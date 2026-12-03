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
        {{ __('Ek wallet akela complete NAHI kar sakta. 3 alag Multisig signers chahiye. Submit sirf 1 baar — phir same Op id pe Confirm ×2 → Execute. Naya Submit mat dabao.') }}
    </p>
    <p class="small text-danger mb-2">
        {{ __('Execute tabhi chalega jab chain pe 3/3 unique confirms hon. 1/3 ya 2/3 pe Execute revert / band — pehle ALAG wallets se Confirm.') }}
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
    <div class="input-group input-group-sm mb-3" style="max-width:280px">
        <span class="input-group-text">{{ __('Op id') }}</span>
        <input type="text" class="form-control ms-opid-input" inputmode="numeric" placeholder="e.g. 7" autocomplete="off">
        <button type="button" class="btn btn-outline-primary ms-sync-chain">{{ __('Chain sync') }}</button>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <button type="button" class="btn btn-success btn-sm ms-submit ms-btn-next">{{ __('1. Submit (Wallet A — 1 baar)') }}</button>
        <button type="button" class="btn btn-outline-success btn-sm ms-confirm ms-btn-wait">{{ __('2. Confirm (Wallet B/C)') }}</button>
        <button type="button" class="btn btn-primary btn-sm ms-execute ms-btn-wait">{{ __('3. Execute (3/3 ke baad)') }}</button>
        <button type="button" class="btn btn-outline-info btn-sm ms-find-op">{{ __('Find Op on chain') }}</button>
        <button type="button" class="btn btn-outline-secondary btn-sm ms-reset-guide">{{ __('Guide reset') }}</button>
    </div>
    <p class="small mt-2 mb-0 text-muted ms-signer-status"></p>
</div>
@empty
<div class="alert alert-warning">{{ __('Is page pe abhi koi Multisig op nahi — pehle form bharo / Prepare dabao / addresses check karo.') }}</div>
@endforelse

<script>
(function () {
    const multiSig = String(@json($multisig) || '').toLowerCase();
    const chainId = Number(@json($chainId));
    const storagePrefix = String(@json($storagePrefix));
    const knownSigners = (@json($signers) || []).map((s) => String(s).toLowerCase());
    const PUBLIC_RPC = 'https://bsc-dataseed.binance.org/';

    const SEL = {
        submit: '7f596f15',
        confirm: 'fc4ce362',
        execute: '0e70306d',
        operationCount: '0x23d3c142',
        isSigner: '0x7df73e27',
        approvalCount: '0x40ad01ea',
        hasApproved: '0x2358d5a8',
        getOperation: '0x202e3924',
    };

    const statusEl = document.getElementById('ms-ops-status');
    function setStatus(msg) {
        if (statusEl) statusEl.textContent = msg || '';
        if (msg) console.log('[multisig]', msg);
    }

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
        // Prefer public BSC RPC — wallet eth_call often POSTs to the admin page URL (405).
        try {
            const response = await fetch(PUBLIC_RPC, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    jsonrpc: '2.0',
                    id: 1,
                    method: 'eth_call',
                    params: [{ to, data }, 'latest'],
                }),
            });
            const payload = await response.json();
            if (payload?.error) throw new Error(payload.error.message || 'RPC eth_call failed');
            return payload?.result || '0x0';
        } catch (rpcErr) {
            if (!window.ethereum) throw rpcErr;
            return window.ethereum.request({ method: 'eth_call', params: [{ to, data }, 'latest'] });
        }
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
        if (!from) throw new Error('Wallet connect nahi hua.');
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
    async function chainApprovalCount(id) {
        const hex = await ethCall(multiSig, SEL.approvalCount + padUint(id));
        return Number(BigInt(hex || '0x0'));
    }
    async function chainHasApproved(id, addr) {
        const hex = await ethCall(multiSig, SEL.hasApproved + padUint(id) + padAddr(addr));
        return BigInt(hex || '0x0') === 1n;
    }
    async function chainExecuted(id) {
        try {
            const hex = await ethCall(multiSig, SEL.getOperation + padUint(id));
            const raw = String(hex || '').replace(/^0x/, '');
            // Head: kind,target,value,dataOffset,oldSigner,newSigner,requestId,beneficiary,reasonHash,amount,executed,...
            if (raw.length >= 64 * 11) {
                return BigInt('0x' + raw.slice(64 * 10, 64 * 11)) === 1n;
            }
        } catch (e) {}
        return false;
    }
    async function chainOpMatch(id, wantTarget, wantData) {
        try {
            const hex = await ethCall(multiSig, SEL.getOperation + padUint(id));
            const raw = String(hex || '').replace(/^0x/, '');
            if (raw.length < 64 * 4) return null;
            const target = ('0x' + raw.slice(64 * 1 + 24, 64 * 2)).toLowerCase();
            const dataOffset = Number(BigInt('0x' + raw.slice(64 * 3, 64 * 4)));
            const dataStart = dataOffset * 2;
            const dataLen = Number(BigInt('0x' + raw.slice(dataStart, dataStart + 64)));
            const dataHex = ('0x' + raw.slice(dataStart + 64, dataStart + 64 + dataLen * 2)).toLowerCase();
            const executed = raw.length >= 64 * 11
                ? BigInt('0x' + raw.slice(64 * 10, 64 * 11)) === 1n
                : false;
            const confirms = raw.length >= 64 * 12
                ? Number(BigInt('0x' + raw.slice(64 * 11, 64 * 12)))
                : 0;
            const okTarget = !wantTarget || target === wantTarget.toLowerCase();
            const okData = !wantData || dataHex === wantData.toLowerCase();
            return { target, dataHex, executed, confirms, match: okTarget && okData };
        } catch (e) {
            return null;
        }
    }
    async function findBestMatchingOp(wantTarget, wantData) {
        const latest = Number(await latestOpId());
        let best = null;
        const from = Math.max(0, latest - 40);
        for (let id = latest; id >= from; id--) {
            const info = await chainOpMatch(id, wantTarget, wantData);
            if (!info || !info.match || info.executed) continue;
            const count = await chainApprovalCount(id);
            if (!best || count > best.count || (count === best.count && id > best.id)) {
                best = { id: String(id), count, ...info };
            }
            if (count >= 3) break;
        }
        return best;
    }

    function applyGuide(card, state) {
        const confirms = Number(state.confirms || 0);
        const executed = !!state.executed;
        const guide = card.querySelector('.ms-guide');
        const title = card.querySelector('.ms-next-title');
        const detail = card.querySelector('.ms-next-detail');
        const progress = card.querySelector('.ms-progress');
        const metaEl = card.querySelector('.ms-meta');
        const signerStatus = card.querySelector('.ms-signer-status');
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
        if (signerStatus) {
            signerStatus.textContent = state.signerLine || '';
        }

        if (executed) {
            guide?.classList.add('ms-ok');
            pillS?.classList.add('done');
            pillC?.classList.add('done');
            pillE?.classList.add('done');
            if (title) title.textContent = 'HO GAYA ✔ Execute complete';
            if (detail) detail.textContent = 'Is op ka kaam chain pe complete hai.';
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

        // Execute ALWAYS clickable (except after executed) — chain pe check hoga.
        if (btnExecute) btnExecute.disabled = false;
        if (btnConfirm) btnConfirm.disabled = false;

        if (confirms <= 0) {
            pillS?.classList.add('active');
            if (title) title.textContent = 'ABHI YE CLICK KARO → 1. Submit (Wallet A)';
            if (detail) detail.textContent = 'Sirf ek baar. Submit ke baad Op id lock ho jayega. Dobara Submit mat dabao.';
            if (progress) progress.textContent = '0/3 confirms';
            btnSubmit?.classList.add('ms-btn-next');
            btnConfirm?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (metaEl) metaEl.textContent = '(start: pehle Submit)';
            return;
        }

        if (confirms === 1) {
            guide?.classList.add('ms-warn');
            pillS?.classList.add('done');
            pillC?.classList.add('active');
            if (title) title.textContent = 'ABHI → 2. Confirm (Wallet B — ALAG signer)';
            if (detail) detail.textContent = 'Same Op id. Submit DOBARA MAT. Pehle confirm wala wallet dobara Confirm nahi kar sakta.';
            if (progress) progress.textContent = '1/3 confirms · Execute abhi fail hoga (need 3)';
            btnConfirm?.classList.add('ms-btn-next');
            btnSubmit?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (btnSubmit) btnSubmit.disabled = true;
            if (metaEl) metaEl.textContent = '(1/3 — Wallet B Confirm)';
            return;
        }

        if (confirms === 2) {
            guide?.classList.add('ms-warn');
            pillS?.classList.add('done');
            pillC?.classList.add('active');
            if (title) title.textContent = 'ABHI → 2. Confirm (Wallet C — TEESRA alag signer)';
            if (detail) detail.textContent = 'Abhi 2/3. Execute isliye nahi chalega. Teesra DIFFERENT Multisig wallet se Confirm.';
            if (progress) progress.textContent = '2/3 confirms · Execute abhi fail hoga (need 3)';
            btnConfirm?.classList.add('ms-btn-next');
            btnSubmit?.classList.add('ms-btn-wait');
            btnExecute?.classList.add('ms-btn-wait');
            if (btnSubmit) btnSubmit.disabled = true;
            if (metaEl) metaEl.textContent = '(2/3 — Wallet C Confirm)';
            return;
        }

        // confirms >= 3
        pillS?.classList.add('done');
        pillC?.classList.add('done');
        pillE?.classList.add('active');
        guide?.classList.add('ms-ok');
        if (title) title.textContent = 'ABHI YE CLICK KARO → 3. Execute';
        if (detail) detail.textContent = 'Chain pe 3/3. Kisi bhi Multisig signer se Execute dabao.';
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
        const opInput = card.querySelector('.ms-opid-input');

        let state = loadState(opKey);
        if (state.chainOpId && opEl) opEl.textContent = String(state.chainOpId);
        if (state.chainOpId && opInput) opInput.value = String(state.chainOpId);
        applyGuide(card, state);

        function showOp(id) {
            const sid = String(id);
            if (opEl) opEl.textContent = sid;
            if (opInput) opInput.value = sid;
            state.chainOpId = sid;
            saveState(opKey, state);
        }
        function bump(confirms, extra) {
            state = Object.assign({}, state, extra || {}, { confirms: confirms });
            saveState(opKey, state);
            applyGuide(card, state);
        }
        function readOpIdFromUi() {
            const fromInput = (opInput?.value || '').trim();
            if (/^\d+$/.test(fromInput)) return fromInput;
            const fromLabel = (opEl?.textContent || '').trim();
            if (/^\d+$/.test(fromLabel) && fromLabel !== '—') return fromLabel;
            if (state.chainOpId && /^\d+$/.test(String(state.chainOpId))) return String(state.chainOpId);
            return '';
        }
        async function resolveOpId(allowLatestFallback) {
            let id = readOpIdFromUi();
            if (!/^\d+$/.test(id)) {
                if (!allowLatestFallback) {
                    throw new Error('Pehle Op id box me number daalo (ya Find Op / Submit). Galat latest Op Confirm mat karo.');
                }
                id = await latestOpId();
            }
            showOp(id);
            return id;
        }
        async function refreshSignerLine(id) {
            if (!knownSigners.length) return '';
            const parts = [];
            let yes = 0;
            for (const s of knownSigners) {
                const ok = await chainHasApproved(id, s);
                if (ok) yes += 1;
                parts.push((ok ? '✔' : '·') + ' ' + s.slice(0, 6) + '…' + s.slice(-4));
            }
            return yes + '/5 signers approved: ' + parts.join('  ');
        }
        async function syncFromChain(idOverride) {
            const id = idOverride || await resolveOpId(false);
            const [count, executed, signerLine] = await Promise.all([
                chainApprovalCount(id),
                chainExecuted(id),
                refreshSignerLine(id),
            ]);
            bump(executed ? 3 : Math.min(3, count), {
                chainOpId: id,
                executed: executed,
                signerLine: signerLine,
                syncedAt: Date.now(),
            });
            setStatus(
                'Chain sync Op #' + id + ' → ' + count + '/3 confirms'
                + (executed ? ' · EXECUTED' : (count < 3 ? ' · Execute ke liye ' + (3 - count) + ' aur ALAG Confirm' : ' · Execute ready'))
            );
            return { id, count, executed };
        }

        card.querySelector('.ms-reset-guide')?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            state = {};
            saveState(opKey, state);
            if (opEl) opEl.textContent = '—';
            if (opInput) opInput.value = '';
            applyGuide(card, state);
            setStatus('Guide reset. Naya Submit se shuru karo.');
        });

        card.querySelector('.ms-sync-chain')?.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            try {
                setStatus('Chain sync…');
                await syncFromChain();
            } catch (err) {
                setStatus(err.message || String(err));
            }
        });

        card.querySelector('.ms-find-op')?.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            try {
                setStatus('Chain pe matching Op dhoondh rahe hain…');
                const best = await findBestMatchingOp(target, calldata);
                if (!best) throw new Error('Is step ka pending Op nahi mila. Pehle Submit karo.');
                showOp(best.id);
                await syncFromChain(best.id);
                setStatus('Found Op #' + best.id + ' (' + best.count + '/3). Ab ALAG wallets se Confirm / Execute.');
            } catch (err) {
                setStatus(err.message || String(err));
            }
        });

        card.querySelector('.ms-submit')?.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            try {
                try {
                    const existingId = readOpIdFromUi();
                    if (existingId) {
                        const c = await chainApprovalCount(existingId);
                        const ex = await chainExecuted(existingId);
                        if (!ex && c > 0) {
                            await syncFromChain(existingId);
                            throw new Error('Op #' + existingId + ' pehle se ' + c + '/3. Naya Submit mat dabao — sirf Confirm / Execute.');
                        }
                    } else {
                        // Same calldata ka purana pending op? reuse
                        const best = await findBestMatchingOp(target, calldata);
                        if (best && best.count > 0) {
                            showOp(best.id);
                            await syncFromChain(best.id);
                            throw new Error('Chain pe pehle se Op #' + best.id + ' (' + best.count + '/3) hai. Naya Submit mat — Confirm karo.');
                        }
                    }
                } catch (pre) {
                    if (/Naya Submit|Confirm karo/.test(String(pre.message || ''))) throw pre;
                }
                if ((state.confirms || 0) > 0 && !state.executed) {
                    throw new Error('Is guide pe Submit pehle ho chuka. Ab dusre wallet se sirf Confirm dabao.');
                }
                const from = await connectSigner();
                setStatus('Step 1/3: Submit…');
                await send(from, encodeSubmit(target, valueWei, calldata === '0x' ? '' : calldata));
                const id = await latestOpId();
                showOp(id);
                setStatus('Step 1/3: Auto-Confirm (submitter)…');
                try {
                    await send(from, encodeConfirm(id));
                } catch (confErr) {
                    setStatus('Auto-Confirm skip/fail: ' + (confErr.message || confErr) + ' — Chain sync…');
                }
                await syncFromChain(id);
                setStatus('Submit OK Op #' + id + '. ABHI: Wallet B (ALAG) se CONFIRM. Op id lock rakho.');
            } catch (err) {
                setStatus(err.message || String(err));
            }
        });

        card.querySelector('.ms-confirm')?.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            try {
                setStatus('Confirm: wallet connect…');
                const from = await connectSigner();
                const id = await resolveOpId(false);

                let count = await chainApprovalCount(id);
                const executed = await chainExecuted(id);
                if (executed) {
                    bump(3, { executed: true, chainOpId: id });
                    throw new Error('Op #' + id + ' pehle se EXECUTED hai.');
                }
                if (await chainHasApproved(id, from)) {
                    await syncFromChain(id);
                    throw new Error('Is wallet ne Op #' + id + ' pehle Confirm kar diya (' + count + '/3). MetaMask me ALAG Multisig signer switch karo.');
                }

                setStatus('Confirming op #' + id + ' from ' + from.slice(0, 10) + '…');
                await send(from, encodeConfirm(id));
                count = await chainApprovalCount(id);
                await syncFromChain(id);
                if (count < 3) {
                    setStatus('Confirm OK Op #' + id + ' (' + count + '/3). Ab ' + (3 - count) + ' aur ALAG wallet se CONFIRM — Execute abhi nahi.');
                } else {
                    setStatus('3/3 ready Op #' + id + '. ABHI EXECUTE dabao.');
                }
            } catch (err) {
                setStatus(err.message || String(err));
            }
        });

        card.querySelector('.ms-execute')?.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            try {
                const id = await resolveOpId(false);
                const synced = await syncFromChain(id);
                if (synced.executed) {
                    throw new Error('Op #' + id + ' pehle se EXECUTED hai.');
                }
                if (synced.count < 3) {
                    throw new Error(
                        'Execute nahi chalega — chain pe sirf ' + synced.count + '/3 confirms. '
                        + 'Pehle ' + (3 - synced.count) + ' ALAG Multisig wallet se Confirm (same Op #' + id + ').'
                    );
                }
                const from = await connectSigner();
                setStatus('Executing op #' + id + '…');
                await send(from, encodeExecute(id));
                bump(3, { executed: true, chainOpId: id });
                setStatus('Execute SUCCESS ✔ Op #' + id);
            } catch (err) {
                setStatus(err.message || String(err));
            }
        });

        // Prefer chain truth over localStorage
        (async () => {
            try {
                if (readOpIdFromUi()) {
                    await syncFromChain();
                    return;
                }
                const best = await findBestMatchingOp(target, calldata);
                if (best) {
                    showOp(best.id);
                    await syncFromChain(best.id);
                }
            } catch (e) {}
        })();
    });
})();
</script>

@php
    $live = $live ?? [];
    $adminWallet = strtolower((string) ($admin_wallet ?? ''));
    $internal = strtolower((string) ($internal_swap ?? ''));
    $race = strtolower((string) ($race_token ?? ''));
    $usdt = strtolower((string) ($usdt ?? ''));
    $chainId = (int) ($chain_id ?? 56);
@endphp

<div class="mb-3">
    <x-filament::button tag="a" :href="$back_url ?? \App\Filament\Pages\MultisigControlCenter::getUrl()" color="gray" size="sm">← {{ __('Control Center') }}</x-filament::button>
    <x-filament::button tag="a" :href="\App\Filament\Pages\Multisig\MultisigSetPricePage::getUrl()" color="success" size="sm">{{ __('Set swap price (pool basis)') }}</x-filament::button>
    <x-filament::button tag="a" :href="\App\Filament\Pages\Multisig\MultisigLiquidityPage::getUrl()" color="warning" size="sm">{{ __('Withdraw liquidity (Multisig)') }}</x-filament::button>
</div>

<div class="alert alert-warning">
    <strong>{{ __('Not Multisig') }}</strong> —
    {{ __('Sirf deploy-admin wallet connect karke Approve + addLiquidity. Wallet must be:') }}
    <code class="user-select-all">{{ $adminWallet }}</code>
</div>

<div class="alert alert-warning">
    <strong>{{ __('Price') }}:</strong>
    {{ __('After the new InternalSwap (auto USDT÷RACE) is deployed, an admin price set is not required. The current live vault still needs a separate Multisig Set swap price.') }}
    <x-filament::button tag="a" :href="\App\Filament\Pages\Multisig\MultisigSetPricePage::getUrl()" color="danger" size="sm" class="ms-2">{{ __('Set swap price (live fallback)') }}</x-filament::button>
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-2">{{ __('Live pool / admin balances') }}</h5>
    <p class="small mb-1"><strong>InternalSwap:</strong> <code class="user-select-all">{{ $internal }}</code></p>
    <p class="small mb-1"><strong>Pool RACE:</strong> {{ $live['reserve_race'] ?? '—' }} · <strong>Pool USDT:</strong> {{ $live['reserve_usdt'] ?? '—' }}</p>
    <p class="small mb-1"><strong>Admin RACE:</strong> {{ $live['admin_race'] ?? '—' }} · <strong>Admin USDT:</strong> {{ $live['admin_usdt'] ?? '—' }}</p>
    <p class="small mb-0"><strong>priceUsdtPerRace:</strong> {{ $live['price'] ?? '—' }}</p>
    @if (!empty($live['error']))
        <p class="small text-danger mt-2 mb-0">{{ $live['error'] }}</p>
    @endif
</div>

<div class="bg-white rounded shadow-sm p-4 mb-3 border border-primary">
    <h5 class="mb-3">{{ __('Add RACE + USDT') }}</h5>
    <p class="small text-muted mb-3">
        {{ __('Both amounts must be greater than 0. Keep USDT/RACE in the admin wallet first, then use the buttons below.') }}
    </p>

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label fw-bold">{{ __('RACE amount') }}</label>
            <input type="text" id="liq-race" class="form-control" value="1000" placeholder="e.g. 1000">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-bold">{{ __('USDT amount') }}</label>
            <input type="text" id="liq-usdt" class="form-control" value="50" placeholder="e.g. 50">
        </div>
    </div>

    <div class="alert alert-info py-2 small mb-3" id="liq-guide">
        <strong>{{ __('Order') }}:</strong>
        ① Connect admin → ② Approve RACE → ③ Approve USDT → ④ Add liquidity
    </div>

    <p class="small mb-2" id="liq-status"></p>
    <p class="small mb-3"><strong>{{ __('Connected') }}:</strong> <code id="liq-from">—</code></p>

    <div class="d-grid gap-2">
        <button type="button" class="btn btn-outline-dark btn-lg" id="liq-connect">① {{ __('Connect admin wallet') }}</button>
        <button type="button" class="btn btn-outline-primary btn-lg" id="liq-approve-race" disabled>② {{ __('Approve RACE') }}</button>
        <button type="button" class="btn btn-outline-primary btn-lg" id="liq-approve-usdt" disabled>③ {{ __('Approve USDT') }}</button>
        <button type="button" class="btn btn-success btn-lg" id="liq-add" disabled>④ {{ __('Add liquidity') }}</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="liq-refresh">{{ __('Refresh balances (reload)') }}</button>
    </div>
</div>

<script>
(function () {
    const needAdmin = String(@json($adminWallet)).toLowerCase();
    const internal = String(@json($internal)).toLowerCase();
    const race = String(@json($race)).toLowerCase();
    const usdt = String(@json($usdt)).toLowerCase();
    const chainId = Number(@json($chainId));

    const statusEl = document.getElementById('liq-status');
    const fromEl = document.getElementById('liq-from');
    const btnConnect = document.getElementById('liq-connect');
    const btnRace = document.getElementById('liq-approve-race');
    const btnUsdt = document.getElementById('liq-approve-usdt');
    const btnAdd = document.getElementById('liq-add');

    function setStatus(m) { if (statusEl) statusEl.textContent = m || ''; }
    function padAddr(a) { return String(a).toLowerCase().replace(/^0x/, '').padStart(64, '0'); }
    function toWei18(human) {
        const s = String(human || '').trim();
        if (!/^\d+(\.\d+)?$/.test(s)) throw new Error('Invalid amount: ' + s);
        const [w, f = ''] = s.split('.');
        const frac = (f + '000000000000000000').slice(0, 18);
        const combined = (w + frac).replace(/^0+/, '') || '0';
        return BigInt(combined);
    }
    function padUint(bi) {
        return BigInt(bi).toString(16).padStart(64, '0');
    }
    function encodeApprove(spender, amountWei) {
        return '0x095ea7b3' + padAddr(spender) + padUint(amountWei);
    }
    function encodeAddLiquidity(raceWei, usdtWei) {
        return '0x9cd441da' + padUint(raceWei) + padUint(usdtWei);
    }

    async function waitReceipt(hash) {
        for (let i = 0; i < 45; i++) {
            const r = await window.ethereum.request({ method: 'eth_getTransactionReceipt', params: [hash] });
            if (r && r.blockNumber) {
                if (r.status === '0x0') throw new Error('Reverted: ' + hash);
                return r;
            }
            await new Promise((x) => setTimeout(x, 2500));
        }
        throw new Error('Not mined: ' + hash);
    }

    async function connect() {
        if (!window.ethereum) throw new Error('TokenPocket / MetaMask DApp browser me kholo.');
        if (!internal || !race || !usdt) throw new Error('Contract addresses missing.');
        const accounts = await window.ethereum.request({ method: 'eth_requestAccounts' });
        const from = (accounts[0] || '').toLowerCase();
        const liveChain = await window.ethereum.request({ method: 'eth_chainId' });
        if (Number(liveChain) !== chainId) {
            await window.ethereum.request({
                method: 'wallet_switchEthereumChain',
                params: [{ chainId: '0x' + chainId.toString(16) }],
            });
        }
        if (from !== needAdmin) {
            throw new Error('Galat wallet. Connect: ' + needAdmin + ' · ab: ' + from);
        }
        if (fromEl) fromEl.textContent = from;
        btnRace.disabled = false;
        btnUsdt.disabled = false;
        btnAdd.disabled = false;
        setStatus('Admin connected. Ab ② Approve RACE → ③ Approve USDT → ④ Add liquidity.');
        return from;
    }

    async function send(from, to, data) {
        const hash = await window.ethereum.request({
            method: 'eth_sendTransaction',
            params: [{ from, to, data, value: '0x0' }],
        });
        setStatus('Tx: ' + hash);
        await waitReceipt(hash);
        return hash;
    }

    btnConnect?.addEventListener('click', async () => {
        try {
            setStatus('Connecting…');
            await connect();
        } catch (e) {
            setStatus(e.message || String(e));
        }
    });

    btnRace?.addEventListener('click', async () => {
        try {
            const from = await connect();
            const raceWei = toWei18(document.getElementById('liq-race').value);
            if (raceWei <= 0n) throw new Error('RACE amount must be greater than 0');
            setStatus('Approving RACE…');
            await send(from, race, encodeApprove(internal, raceWei));
            setStatus('RACE approve OK. Ab ③ Approve USDT.');
        } catch (e) {
            setStatus(e.message || String(e));
        }
    });

    btnUsdt?.addEventListener('click', async () => {
        try {
            const from = await connect();
            const usdtWei = toWei18(document.getElementById('liq-usdt').value);
            if (usdtWei <= 0n) throw new Error('USDT amount must be greater than 0');
            setStatus('Approving USDT…');
            await send(from, usdt, encodeApprove(internal, usdtWei));
            setStatus('USDT approve OK. Ab ④ Add liquidity.');
        } catch (e) {
            setStatus(e.message || String(e));
        }
    });

    btnAdd?.addEventListener('click', async () => {
        try {
            const from = await connect();
            const raceWei = toWei18(document.getElementById('liq-race').value);
            const usdtWei = toWei18(document.getElementById('liq-usdt').value);
            if (raceWei <= 0n || usdtWei <= 0n) throw new Error('RACE aur USDT dono > 0');
            setStatus('addLiquidity…');
            await send(from, internal, encodeAddLiquidity(raceWei, usdtWei));
            setStatus('SUCCESS ✔ Liquidity add. ABHI Multisig “Set swap price” → Use LP ratio (USDT÷RACE) → Execute.');
            try {
                const raceN = Number(document.getElementById('liq-race').value);
                const usdtN = Number(document.getElementById('liq-usdt').value);
                if (raceN > 0) {
                    setStatus('SUCCESS ✔ LP ratio ~ ' + (usdtN / raceN) + ' USDT/RACE. Set swap price page pe Use LP ratio → Multisig 3/3.');
                }
            } catch (e) {}
        } catch (e) {
            setStatus(e.message || String(e));
        }
    });

    document.getElementById('liq-refresh')?.addEventListener('click', () => {
        window.location.reload();
    });
})();
</script>

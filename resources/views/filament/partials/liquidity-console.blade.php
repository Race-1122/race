@php
    $live = $live ?? [];
    $adminWallet = strtolower((string) ($admin_wallet ?? ''));
    $internal = strtolower((string) ($internal_swap ?? ''));
    $race = strtolower((string) ($race_token ?? ''));
    $usdt = strtolower((string) ($usdt ?? ''));
    $chainId = (int) ($chain_id ?? 56);
@endphp

@include('filament.partials.multisig.back', [
    'back_url' => $back_url ?? null,
    'extra_links' => [
        ['url' => \App\Filament\Pages\Multisig\MultisigSetPricePage::getUrl(), 'label' => __('Set price (Multisig)'), 'color' => 'success'],
    ],
])

<x-filament::section class="mb-6">
    <x-slot name="heading">{{ __('Pool snapshot') }}</x-slot>
    <dl class="grid gap-2 text-sm md:grid-cols-2">
        <div><dt class="text-gray-500">{{ __('InternalSwap') }}</dt><dd class="font-mono text-xs break-all">{{ $internal }}</dd></div>
        <div><dt class="text-gray-500">{{ __('Deploy admin') }}</dt><dd class="font-mono text-xs break-all">{{ $adminWallet }}</dd></div>
        <div><dt class="text-gray-500">{{ __('Pool RACE / USDT') }}</dt><dd>{{ $live['reserve_race'] ?? '—' }} / {{ $live['reserve_usdt'] ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('Admin RACE / USDT') }}</dt><dd>{{ $live['admin_race'] ?? '—' }} / {{ $live['admin_usdt'] ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('On-chain price') }}</dt><dd>{{ $live['price'] ?? '—' }}</dd></div>
    </dl>
    @if (! empty($live['error']))
        <p class="text-sm text-danger-600 mt-2">{{ $live['error'] }}</p>
    @endif
</x-filament::section>

<x-filament::section class="mb-6">
    <x-slot name="heading">{{ __('Add liquidity') }}</x-slot>
    <x-slot name="description">{{ __('Multisig nahi — sirf deploy-admin wallet. Pehle connect, phir RACE + USDT amount dal kar Add dabao (auto Approve + addLiquidity).') }}</x-slot>

    <div class="grid gap-4 md:grid-cols-2 mb-4">
        <div>
            <label class="text-sm font-medium">{{ __('RACE amount') }}</label>
            <input type="text" id="liq-race" class="fi-input w-full mt-1 rounded-lg" value="1000" placeholder="1000">
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('USDT amount') }}</label>
            <input type="text" id="liq-usdt" class="fi-input w-full mt-1 rounded-lg" value="50" placeholder="50">
        </div>
    </div>

    <p class="text-sm mb-2" id="liq-status"></p>
    <p class="text-xs text-gray-500 mb-4"><strong>{{ __('Connected') }}:</strong> <code id="liq-from" class="select-all">—</code></p>

    <div class="flex flex-wrap gap-2">
        <button type="button" id="liq-connect" class="fi-btn fi-btn-size-md fi-color-gray">{{ __('Connect admin wallet') }}</button>
        <button type="button" id="liq-add-full" class="fi-btn fi-btn-size-md fi-color-success">{{ __('Add liquidity') }}</button>
        <button type="button" id="liq-refresh" class="fi-btn fi-btn-size-md fi-color-gray fi-btn-outlined">{{ __('Refresh') }}</button>
    </div>
    <p class="text-xs text-gray-500 mt-3">{{ __('Add liquidity = Approve RACE → Approve USDT → addLiquidity (ek flow).') }}</p>
</x-filament::section>

<x-filament::section class="mb-6" id="lp-withdraw">
    <x-slot name="heading">{{ __('Remove liquidity (LP withdraw)') }}</x-slot>
    <x-slot name="description">{{ __('Multisig 3-of-5 — Prepare → neeche Submit → Confirm → Execute.') }}</x-slot>

    <form wire:submit.prevent="prepareWithdraw" class="grid gap-3 md:grid-cols-2 mb-4">
        <div>
            <label class="text-sm font-medium">{{ __('To wallet') }}</label>
            <input type="text" wire:model="withdraw_to" class="fi-input w-full mt-1 rounded-lg font-mono" placeholder="0x…" required>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('Purpose (on-chain)') }}</label>
            <input type="text" wire:model="withdraw_purpose" class="fi-input w-full mt-1 rounded-lg" required>
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('RACE amount') }}</label>
            <input type="text" wire:model="withdraw_race_amount" class="fi-input w-full mt-1 rounded-lg" placeholder="0">
        </div>
        <div>
            <label class="text-sm font-medium">{{ __('USDT amount') }}</label>
            <input type="text" wire:model="withdraw_usdt_amount" class="fi-input w-full mt-1 rounded-lg" placeholder="0">
        </div>
        <div class="md:col-span-2 flex flex-wrap gap-2">
            <x-filament::button type="submit">{{ __('Prepare LP withdraw (Multisig)') }}</x-filament::button>
            <x-filament::button type="button" wire:click="clearWithdrawPrepared" color="gray">{{ __('Clear') }}</x-filament::button>
        </div>
    </form>

    @include('filament.partials.multisig.ops-tail', array_merge(get_defined_vars(), ['hide_page_heading' => true]))
</x-filament::section>

<script>
(function () {
    const needAdmin = String(@json($adminWallet)).toLowerCase();
    const internal = String(@json($internal)).toLowerCase();
    const race = String(@json($race)).toLowerCase();
    const usdt = String(@json($usdt)).toLowerCase();
    const chainId = Number(@json($chainId));

    const statusEl = document.getElementById('liq-status');
    const fromEl = document.getElementById('liq-from');
    let connectedFrom = '';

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
    function padUint(bi) { return BigInt(bi).toString(16).padStart(64, '0'); }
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
            throw new Error('Admin wallet chahiye: ' + needAdmin + ' · ab: ' + from);
        }
        connectedFrom = from;
        if (fromEl) fromEl.textContent = from;
        setStatus('Admin wallet connected ✔');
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

    document.getElementById('liq-connect')?.addEventListener('click', async () => {
        try { setStatus('Connecting…'); await connect(); }
        catch (e) { setStatus(e.message || String(e)); }
    });

    document.getElementById('liq-add-full')?.addEventListener('click', async () => {
        try {
            const from = connectedFrom || await connect();
            const raceWei = toWei18(document.getElementById('liq-race').value);
            const usdtWei = toWei18(document.getElementById('liq-usdt').value);
            if (raceWei <= 0n || usdtWei <= 0n) throw new Error('RACE aur USDT dono > 0');

            setStatus('① Approving RACE…');
            await send(from, race, encodeApprove(internal, raceWei));
            setStatus('② Approving USDT…');
            await send(from, usdt, encodeApprove(internal, usdtWei));
            setStatus('③ addLiquidity…');
            await send(from, internal, encodeAddLiquidity(raceWei, usdtWei));
            setStatus('SUCCESS ✔ Liquidity add. Zarurat ho to Set price (Multisig) chalao.');
        } catch (e) {
            setStatus(e.message || String(e));
        }
    });

    document.getElementById('liq-refresh')?.addEventListener('click', () => window.location.reload());

    if (window.location.hash === '#lp-withdraw') {
        document.getElementById('lp-withdraw')?.scrollIntoView({ behavior: 'smooth' });
    }
})();
</script>
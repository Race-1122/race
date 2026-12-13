import { csrfHeaders } from '@/lib/csrf';
import { ensureBscNetwork, sendContractTx, waitForConfirmations } from '@/lib/web3Deposit';
import { getWalletProvider, walletRequest } from '@/lib/web3Wallet';

const MAX_UINT256 = (1n << 256n) - 1n;

function padAddress(address) {
    return String(address).slice(2).toLowerCase().padStart(64, '0');
}

function padUint256(value) {
    return BigInt(value).toString(16).padStart(64, '0');
}

function word(hex, index) {
    const raw = String(hex || '0x').replace(/^0x/, '');
    const start = index * 64;
    if (raw.length < start + 64) return 0n;
    return BigInt(`0x${raw.slice(start, start + 64)}`);
}

export function controllerSelectors() {
    return {
        buyInternal: '0x3e090f94',
        sellInternal: '0x6e962279',
        buyPancake: '0x2a3537b3',
        sellPancake: '0xdd0c2913',
        quoteInternalBuy: '0xc588ee2d',
        quoteInternalSell: '0x7da271e3',
        distributionEnabled: '0x86608326',
    };
}

const ERC20 = {
    allowance: '0xdd62ed3e',
    approve: '0x095ea7b3',
};

const INTERNAL = {
    priceUsdtPerRace: '0xe4c69bc8',
    /** RaceInternalSwap.effectivePriceUsdtPerRace() — pool USDT÷RACE when reserves live */
    effectivePriceUsdtPerRace: '0x8d7f439a',
    getReserves: '0x0902f1ac',
};

function encodeBytesTail(signature) {
    const sig = signature.startsWith('0x') ? signature.slice(2) : signature;
    return padUint256(sig.length / 2) + sig.padEnd(Math.ceil(sig.length / 64) * 64, '0');
}

async function ethCall({ to, data, rpcUrl }) {
    async function viaRpc() {
        if (!rpcUrl) return null;
        try {
            const response = await fetch(rpcUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    jsonrpc: '2.0',
                    id: 1,
                    method: 'eth_call',
                    params: [{ to, data }, 'latest'],
                }),
            });
            if (!response.ok) return null;
            const payload = await response.json();
            if (payload?.error) return null;
            return payload?.result || '0x0';
        } catch {
            return null;
        }
    }

    async function viaWallet() {
        if (typeof window === 'undefined' || !getWalletProvider()) return null;
        try {
            const result = await walletRequest({
                method: 'eth_call',
                params: [{ to, data }, 'latest'],
            });
            return result || '0x0';
        } catch {
            return null;
        }
    }

    // Prefer public BSC RPC — wallet eth_call often POSTs to the page URL (/swap → 405).
    return (await viaRpc()) ?? (await viaWallet()) ?? '0x0';
}

export async function readDistributionEnabled({ controller, rpcUrl }) {
    if (!controller) return false;
    const hex = await ethCall({
        to: controller,
        data: controllerSelectors().distributionEnabled,
        rpcUrl,
    });
    return word(hex, 0) === 1n;
}

/** USDT per 1 RACE (18 decimals wei). Prefers pool-basis effectivePrice, else reserves ratio, else stored price. */
export async function readInternalPriceUsdtPerRace({ internalSwap, rpcUrl }) {
    if (!internalSwap) return 0n;
    try {
        const eff = await ethCall({
            to: internalSwap,
            data: INTERNAL.effectivePriceUsdtPerRace,
            rpcUrl,
        });
        const v = word(eff, 0);
        if (v > 0n) return v;
    } catch {
        /* pre-upgrade vault may not have effectivePrice */
    }
    try {
        const { ratioWei } = await readInternalReserves({ internalSwap, rpcUrl });
        if (ratioWei > 0n) return ratioWei;
    } catch {
        /* ignore */
    }
    const hex = await ethCall({
        to: internalSwap,
        data: INTERNAL.priceUsdtPerRace,
        rpcUrl,
    });
    return word(hex, 0);
}

/** Pool reserves (RACE, USDT) + ratio USDT-per-RACE wei when both > 0. */
export async function readInternalReserves({ internalSwap, rpcUrl }) {
    if (!internalSwap) return { race: 0n, usdt: 0n, ratioWei: 0n };
    const hex = await ethCall({
        to: internalSwap,
        data: INTERNAL.getReserves,
        rpcUrl,
    });
    const race = word(hex, 0);
    const usdt = word(hex, 1);
    const ratioWei = race > 0n ? (usdt * 10n ** 18n) / race : 0n;
    return { race, usdt, ratioWei };
}

export async function quoteInternalBuy({ controller, usdtIn, rpcUrl }) {
    if (!controller || !usdtIn || usdtIn <= 0n) return { raceOut: 0n, feeUsdt: 0n };
    const data = controllerSelectors().quoteInternalBuy + padUint256(usdtIn);
    const hex = await ethCall({ to: controller, data, rpcUrl });
    return { raceOut: word(hex, 0), feeUsdt: word(hex, 1) };
}

export async function quoteInternalSell({ controller, raceIn, rpcUrl }) {
    if (!controller || !raceIn || raceIn <= 0n) return { usdtOut: 0n, feeUsdt: 0n };
    const data = controllerSelectors().quoteInternalSell + padUint256(raceIn);
    const hex = await ethCall({ to: controller, data, rpcUrl });
    return { usdtOut: word(hex, 0), feeUsdt: word(hex, 1) };
}

async function readAllowance({ token, owner, spender, rpcUrl }) {
    const data = ERC20.allowance + padAddress(owner) + padAddress(spender);
    return word(await ethCall({ to: token, data, rpcUrl }), 0);
}

/** Approve spender if allowance is below amount (uses max uint256). */
export async function ensureErc20Allowance({
    token,
    owner,
    spender,
    amount,
    rpcUrl,
}) {
    if (!token || !owner || !spender || !amount || amount <= 0n) return null;
    const current = await readAllowance({ token, owner, spender, rpcUrl });
    if (current >= amount) return null;
    await ensureBscNetwork();
    const data = ERC20.approve + padAddress(spender) + padUint256(MAX_UINT256);
    const txHash = await sendContractTx({ from: owner, to: token, data });
    await waitForConfirmations(txHash, { minConfirmations: 1, rpcUrl: rpcUrl || '' });
    return txHash;
}

export async function fetchSwapAuthorization({
    tradeRoute,
    side,
    amountWei,
    minOutWei,
}) {
    // Do not name the param `route` — it shadows Ziggy's global route().
    const response = await fetch(route('swap.authorize_trade'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...csrfHeaders(),
        },
        body: JSON.stringify({
            route: tradeRoute,
            side,
            amount_wei: String(amountWei),
            min_out_wei: String(minOutWei),
        }),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(payload.error || payload.message || 'Swap authorization failed.');
    }
    return payload.auth;
}

/**
 * BUY USDT→RACE via RaceSwapController.buyInternal (auth required).
 * Approves Controller (distribution ON) or InternalSwap (distribution OFF).
 */
export async function buyInternalViaController({
    controller,
    internalSwap,
    usdtToken,
    walletAddress,
    usdtAmount,
    minRaceOut,
    deadline,
    authNonce,
    signature,
    rpcUrl,
}) {
    await ensureBscNetwork();
    const distOn = await readDistributionEnabled({ controller, rpcUrl });
    const spender = distOn ? controller : internalSwap;
    if (!spender) {
        throw new Error('Internal Swap / Controller address missing for USDT approve.');
    }
    await ensureErc20Allowance({
        token: usdtToken,
        owner: walletAddress,
        spender,
        amount: usdtAmount,
        rpcUrl,
    });

    const data =
        controllerSelectors().buyInternal +
        padUint256(usdtAmount) +
        padUint256(minRaceOut) +
        padUint256(deadline) +
        padUint256(authNonce) +
        padUint256(0xa0) +
        encodeBytesTail(signature);
    const txHash = await sendContractTx({ from: walletAddress, to: controller, data });
    await waitForConfirmations(txHash, { minConfirmations: 1, rpcUrl: rpcUrl || '' });
    return txHash;
}

/**
 * SELL RACE→USDT via RaceSwapController.sellInternal (auth required).
 * Approves InternalSwap (pulls RACE from user).
 */
export async function sellInternalViaController({
    controller,
    internalSwap,
    raceToken,
    walletAddress,
    raceAmount,
    minUsdtOut,
    deadline,
    authNonce,
    signature,
    rpcUrl,
}) {
    await ensureBscNetwork();
    if (!internalSwap) {
        throw new Error('Internal Swap address missing for RACE approve.');
    }
    await ensureErc20Allowance({
        token: raceToken,
        owner: walletAddress,
        spender: internalSwap,
        amount: raceAmount,
        rpcUrl,
    });

    const data =
        controllerSelectors().sellInternal +
        padUint256(raceAmount) +
        padUint256(minUsdtOut) +
        padUint256(deadline) +
        padUint256(authNonce) +
        padUint256(0xa0) +
        encodeBytesTail(signature);
    const txHash = await sendContractTx({ from: walletAddress, to: controller, data });
    await waitForConfirmations(txHash, { minConfirmations: 1, rpcUrl: rpcUrl || '' });
    return txHash;
}

/** @deprecated Pancake route removed from user Swap UI. */
export async function buyPancakeViaController() {
    throw new Error('PancakeSwap is disabled. Use Internal Swap via RaceSwapController.');
}

/** @deprecated Pancake route removed from user Swap UI. */
export async function sellPancakeViaController() {
    throw new Error('PancakeSwap is disabled. Use Internal Swap via RaceSwapController.');
}

export function modeLabel(mode, status = 'ok') {
    if (status !== 'ok' || mode === null || mode === undefined || Number.isNaN(Number(mode))) {
        return 'UNAVAILABLE — trading disabled';
    }
    if (Number(mode) === 1) return 'EMERGENCY — Internal only';
    if (Number(mode) === 2) return 'FULL PAUSE';
    if (Number(mode) === 0) return 'INTERNAL VAULT';
    return 'UNKNOWN — trading disabled';
}

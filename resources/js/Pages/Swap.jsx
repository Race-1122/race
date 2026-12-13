import PrimaryButton from '@/Components/PrimaryButton';
import PanelCard from '@/Components/PanelCard';
import MemberPageShell from '@/Components/Member/MemberPageShell';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useWalletNetwork } from '@/hooks/useWalletNetwork';
import { linkWalletToAccount } from '@/lib/walletAccountLink';
import { parseTokenAmount } from '@/lib/web3Deposit';
import {
    applySlippage,
    formatTokenWei,
    friendlySwapError,
    readErc20Balance,
} from '@/lib/web3PancakeSwap';
import {
    buyInternalViaController,
    fetchSwapAuthorization,
    quoteInternalBuy,
    quoteInternalSell,
    readInternalReserves,
    readInternalPriceUsdtPerRace,
    sellInternalViaController,
} from '@/lib/web3RaceSwapController';
import { csrfHeaders } from '@/lib/csrf';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

function formatUsd(n) {
    const v = Number(n);
    if (Number.isNaN(v)) return '—';
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 4,
    }).format(v);
}

function formatCoins(n) {
    const v = Number(n);
    if (Number.isNaN(v)) return '—';
    return new Intl.NumberFormat(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 4,
    }).format(v);
}

/**
 * User Swap = Internal vault only via RaceSwapController (new V3 RACE).
 * Pancake route intentionally removed from the member panel.
 */
export default function Swap({
    pancake = {
        chain_id: 56,
        rpc_url: '',
        race_token: '',
        usdt_contract: '',
        swap_controller: '',
        internal_swap: '',
        income_module: '',
        block_explorer: 'https://bscscan.com',
        slippage_bps: 0,
        deadline_seconds: 1200,
    },
    trading_mode_state = { mode: null, status: 'unavailable' },
    raceCoin = {
        balance: '0.0000',
        id_activation_coins: '500.0000',
        id_activation_usd: '50.00',
        id_active: false,
    },
    can_internal_swap = false,
    can_internal_sell = false,
    internal_swap_transactions = [],
}) {
    const { auth, blockchain } = usePage().props;
    const wallet = auth.user?.wallet_address || '';

    const raceToken = (pancake.race_token || blockchain?.contracts?.race_token || '').trim();
    const usdtContract = (pancake.usdt_contract || blockchain?.contracts?.usdt || '').trim();
    const swapController = (pancake.swap_controller || blockchain?.contracts?.swap_controller || '').trim();
    const internalSwap = (pancake.internal_swap || blockchain?.contracts?.internal_swap || '').trim();
    const incomeModule = (pancake.income_module || blockchain?.contracts?.income_module || '').trim();
    const rpcUrl = (pancake.rpc_url || blockchain?.rpc_url || '').trim();
    const explorer = pancake.block_explorer || 'https://bscscan.com';
    const slippageBps = Number(pancake.slippage_bps ?? 0);
    const expectedChainId = Number(pancake.chain_id || blockchain?.chain_id || 56);
    const modeStatus = trading_mode_state?.status || 'unavailable';
    const modeKnown = modeStatus === 'ok';
    const mode = modeKnown ? Number(trading_mode_state.mode) : null;
    const controllerReady = Boolean(swapController && internalSwap && raceToken && usdtContract);
    const fullyPaused = modeKnown && mode === 2;
    const modeUnavailable = !modeKnown;

    const {
        chainOk,
        switching: networkSwitching,
        networkError: networkSwitchError,
        switchNetwork,
        connectWallet: connectWalletOnNetwork,
    } = useWalletNetwork({ expectedChainId });

    const [connecting, setConnecting] = useState(false);
    const [walletError, setWalletError] = useState(null);
    const [direction, setDirection] = useState('buy'); // buy = USDT→RACE, sell = RACE→USDT
    const [amountIn, setAmountIn] = useState('');
    const [quoteOut, setQuoteOut] = useState(0n);
    const [livePriceUsd, setLivePriceUsd] = useState(0);
    const [poolRatioUsd, setPoolRatioUsd] = useState(0);
    const [usdtBal, setUsdtBal] = useState(0n);
    const [raceBal, setRaceBal] = useState(0n);
    const [swapStep, setSwapStep] = useState(null);
    const [swapError, setSwapError] = useState(null);
    const [swapSuccess, setSwapSuccess] = useState(null);
    const [lastTx, setLastTx] = useState('');

    const activateForm = useForm({});

    const configured = controllerReady;
    const paySymbol = direction === 'buy' ? 'USDT' : 'RACE';
    const receiveSymbol = direction === 'buy' ? 'RACE' : 'USDT';

    const canActivateId =
        !raceCoin.id_active &&
        Number(raceCoin.balance) >= Number(raceCoin.id_activation_coins) &&
        !activateForm.processing;

    useEffect(() => {
        let cancelled = false;
        async function load() {
            if (!wallet || !configured) {
                setUsdtBal(0n);
                setRaceBal(0n);
                setLivePriceUsd(0);
                setPoolRatioUsd(0);
                return;
            }
            try {
                const [u, r, priceWei, reserves] = await Promise.all([
                    readErc20Balance({ token: usdtContract, wallet, rpcUrl }),
                    readErc20Balance({ token: raceToken, wallet, rpcUrl }),
                    readInternalPriceUsdtPerRace({ internalSwap, rpcUrl }),
                    readInternalReserves({ internalSwap, rpcUrl }),
                ]);
                if (cancelled) return;
                setUsdtBal(u ?? 0n);
                setRaceBal(r ?? 0n);
                setLivePriceUsd(priceWei > 0n ? Number(formatTokenWei(priceWei, 18, 8)) : 0);
                setPoolRatioUsd(
                    reserves?.ratioWei > 0n ? Number(formatTokenWei(reserves.ratioWei, 18, 8)) : 0,
                );
            } catch {
                if (!cancelled) {
                    setUsdtBal(0n);
                    setRaceBal(0n);
                }
            }
        }
        load();
        return () => {
            cancelled = true;
        };
    }, [wallet, configured, raceToken, usdtContract, internalSwap, rpcUrl, swapSuccess]);

    useEffect(() => {
        let cancelled = false;
        async function quote() {
            setQuoteOut(0n);
            if (!configured || !amountIn || Number(amountIn) <= 0) return;
            try {
                const wei = parseTokenAmount(String(amountIn), 18);
                if (direction === 'buy') {
                    const { raceOut } = await quoteInternalBuy({
                        controller: swapController,
                        usdtIn: wei,
                        rpcUrl,
                    });
                    if (!cancelled) setQuoteOut(raceOut);
                } else {
                    const { usdtOut } = await quoteInternalSell({
                        controller: swapController,
                        raceIn: wei,
                        rpcUrl,
                    });
                    if (!cancelled) setQuoteOut(usdtOut);
                }
            } catch {
                if (!cancelled) setQuoteOut(0n);
            }
        }
        const t = setTimeout(quote, 250);
        return () => {
            cancelled = true;
            clearTimeout(t);
        };
    }, [amountIn, direction, configured, swapController, rpcUrl]);

    const minOut = useMemo(() => applySlippage(quoteOut, slippageBps), [quoteOut, slippageBps]);

    const memberSwapAllowed = Boolean(can_internal_swap);
    const sellAllowed = Boolean(can_internal_sell);

    const canSwap = !wallet
        ? !connecting && !networkSwitching
        : configured &&
          memberSwapAllowed &&
          (direction !== 'sell' || sellAllowed) &&
          !modeUnavailable &&
          !fullyPaused &&
          Number(amountIn) > 0 &&
          quoteOut > 0n &&
          !swapStep &&
          !connecting &&
          !networkSwitching;

    const recordSwapTx = async ({ side, amountInHuman, amountOutWei, txHash }) => {
        const amountOutHuman = Number(formatTokenWei(amountOutWei, 18, 8).replace(/,/g, ''));
        let feeUsdt = null;
        if (side === 'sell' && Number.isFinite(amountOutHuman) && amountOutHuman > 0) {
            // Net out already has 2% sell fee deducted → recover fee for ledger.
            feeUsdt = (amountOutHuman / 0.98) * 0.02;
        }
        try {
            await fetch(route('swap.record_transaction'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...csrfHeaders(),
                },
                body: JSON.stringify({
                    side,
                    amount_in: Number(amountInHuman),
                    amount_out: Number.isFinite(amountOutHuman) ? amountOutHuman : null,
                    fee_usdt: feeUsdt,
                    price_usdt_per_race: livePriceUsd > 0 ? livePriceUsd : null,
                    tx_hash: txHash,
                }),
            });
            router.reload({ only: ['internal_swap_transactions'] });
        } catch {
            // On-chain swap already succeeded — DB record can be backfilled later.
        }
    };

    const connectWallet = async () => {
        setWalletError(null);
        setConnecting(true);
        try {
            const address = await connectWalletOnNetwork();
            if (address) await linkWalletToAccount(address);
        } catch (e) {
            setWalletError(e?.message || 'Wallet connection was cancelled or failed.');
        } finally {
            setConnecting(false);
        }
    };

    const flipDirection = () => {
        if (!sellAllowed && direction === 'buy') {
            return;
        }
        setDirection((d) => (d === 'buy' ? 'sell' : 'buy'));
        setAmountIn('');
        setQuoteOut(0n);
        setSwapError(null);
        setSwapSuccess(null);
    };

    const submitSwap = async (e) => {
        e.preventDefault();
        setSwapError(null);
        setSwapSuccess(null);
        setLastTx('');

        if (!wallet) {
            await connectWallet();
            return;
        }
        if (modeUnavailable) {
            setSwapError('Trading mode unavailable (RPC). BUY/SELL disabled until on-chain mode is confirmed.');
            return;
        }
        if (fullyPaused) {
            setSwapError('Trading is fully paused.');
            return;
        }
        if (!controllerReady) {
            setSwapError('Internal Swap is not configured (Controller / InternalSwap / RACE / USDT).');
            return;
        }
        if (!memberSwapAllowed) {
            setSwapError('Internal Swap is only for system members.');
            return;
        }
        if (direction === 'sell' && !sellAllowed) {
            setSwapError('Sell is available after your Member ID is activated. You can buy RACE now.');
            return;
        }
        if (Number(amountIn) <= 0) {
            setSwapError('Enter an amount greater than zero.');
            return;
        }

        try {
            setSwapStep('network');
            if (!chainOk) await switchNetwork();

            setSwapStep('approve');
            const amountWei = parseTokenAmount(String(amountIn), 18);
            const minReceived = minOut > 0n ? minOut : 1n;
            const quotedOut = quoteOut;

            const auth = await fetchSwapAuthorization({
                tradeRoute: 1, // Internal only
                side: direction === 'buy' ? 1 : 2,
                amountWei,
                minOutWei: minReceived,
            });

            const txHash =
                direction === 'buy'
                    ? await buyInternalViaController({
                          controller: swapController,
                          internalSwap,
                          usdtToken: usdtContract,
                          walletAddress: wallet,
                          usdtAmount: amountWei,
                          minRaceOut: minReceived,
                          deadline: BigInt(auth.deadline),
                          authNonce: auth.nonce,
                          signature: auth.signature,
                          rpcUrl,
                      })
                    : await sellInternalViaController({
                          controller: swapController,
                          internalSwap,
                          raceToken,
                          walletAddress: wallet,
                          raceAmount: amountWei,
                          minUsdtOut: minReceived,
                          deadline: BigInt(auth.deadline),
                          authNonce: auth.nonce,
                          signature: auth.signature,
                          rpcUrl,
                      });

            setLastTx(txHash);
            setSwapSuccess(
                direction === 'sell'
                    ? 'Swap complete — net USDT after 2% fee is in your wallet.'
                    : 'Swap complete — RACE is in your wallet (0% buy fee).',
            );
            await recordSwapTx({
                side: direction,
                amountInHuman: amountIn,
                amountOutWei: quotedOut,
                txHash,
            });
            setAmountIn('');
            setQuoteOut(0n);
        } catch (err) {
            setSwapError(friendlySwapError(err));
        } finally {
            setSwapStep(null);
        }
    };

    const activateId = (e) => {
        e.preventDefault();
        activateForm.post(route('swap.activate_id'), { preserveScroll: true });
    };

    const swapStepLabel =
        swapStep === 'network'
            ? 'Switching to BNB Smart Chain…'
            : swapStep === 'approve'
              ? 'Confirm approve + Internal Swap in your wallet…'
              : null;

    const payBalance = direction === 'buy' ? usdtBal : raceBal;
    const short = (addr) => (addr ? `${addr.slice(0, 8)}…${addr.slice(-4)}` : '—');

    return (
        <AuthenticatedLayout
            pageTitle="Swap"
            memberSurface="race"
            showMobileFintechNav
            mobileFintechPageTitle="Swap"
        >
            <Head title="Swap" />

            <MemberPageShell contentClassName="space-y-5 sm:space-y-6">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="rounded-2xl border border-violet-200/80 bg-gradient-to-br from-white to-violet-50/80 px-4 py-4 shadow-sm">
                        <p className="text-xs font-bold uppercase tracking-wide text-fintech-muted">
                            Wallet RACE
                        </p>
                        <p className="mt-1 font-mono text-2xl font-bold text-violet-700">
                            {formatTokenWei(raceBal, 18, 4)} RACE
                        </p>
                        <p className="mt-1 text-xs text-fintech-muted">
                            Trade price ~{livePriceUsd > 0 ? formatUsd(livePriceUsd) : '—'} / RACE
                            {poolRatioUsd > 0 ? (
                                <>
                                    {' '}
                                    · Pool (USDT÷RACE) ~{formatUsd(poolRatioUsd)}
                                </>
                            ) : null}
                        </p>
                        {poolRatioUsd > 0 &&
                        livePriceUsd > 0 &&
                        Math.abs(poolRatioUsd - livePriceUsd) / livePriceUsd > 0.02 ? (
                            <p className="mt-1 text-xs font-medium text-amber-700">
                                Pool ratio does not match. Sync the swap price (LP ratio) from the Multisig.
                            </p>
                        ) : null}
                    </div>
                    <div className="rounded-2xl border border-sky-200/80 bg-gradient-to-br from-white to-sky-50/80 px-4 py-4 shadow-sm">
                        <p className="text-xs font-bold uppercase tracking-wide text-fintech-muted">
                            Wallet USDT
                        </p>
                        <p className="mt-1 font-mono text-2xl font-bold text-sky-700">
                            {formatTokenWei(usdtBal, 18, 2)} USDT
                        </p>
                        <p className="mt-1 text-xs text-fintech-muted">BEP-20</p>
                    </div>
                </div>

                <div>
                    <PanelCard title="Internal Swap" icon="wallet">
                        {!configured ? (
                            <p className="text-sm text-amber-600">
                                RaceSwapController / InternalSwap / RACE / USDT missing. Set V3 contract
                                addresses in .env.
                            </p>
                        ) : !memberSwapAllowed ? (
                            <p className="text-sm text-amber-700">
                                Internal Swap is only for system members.
                            </p>
                        ) : modeUnavailable ? (
                            <p className="text-sm text-amber-600">
                                Trading mode unavailable (RPC). BUY and SELL stay disabled until on-chain mode is
                                confirmed.
                            </p>
                        ) : (
                            <form onSubmit={submitSwap} className="space-y-1.5">
                                <p className="mb-2 text-xs font-semibold text-slate-300">
                                    {direction === 'sell' ? 'Sell fee 2% USDT' : 'Buy fee 0%'}
                                </p>

                                <div className="mb-2 flex gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setDirection('buy')}
                                        className={`flex-1 rounded-xl px-3 py-2 text-sm font-bold ${
                                            direction === 'buy'
                                                ? 'bg-violet-600 text-white'
                                                : 'bg-white/5 text-slate-300'
                                        }`}
                                    >
                                        Buy RACE
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => sellAllowed && setDirection('sell')}
                                        disabled={!sellAllowed}
                                        className={`flex-1 rounded-xl px-3 py-2 text-sm font-bold ${
                                            direction === 'sell'
                                                ? 'bg-violet-600 text-white'
                                                : 'bg-white/5 text-slate-300'
                                        } disabled:cursor-not-allowed disabled:opacity-40`}
                                    >
                                        Sell RACE
                                    </button>
                                </div>
                                {!sellAllowed ? (
                                    <p className="mb-2 text-xs text-amber-300">
                                        Sell unlocks after your Member ID is activated. You can buy RACE now.
                                    </p>
                                ) : null}

                                <div className="rounded-2xl border border-white/10 bg-white/5 p-4">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                            You pay
                                        </span>
                                        <button
                                            type="button"
                                            className="text-[11px] text-sky-300"
                                            onClick={() =>
                                                setAmountIn(formatTokenWei(payBalance, 18, direction === 'buy' ? 2 : 4))
                                            }
                                        >
                                            Max {formatTokenWei(payBalance, 18, direction === 'buy' ? 2 : 4)}
                                        </button>
                                    </div>
                                    <div className="mt-2 flex items-center gap-3">
                                        <input
                                            type="number"
                                            min="0"
                                            step="any"
                                            inputMode="decimal"
                                            value={amountIn}
                                            placeholder="0.00"
                                            disabled={Boolean(swapStep)}
                                            onChange={(e) => setAmountIn(e.target.value)}
                                            className="w-full border-0 bg-transparent p-0 text-3xl font-bold text-white placeholder:text-slate-500 focus:outline-none focus:ring-0"
                                        />
                                        <span className="inline-flex shrink-0 items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5">
                                            <span className="text-sm font-bold text-white">{paySymbol}</span>
                                        </span>
                                    </div>
                                </div>

                                <div className="relative flex h-2 justify-center">
                                    <button
                                        type="button"
                                        onClick={flipDirection}
                                        className="absolute -top-3 z-10 flex h-9 w-9 items-center justify-center rounded-xl border-4 border-[#0F172A] bg-violet-600 text-white shadow-md"
                                        aria-label="Flip direction"
                                    >
                                        <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.5}>
                                            <path strokeLinecap="round" strokeLinejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4M17 8v12m0 0l4-4m-4 4l-4-4" />
                                        </svg>
                                    </button>
                                </div>

                                <div className="rounded-2xl border border-violet-400/30 bg-violet-500/10 p-4">
                                    <span className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                        You receive (quote)
                                    </span>
                                    <div className="mt-2 flex items-center gap-3">
                                        <span className="w-full truncate text-3xl font-bold text-violet-200">
                                            {quoteOut > 0n ? formatTokenWei(quoteOut, 18, 4) : '0.00'}
                                        </span>
                                        <span className="inline-flex shrink-0 items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5">
                                            <span className="text-sm font-bold text-white">{receiveSymbol}</span>
                                        </span>
                                    </div>
                                </div>

                                <div className="mt-1 space-y-1 rounded-xl border border-white/5 bg-white/5 px-3 py-2 text-xs text-slate-300">
                                    <div className="flex justify-between">
                                        <span className="text-slate-400">
                                            {direction === 'sell' ? 'Min received (after 2% sell fee)' : 'Min received'}
                                        </span>
                                        <span className="font-medium">
                                            {minOut > 0n ? formatTokenWei(minOut, 18, 4) : '—'} {receiveSymbol}
                                        </span>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <span className="shrink-0 text-slate-400">Controller</span>
                                        <a
                                            href={`${explorer}/address/${swapController}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="truncate font-mono text-[11px] text-sky-300"
                                        >
                                            {short(swapController)}
                                        </a>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <span className="shrink-0 text-slate-400">Internal vault</span>
                                        <a
                                            href={`${explorer}/address/${internalSwap}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="truncate font-mono text-[11px] text-sky-300"
                                        >
                                            {short(internalSwap)}
                                        </a>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <span className="shrink-0 text-slate-400">RACE token</span>
                                        <a
                                            href={`${explorer}/token/${raceToken}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="truncate font-mono text-[11px] text-sky-300"
                                        >
                                            {short(raceToken)}
                                        </a>
                                    </div>
                                    {incomeModule ? (
                                        <div className="flex justify-between gap-2">
                                            <span className="shrink-0 text-slate-400">Income module</span>
                                            <a
                                                href={`${explorer}/address/${incomeModule}`}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="truncate font-mono text-[11px] text-sky-300"
                                            >
                                                {short(incomeModule)}
                                            </a>
                                        </div>
                                    ) : null}
                                </div>

                                <PrimaryButton
                                    type="submit"
                                    className="mt-2 w-full justify-center rounded-2xl border-violet-500 bg-violet-600 py-3.5 text-base font-bold text-white hover:bg-violet-500 focus:ring-violet-400"
                                    disabled={!canSwap}
                                >
                                    {connecting || networkSwitching
                                        ? 'Opening wallet…'
                                        : swapStep
                                          ? swapStepLabel
                                          : !wallet
                                            ? 'Connect wallet to swap'
                                            : 'Swap (Internal)'}
                                </PrimaryButton>

                                <p className="pt-1 text-center text-[11px] text-slate-400">
                                    Internal vault only · Pancake disabled · New V3 RACE
                                </p>
                            </form>
                        )}

                        {(walletError || networkSwitchError) && (
                            <p className="mt-3 text-sm text-red-400">{walletError || networkSwitchError}</p>
                        )}
                        {swapError && <p className="mt-3 text-sm text-red-500">{swapError}</p>}
                        {swapSuccess && <p className="mt-3 text-sm text-emerald-600">{swapSuccess}</p>}
                        {lastTx && (
                            <p className="mt-2 text-xs">
                                <a
                                    href={`${explorer}/tx/${lastTx}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="font-mono text-sky-300 underline"
                                >
                                    View tx on BscScan
                                </a>
                            </p>
                        )}
                    </PanelCard>
                </div>

                {!raceCoin.id_active && (
                    <PanelCard title="Member ID (Race Coin balance)" icon="investment">
                        <p className="mb-4 text-sm text-fintech-muted">
                            Optional: activate member ID using the Race Coin ledger (
                            {formatCoins(raceCoin.id_activation_coins)} RC / {formatUsd(raceCoin.id_activation_usd)}).
                            Swaps credit your wallet BEP-20 RACE, not this ledger balance.
                        </p>
                        <form onSubmit={activateId}>
                            <PrimaryButton
                                type="submit"
                                className="w-full justify-center py-3 normal-case sm:w-auto"
                                disabled={!canActivateId}
                            >
                                {activateForm.processing
                                    ? 'Activating…'
                                    : `Activate ID (${formatCoins(raceCoin.id_activation_coins)} RC)`}
                            </PrimaryButton>
                        </form>
                        <p className="mt-3 text-xs text-fintech-muted">
                            Balance: {formatCoins(raceCoin.balance)} RC
                        </p>
                    </PanelCard>
                )}

                <PanelCard title="Internal Swap history" icon="wallet">
                    {(!internal_swap_transactions || internal_swap_transactions.length === 0) ? (
                        <p className="rx-empty">No Internal Swap transactions yet.</p>
                    ) : (
                        <div className="-mx-1 overflow-hidden rounded-xl border border-fintech-line bg-white sm:mx-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs text-fintech-muted sm:text-sm">
                                    <thead className="border-b border-fintech-line bg-fintech-soft text-[0.65rem] font-semibold uppercase tracking-wide sm:text-xs">
                                        <tr>
                                            <th className="px-3 py-2.5">Date</th>
                                            <th className="px-3 py-2.5">Side</th>
                                            <th className="px-3 py-2.5">In</th>
                                            <th className="px-3 py-2.5">Out</th>
                                            <th className="px-3 py-2.5">Tx</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-fintech-line">
                                        {internal_swap_transactions.map((row) => (
                                            <tr key={row.id} className="hover:bg-fintech-soft/80">
                                                <td className="whitespace-nowrap px-3 py-2.5">
                                                    {row.created_at
                                                        ? new Date(row.created_at).toLocaleString(undefined, {
                                                              month: 'short',
                                                              day: 'numeric',
                                                              hour: '2-digit',
                                                              minute: '2-digit',
                                                          })
                                                        : '—'}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-2.5 font-semibold uppercase text-fintech-ink">
                                                    {row.side}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-2.5 font-mono text-fintech-ink">
                                                    {formatCoins(row.amount_in)} {row.token_in || ''}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-2.5 font-mono text-fintech-ink">
                                                    {row.amount_out != null
                                                        ? `${formatCoins(row.amount_out)} ${row.token_out || ''}`
                                                        : '—'}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-2.5 font-mono">
                                                    {row.tx_hash ? (
                                                        <a
                                                            href={`${explorer}/tx/${row.tx_hash}`}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="text-sky-600 hover:underline"
                                                        >
                                                            {String(row.tx_hash).slice(0, 10)}…
                                                        </a>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </PanelCard>
            </MemberPageShell>
        </AuthenticatedLayout>
    );
}

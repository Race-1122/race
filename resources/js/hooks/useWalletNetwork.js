import {
    configureWeb3Network,
    connectWalletWithNetwork,
    getActiveChainId,
    isChainIdMatch,
    isTestnetMode,
    readWalletChainIdHex,
    switchToConfiguredNetwork,
    subscribeWalletEvents,
} from '@/lib/web3Deposit';
import { hasWeb3Wallet } from '@/lib/web3Auth';
import {
    getWalletProvider,
    hasWalletSession,
    NO_WALLET_MESSAGE,
    resolveSessionWallet,
    restorePersistedProvider,
    watchRaceToken,
} from '@/lib/web3Wallet';
import { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';

const RACE_IMPORT_FLAG_PREFIX = 'race_token_import_v3:';

/**
 * Tracks wallet chain vs Laravel blockchain config; exposes switch/connect helpers.
 */
export function useWalletNetwork({ expectedChainId } = {}) {
    const page = usePage();
    const blockchain = page.props?.blockchain ?? {};
    const boundWallet = String(page.props?.auth?.user?.wallet_address ?? '').trim();
    const targetChainId = Number(
        expectedChainId ?? blockchain.chain_id ?? getActiveChainId(),
    );
    const testnet = targetChainId === 97 || isTestnetMode();

    useEffect(() => {
        configureWeb3Network({ chainId: targetChainId });
    }, [targetChainId]);

    const [chainHex, setChainHex] = useState(null);
    const [chainOk, setChainOk] = useState(true);
    const [switching, setSwitching] = useState(false);
    const [networkError, setNetworkError] = useState('');

    const refreshChain = useCallback(async () => {
        restorePersistedProvider();
        if (!hasWeb3Wallet() || !getWalletProvider()) {
            setChainHex(null);
            setChainOk(true);
            return;
        }

        try {
            const hex = await readWalletChainIdHex();
            setChainHex(hex);
            setChainOk(isChainIdMatch(hex, targetChainId));
        } catch {
            setChainHex(null);
            setChainOk(true);
        }
    }, [targetChainId]);

    useEffect(() => {
        let cancelled = false;
        let unsubscribe = () => {};

        async function boot() {
            if (boundWallet) {
                await resolveSessionWallet({ boundAddress: boundWallet, allowPicker: false }).catch(() => null);
            } else {
                restorePersistedProvider();
            }
            if (cancelled) {
                return;
            }
            unsubscribe();
            unsubscribe = subscribeWalletEvents({
                onChainChanged: refreshChain,
                onAccountsChanged: refreshChain,
                onConnect: refreshChain,
                onDisconnect: refreshChain,
            });
            await refreshChain();
        }

        boot();
        return () => {
            cancelled = true;
            unsubscribe();
        };
    }, [boundWallet, refreshChain, targetChainId]);

    const switchNetwork = useCallback(async () => {
        if (!hasWeb3Wallet()) {
            const message = NO_WALLET_MESSAGE;
            setNetworkError(message);
            throw new Error(message);
        }

        if (boundWallet) {
            await resolveSessionWallet({ boundAddress: boundWallet, allowPicker: false }).catch(() => null);
        }

        setSwitching(true);
        setNetworkError('');
        try {
            await switchToConfiguredNetwork(targetChainId);
            await refreshChain();
        } catch (error) {
            const message = error?.message || 'Network switch failed.';
            setNetworkError(message);
            setChainOk(false);
            throw error;
        } finally {
            setSwitching(false);
        }
    }, [targetChainId, refreshChain, boundWallet]);

    const promptRaceTokenImport = useCallback(async () => {
        const token = String(
            blockchain?.contracts?.race_token
                || blockchain?.token?.race_token
                || blockchain?.race_token
                || '',
        ).trim();
        if (!/^0x[a-fA-F0-9]{40}$/.test(token)) {
            return;
        }
        const flagKey = `${RACE_IMPORT_FLAG_PREFIX}${token.toLowerCase()}`;
        try {
            if (typeof window !== 'undefined' && window.sessionStorage?.getItem(flagKey) === '1') {
                return;
            }
        } catch {
            /* ignore storage */
        }
        try {
            await watchRaceToken({
                address: token,
                symbol: blockchain?.token?.token_symbol || blockchain?.token_symbol || 'RACE',
                decimals: Number(blockchain?.token?.token_decimals ?? blockchain?.token_decimals ?? 18) || 18,
                image: blockchain?.token?.token_import_image || blockchain?.token_import_image,
            });
            try {
                window.sessionStorage?.setItem(flagKey, '1');
            } catch {
                /* ignore */
            }
        } catch (error) {
            // User may dismiss wallet add-token prompt; connection still succeeded.
            if (!/cancel|reject|denied|4001|did not add/i.test(String(error?.message || ''))) {
                console.warn('RACE token import skipped:', error?.message || error);
            }
        }
    }, [blockchain]);

    const connectWallet = useCallback(async () => {
        setSwitching(true);
        setNetworkError('');
        try {
            const { address } = await connectWalletWithNetwork(targetChainId, {
                boundAddress: boundWallet,
                allowPicker: !boundWallet && !hasWalletSession(),
            });
            await refreshChain();
            await promptRaceTokenImport();
            return address;
        } catch (error) {
            const raw = String(error?.message || '');
            const cancelled = /cancel|reject|denied|4001/i.test(raw);
            const message = cancelled
                ? 'Wallet connection was cancelled. Approve the request in the wallet, then tap Retry.'
                : (raw || 'Wallet connection failed. Retry.');
            setNetworkError(message);
            throw error;
        } finally {
            setSwitching(false);
        }
    }, [targetChainId, refreshChain, boundWallet, promptRaceTokenImport]);

    return {
        targetChainId,
        isTestnet: testnet,
        chainHex,
        chainOk,
        switching,
        networkError,
        refreshChain,
        switchNetwork,
        connectWallet,
        networkLabel: testnet ? 'BSC Testnet' : 'BNB Smart Chain',
        connectedLabel: testnet ? 'Connected to BSC Testnet' : 'Connected to BNB Smart Chain',
        switchButtonLabel: testnet ? 'Switch to BSC Testnet' : 'Switch to BNB Smart Chain',
    };
}

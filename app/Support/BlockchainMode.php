<?php

namespace App\Support;

class BlockchainMode
{
    /** Project TestnetMockUSDT on BSC Testnet — only used when APP_ENV is not production. */
    private const TESTNET_USDT = '0xe30fb617215c4eb5a0e4e6b1a5f537c0e28c8fec';

    /**
     * Chain ID for Web3 UI and wallet switching.
     * Production always follows BSC_CHAIN_ID (live = mainnet 56). Testnet USDT only forces 97 outside production.
     */
    public static function effectiveChainId(): int
    {
        $chainId = (int) config('blockchain.chain_id', 56);

        if (app()->environment('production')) {
            return $chainId > 0 ? $chainId : 56;
        }

        $usdt = strtolower(trim((string) config('blockchain.contracts.usdt', '')));

        if ($usdt === self::TESTNET_USDT) {
            return 97;
        }

        return $chainId > 0 ? $chainId : 56;
    }

    public static function blockchainOnly(): bool
    {
        return config('blockchain.rewards_engine') === 'blockchain_only';
    }

    /**
     * On-chain participation/ICO enabled when Community Engine is configured.
     * Live mainnet and testnet both use this gate (no separate testnet-only path).
     */
    public static function onChainEnabled(): bool
    {
        $engine = trim((string) config('blockchain.contracts.community_engine', ''));
        if ($engine !== '') {
            return true;
        }

        return self::blockchainOnly()
            || (bool) config('participation_contract.on_chain.enabled', false);
    }

    public static function assertReadOnlyRewards(): void
    {
        if (! self::blockchainOnly()) {
            return;
        }

        // Community Rewards Program (referral / leadership / team / ROI share / EMI)
        // still settles in Laravel; Engine mint covers on-chain stake ROI only.
        if (config('income.community_payouts_in_blockchain_only', true)
            || config('income.auto_claim.enabled', true)) {
            return;
        }

        throw new \RuntimeException(
            'Laravel reward calculation is disabled. Blockchain is the only rewards engine.',
        );
    }

    /**
     * New package / participation rows from Laravel (POST /investments, InvestmentRecorder).
     * Live default: forbidden — stake create is on-chain only; compound stays off-chain.
     */
    public static function allowInternalStakeCreate(): bool
    {
        return (bool) config('income.allow_internal_stake', false);
    }

    public static function assertInternalStakeCreateAllowed(): void
    {
        if (! self::allowInternalStakeCreate()) {
            throw new \RuntimeException(
                'Internal stake create is disabled. Open stakes on-chain only; use off-chain compound for virtual income.',
            );
        }
    }
}
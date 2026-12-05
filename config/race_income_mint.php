<?php

/**
 * Virtual income → RaceIncomeModule.settleTo (credit+mint) on withdraw.
 * Requires Multisig: RaceCoin.setIncomeModule(module) + IncomeModule.setPoster(EOA, true).
 */
return [

    /** When true, user withdraw mints RACE to wallet and completes without admin USDT approval. */
    'enabled' => filter_var(env('RACE_INCOME_MINT_ON_WITHDRAW', false), FILTER_VALIDATE_BOOL),

    'rpc_url' => env('BSC_RPC_URL', env('RACE_INCOME_MINT_RPC', 'https://bsc-dataseed1.bnbchain.org')),

    'race_token' => env('RACE_TOKEN_CONTRACT', ''),

    'income_module' => env('RACE_INCOME_MODULE', env('RACE_INCOME_MODULE_CONTRACT', '')),

    /** Income kind for settleTo (1..6). Default 6 = team/other. */
    'default_kind' => (int) env('RACE_INCOME_MINT_KIND', 6),

    /**
     * EOA that Multisig set as IncomeModule poster (same key as legacy "minter").
     * Private key only on server — never commit.
     */
    'minter_address' => env('RACE_INCOME_MINTER_ADDRESS', ''),
    'minter_private_key' => env('RACE_INCOME_MINTER_PRIVATE_KEY', ''),

    /**
     * Claim-by-mint for stakes the Engine's 24h wallet cooldown blocks (one on-chain claim per wallet/day).
     * Needs the same minter setup as mint-on-withdraw (Multisig setMinter + RACE_INCOME_MINT_ON_WITHDRAW=true).
     */
    'stake_claim_enabled' => filter_var(env('RACE_STAKE_MINT_CLAIM_ENABLED', false), FILTER_VALIDATE_BOOL),

    /** Max whole days paid per stake per claim (mirrors Engine MAX_REWARD_DAYS). */
    'stake_claim_max_days' => (int) env('RACE_STAKE_MINT_CLAIM_MAX_DAYS', 30),

    /** Morning auto-claim (04:00 IST): max days credited per stake per run (usually 1). */
    'stake_claim_auto_max_days' => (int) env('RACE_STAKE_MINT_CLAIM_AUTO_MAX_DAYS', 1),

    /** Daily auto virtual claim time (Asia/Kolkata). Live Engine claimReward still needs the user wallet. */
    'stake_claim_auto_at' => env('RACE_STAKE_MINT_CLAIM_AUTO_AT', '04:00'),


    /** Node+ethers script path (relative to base_path). */
    'mint_script' => env('RACE_INCOME_MINT_SCRIPT', 'contracts/scripts/mint-race-to-wallet.js'),
];

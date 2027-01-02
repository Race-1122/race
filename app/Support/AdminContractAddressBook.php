<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Read-only contract labels for admin hub pages (from config/blockchain.php).
 */
final class AdminContractAddressBook
{
    /**
     * @return list<array{label: string, key: string, address: string}>
     */
    public static function swapRelated(): array
    {
        return self::rows([
            'race_token' => __('RaceCoin (RACE)'),
            'swap_controller' => __('Swap Controller'),
            'internal_swap' => __('Internal Swap'),
            'pancake_race_usdt_pair' => __('Pancake RACE/USDT pair'),
            'pancake_router' => __('Pancake Router'),
            'usdt' => __('USDT (BEP-20)'),
            'wallet_race_stake' => __('Wallet RACE Stake'),
            'wallet_race_stake_legacy' => __('Wallet RACE Stake (legacy)'),
            'community_engine' => __('Community Engine'),
        ]);
    }

    /**
     * @return list<array{label: string, key: string, address: string}>
     */
    public static function stakeRelated(): array
    {
        return self::rows([
            'community_engine' => __('Community Engine'),
            'participation' => __('Participation'),
            'wallet_race_stake' => __('Wallet RACE Stake'),
            'ico' => __('ICO contract'),
            'reward_vault' => __('Reward vault'),
            'wallet_race_stake_reward_vault' => __('WRS reward vault'),
        ]);
    }

    /**
     * @param array<string, string> $labels
     *
     * @return list<array{label: string, key: string, address: string}>
     */
    private static function rows(array $labels): array
    {
        $contracts = (array) config('blockchain.contracts', []);
        $out = [];
        foreach ($labels as $key => $label) {
            $out[] = [
                'key' => $key,
                'label' => $label,
                'address' => trim((string) ($contracts[$key] ?? '')),
            ];
        }

        return $out;
    }
}
<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Multisig calldata helpers for future Pancake DEX fee knobs on RaceSwapController.
 * Website/admin may display these only — no on-chain bypass.
 *
 * Selectors via ethers.id:
 *   setPancakeSellFeeBps(uint256) → 0x...
 *   setPancakeEnabled(bool) → existing
 *   setFeeRecipient(address) → existing
 */
final class RaceDexFeeCalldata
{
    /** setPancakeSellFeeBps(uint256) — ethers.id */
    public const SET_PANCAKE_SELL_FEE_BPS = '64b239a8';

    /** setPancakeEnabled(bool) */
    public const SET_PANCAKE_ENABLED = 'bfc42663';

    /** setFeeRecipient(address) — Controller Pancake USDT fee wallet */
    public const SET_FEE_RECIPIENT = 'e74b981b';

    public static function setPancakeSellFeeBps(int $bps): string
    {
        if ($bps < 0 || $bps > 1000) {
            throw new \InvalidArgumentException('bps must be 0..1000');
        }

        return '0x'.self::SET_PANCAKE_SELL_FEE_BPS.str_pad(dechex($bps), 64, '0', STR_PAD_LEFT);
    }

    public static function setPancakeEnabled(bool $enabled): string
    {
        return '0x'.self::SET_PANCAKE_ENABLED.str_pad($enabled ? '1' : '0', 64, '0', STR_PAD_LEFT);
    }

    public static function setFeeRecipient(string $wallet): string
    {
        $wallet = strtolower(trim($wallet));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $wallet)) {
            throw new \InvalidArgumentException('bad wallet');
        }

        return '0x'.self::SET_FEE_RECIPIENT.str_pad(substr($wallet, 2), 64, '0', STR_PAD_LEFT);
    }
}

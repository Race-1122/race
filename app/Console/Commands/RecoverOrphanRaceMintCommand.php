<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Income\WithdrawalService;
use Illuminate\Console\Command;

/**
 * Recover when RACE was minted on-chain but Laravel debit/withdrawal row failed.
 *
 * Example:
 *   php artisan race:recover-orphan-mint \
 *     --wallet=0xc75b... \
 *     --tx=0xfa76... \
 *     --gross=12.50
 */
class RecoverOrphanRaceMintCommand extends Command
{
    protected $signature = 'race:recover-orphan-mint
        {--wallet= : User wallet_address (0x…)}
        {--user= : User id (optional if wallet set)}
        {--tx= : On-chain settleTo / mint tx hash}
        {--gross= : Gross USD withdrawn (before fees)}
        {--bucket=other : daily_claim|other}';

    protected $description = 'Link orphan RACE mint tx to withdrawal + debit virtual income wallet';

    public function handle(WithdrawalService $withdrawals): int
    {
        $tx = (string) $this->option('tx');
        $gross = (string) $this->option('gross');
        $wallet = strtolower(trim((string) $this->option('wallet')));
        $userId = $this->option('user');
        $bucket = (string) $this->option('bucket');

        if ($tx === '' || $gross === '') {
            $this->error('--tx and --gross are required');

            return self::FAILURE;
        }

        $user = null;
        if ($userId !== null && $userId !== '') {
            $user = User::query()->find((int) $userId);
        } elseif ($wallet !== '') {
            $user = User::query()->whereRaw('LOWER(wallet_address) = ?', [$wallet])->first();
        }

        if (! $user) {
            $this->error('User not found');

            return self::FAILURE;
        }

        $destination = strtolower(trim((string) ($user->wallet_address ?: $wallet)));
        if ($destination === '') {
            $this->error('User has no wallet_address');

            return self::FAILURE;
        }

        $result = $withdrawals->recoverOrphanRaceMint($user, $tx, $gross, $destination, $bucket);
        if (! ($result['ok'] ?? false)) {
            $this->error($result['message'] ?? 'failed');

            return self::FAILURE;
        }

        $this->info(($result['message'] ?? 'ok').' withdrawal_id='.($result['withdrawal_id'] ?? '—'));

        return self::SUCCESS;
    }
}

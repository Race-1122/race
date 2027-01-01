<?php

namespace App\Services\Income;

use App\Models\RaceCoinSwap;
use App\Models\User;
use App\Models\UserFundTransaction;
use App\Models\UserWallet;
use App\Services\Blockchain\BscJsonRpcClient;
use App\Services\Blockchain\RaceInternalSwapPriceService;
use App\Services\Blockchain\RacePancakePriceService;
use App\Services\Ledger\UserFundTransactionRecorder;
use App\Support\RewardPlan;
use Illuminate\Support\Facades\DB;

class RaceCoinService
{
    /**
     * Soft display quote: InternalSwap → Pancake → ICO phase.
     * Prefer liveSwapPriceUsd() / requireWithdrawLivePriceUsd() for income RACE conversion.
     */
    public function priceUsd(): float
    {
        $swap = app(RaceInternalSwapPriceService::class)->priceUsd();
        if ($swap !== null && $swap > 0) {
            return $swap;
        }

        $pancake = app(RacePancakePriceService::class)->priceUsd();
        if ($pancake !== null && $pancake > 0) {
            return $pancake;
        }

        return $this->icoPhasePriceUsd();
    }

    /**
     * Withdraw mint: InternalSwap live only (no Pancake / ICO / stake-time price).
     *
     * @throws \RuntimeException
     */
    public function requireWithdrawLivePriceUsd(int $maxAttempts = 10): float
    {
        return app(RaceInternalSwapPriceService::class)->requireLivePriceUsd($maxAttempts);
    }

    /**
     * Income / daily-claim / compound RACE show+credit: today's InternalSwap price.
     * Stake-time Engine reward_price / ICO buy price are historical only — never reuse here.
     *
     * @throws \RuntimeException when InternalSwap cannot be read
     */
    public function liveSwapPriceUsd(int $maxAttempts = 5): float
    {
        try {
            return $this->requireWithdrawLivePriceUsd($maxAttempts);
        } catch (\Throwable $e) {
            $soft = app(RaceInternalSwapPriceService::class)->priceUsd();
            if ($soft !== null && $soft > 0) {
                return $soft;
            }

            throw new \RuntimeException(
                'Live InternalSwap price unavailable for income RACE conversion.',
                0,
                $e instanceof \Throwable ? $e : null,
            );
        }
    }

    public function liveSwapPriceUsdtString(int $decimals = 18): string
    {
        return number_format($this->liveSwapPriceUsd(), $decimals, '.', '');
    }

    public function icoPhasePriceUsd(): float
    {
        $phase = (int) config('ico.current_phase_id', 1);
        $price = (float) config("ico.phases.{$phase}.price_usd", 0.25);

        return $price > 0 ? $price : 0.25;
    }

    public function formattedPriceUsd(int $decimals = 4): string
    {
        return number_format($this->priceUsd(), $decimals, '.', '');
    }

    public function formattedLiveSwapPriceUsd(int $decimals = 4): string
    {
        return number_format($this->liveSwapPriceUsd(), $decimals, '.', '');
    }

    public function coinsForUsdt(float $usdtAmount): string
    {
        try {
            return $this->coinsForUsdtAtPrice($usdtAmount, $this->liveSwapPriceUsd());
        } catch (\Throwable) {
            return $this->coinsForUsdtAtPrice($usdtAmount, $this->priceUsd());
        }
    }

    public function coinsForUsdtAtPrice(float $usdtAmount, float $price): string
    {
        if ($price <= 0) {
            return '0.0000';
        }

        return number_format($usdtAmount / $price, 4, '.', '');
    }

    public function usdForCoins(float $coins): string
    {
        return number_format($coins * $this->priceUsd(), 2, '.', '');
    }

    public function idActivationCoinsRequired(): string
    {
        $usd = (float) config('race_coin.id_activation_usd', RewardPlan::builtForGrowth()['min_amount_usd'] ?? 50);

        return $this->coinsForUsdt($usd);
    }

    public function currentBalance(User $user): string
    {
        $user->loadMissing('userWallet');

        return number_format((float) ($user->userWallet?->race_coin_balance ?? 0), 4, '.', '');
    }

    public function currentBalanceFloat(User $user): float
    {
        return (float) $this->currentBalance($user);
    }

    public function creditFromSwap(User $user, float $usdtAmount, string $txHash): RaceCoinSwap
    {
        $coins = $this->coinsForUsdt($usdtAmount);
        $usdtStr = number_format($usdtAmount, 2, '.', '');

        return DB::transaction(function () use ($user, $usdtStr, $coins, $txHash) {
            $wallet = $this->lockWallet($user);
            $newBalance = bcadd((string) $wallet->race_coin_balance, $coins, 4);

            $wallet->forceFill(['race_coin_balance' => $newBalance])->save();

            $row = RaceCoinSwap::query()->create([
                'user_id' => $user->id,
                'swap_type' => RaceCoinSwap::TYPE_SWAP_CREDIT,
                'usdt_amount' => $usdtStr,
                'coins_amount' => $coins,
                'balance_after_coins' => $newBalance,
                'tx_hash' => strtolower($txHash),
                'meta' => [
                    'price_usd' => $this->priceUsd(),
                    'method' => 'web3_usdt',
                ],
            ]);

            app(UserFundTransactionRecorder::class)->record(
                $user,
                UserFundTransaction::TYPE_RACE_COIN_SWAP,
                UserFundTransaction::DIR_IN,
                $usdtStr,
                $coins,
                $txHash,
                null,
                RaceCoinSwap::class,
                $row->id,
                'Internal swap USDT → Race Coin',
                ['price_usd' => $this->priceUsd()],
            );

            return $row;
        });
    }

    public function debitForInvestment(User $user, string $amountUsd, int $investmentId): void
    {
        $coins = $this->coinsForUsdt((float) $amountUsd);
        $amountStr = number_format((float) $amountUsd, 2, '.', '');

        $wallet = $this->lockWallet($user);
        $balance = number_format((float) $wallet->race_coin_balance, 4, '.', '');

        if (bccomp($balance, $coins, 4) < 0) {
            throw new \InvalidArgumentException(
                __('Insufficient Race Coin balance. You need :coins RC for this investment.', [
                    'coins' => $coins,
                ]),
            );
        }

        $newBalance = bcsub($balance, $coins, 4);
        $wallet->forceFill(['race_coin_balance' => $newBalance])->save();

        RaceCoinSwap::query()->create([
            'user_id' => $user->id,
            'swap_type' => RaceCoinSwap::TYPE_INVESTMENT_DEBIT,
            'usdt_amount' => $amountStr,
            'coins_amount' => '-'.$coins,
            'balance_after_coins' => $newBalance,
            'tx_hash' => null,
            'meta' => [
                'price_usd' => $this->priceUsd(),
                'investment_id' => $investmentId,
            ],
        ]);
    }

    public function activateIdWithCoins(User $user): void
    {
        if ($user->id_activated_at !== null) {
            throw new \InvalidArgumentException(__('Your member ID is already active.'));
        }

        $required = $this->idActivationCoinsRequired();

        DB::transaction(function () use ($user, $required) {
            $wallet = $this->lockWallet($user);
            $balance = number_format((float) $wallet->race_coin_balance, 4, '.', '');

            if (bccomp($balance, $required, 4) < 0) {
                throw new \InvalidArgumentException(
                    __('Insufficient Race Coin balance. You need :coins coins to activate your ID.', [
                        'coins' => $required,
                    ]),
                );
            }

            $newBalance = bcsub($balance, $required, 4);
            $wallet->forceFill(['race_coin_balance' => $newBalance])->save();

            RaceCoinSwap::query()->create([
                'user_id' => $user->id,
                'swap_type' => RaceCoinSwap::TYPE_ACTIVATION_DEBIT,
                'usdt_amount' => $this->usdForCoins((float) $required),
                'coins_amount' => '-'.$required,
                'balance_after_coins' => $newBalance,
                'tx_hash' => null,
                'meta' => [
                    'price_usd' => $this->priceUsd(),
                    'activation' => true,
                ],
            ]);

            $user->forceFill(['id_activated_at' => now()])->save();
        });
    }

    /**
     * Race available for in-app compound (DB balance synced up from chain when higher).
     */
    public function spendableRaceCoins(User $user): string
    {
        $db = $this->currentBalance($user);
        $chain = $this->onChainWalletRaceCoins($user);
        if ($chain === null) {
            return $db;
        }

        return bccomp($chain, $db, 4) > 0 ? $chain : $db;
    }

    public function syncWalletRaceFromChainIfHigher(User $user): void
    {
        $chain = $this->onChainWalletRaceCoins($user);
        if ($chain === null || bccomp($chain, '0', 4) <= 0) {
            return;
        }

        $wallet = $this->lockWallet($user);
        $db = number_format((float) $wallet->race_coin_balance, 4, '.', '');
        if (bccomp($chain, $db, 4) <= 0) {
            return;
        }

        $wallet->forceFill(['race_coin_balance' => $chain])->save();
    }

    public function debitForStakeCompound(User $user, string $amountUsd, string $coins, int $stakeIndex): void
    {
        $amountStr = number_format((float) $amountUsd, 4, '.', '');
        $coins = number_format((float) $coins, 8, '.', '');

        $wallet = $this->lockWallet($user);
        $balance = number_format((float) $wallet->race_coin_balance, 4, '.', '');

        if (bccomp($balance, $coins, 4) < 0) {
            throw new \InvalidArgumentException(
                __('Insufficient Race Coin balance. You need :coins RACE to compound.', [
                    'coins' => $coins,
                ]),
            );
        }

        $newBalance = bcsub($balance, $coins, 4);
        $wallet->forceFill(['race_coin_balance' => $newBalance])->save();

        RaceCoinSwap::query()->create([
            'user_id' => $user->id,
            'swap_type' => RaceCoinSwap::TYPE_COMPOUND_STAKE_DEBIT,
            'usdt_amount' => $amountStr,
            'coins_amount' => '-'.$coins,
            'balance_after_coins' => $newBalance,
            'tx_hash' => null,
            'meta' => [
                'price_usd' => $this->liveSwapPriceUsd(),
                'stake_index' => $stakeIndex,
            ],
        ]);
    }

    public function onChainWalletRaceCoins(User $user): ?string
    {
        $wallet = strtolower(trim((string) ($user->wallet_address ?? '')));
        $token = strtolower(trim((string) config('blockchain.contracts.race_token', '')));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $wallet) || ! preg_match('/^0x[a-f0-9]{40}$/', $token)) {
            return null;
        }

        try {
            $rpc = BscJsonRpcClient::fromConfig();
            $data = '0x70a08231'.str_pad(substr($wallet, 2), 64, '0', STR_PAD_LEFT);
            $raw = $rpc->call('eth_call', [['to' => $token, 'data' => $data], 'latest']);
            if (! is_string($raw) || ! preg_match('/^0x[0-9a-fA-F]+$/', $raw)) {
                return null;
            }
            $hex = ltrim(substr($raw, 2), '0');
            if ($hex === '') {
                return '0.0000';
            }
            $dec = '0';
            foreach (str_split($hex) as $ch) {
                $dec = bcadd(bcmul($dec, '16', 0), (string) hexdec($ch), 0);
            }
            $decimals = (int) config('blockchain.race_token_decimals', 18);

            return number_format((float) bcdiv($dec, bcpow('10', (string) $decimals, 0), 8), 4, '.', '');
        } catch (\Throwable) {
            return null;
        }
    }

    private function lockWallet(User $user): UserWallet
    {
        $wallet = UserWallet::query()
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        if ($wallet !== null) {
            return $wallet;
        }

        return UserWallet::query()->create([
            'user_id' => $user->id,
            'balance_usd' => $user->balance_usd ?? 0,
            'race_coin_balance' => 0,
        ]);
    }
}

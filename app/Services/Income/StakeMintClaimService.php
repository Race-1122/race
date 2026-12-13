<?php

namespace App\Services\Income;

use App\Models\BlockchainEngineStake;
use App\Models\BlockchainParticipation;
use App\Models\IncomeWalletTransaction;
use App\Models\StakeMintAdvance;
use App\Models\StakeMintClaim;
use App\Models\User;
use App\Services\Blockchain\CommunityEngineRpcReader;
use App\Services\Blockchain\RaceCoinDirectMintService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Claim remaining Engine stakes (after the one on-chain claim / 24h) into Virtual Income (USDT-notional).
 *
 * No RACE is minted on this claim. When the member later withdraws Virtual → wallet, the existing
 * WithdrawalService path applies: Admin Fee + 10% Team Reward, then RaceCoin.mint(net) to the wallet
 * (requires Multisig setMinter + RACE_INCOME_MINT_ON_WITHDRAW).
 *
 * The Engine still counts those days as owed, so every virtual credit is tracked as an "advance" per stake.
 * When the Engine later pays the same days, the advance is recouped from virtual income — no double pay.
 */
class StakeMintClaimService
{
    private const SECONDS_PER_DAY = 86400;

    public function __construct(
        protected RaceCoinDirectMintService $mint,
        protected IncomeClaimService $window,
        protected WalletBalanceService $wallets,
        protected VirtualIncomeWalletService $virtualWallet,
    ) {}

    public function enabled(): bool
    {
        // Admin "Go live" only. Mint/minter is required later at virtual→wallet withdraw, not at claim.
        return \App\Models\SiteSetting::stakeMintClaimEnabled();
    }

    // ── Chain reads (overridable in tests) ──────────────────────────────────

    protected function reader(): ?CommunityEngineRpcReader
    {
        return CommunityEngineRpcReader::fromConfig();
    }

    protected function walletRaceReader(): ?CommunityEngineRpcReader
    {
        return CommunityEngineRpcReader::fromWalletRaceConfig();
    }

    protected function walletRaceLegacyReader(): ?CommunityEngineRpcReader
    {
        return CommunityEngineRpcReader::fromWalletRaceLegacyConfig();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readEngineStake(string $wallet, int $index): ?array
    {
        return $this->reader()?->readStakeAt($wallet, $index);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readWalletRaceStake(string $wallet, int $index): ?array
    {
        return $this->walletRaceReader()?->readStakeAt($wallet, $index);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readWalletRaceLegacyStake(string $wallet, int $index): ?array
    {
        return $this->walletRaceLegacyReader()?->readStakeAt($wallet, $index);
    }

    /**
     * Engine first (ICO / participation). Then new-token WRS, then legacy WRS
     * (pre–0xd1ae stakes like RC1179 on 0xbcb767…).
     *
     * @return array<string, mixed>|null
     */
    protected function readStake(string $wallet, int $index): ?array
    {
        $engine = $this->readEngineStake($wallet, $index);
        if ($this->isOnChainLiveStake($engine)) {
            return $engine;
        }

        $walletRace = $this->readWalletRaceStake($wallet, $index);
        if ($this->isOnChainLiveStake($walletRace)) {
            return $walletRace;
        }

        $legacy = $this->readWalletRaceLegacyStake($wallet, $index);
        if ($this->isOnChainLiveStake($legacy)) {
            return $legacy;
        }

        return $engine ?? $walletRace ?? $legacy;
    }

    /**
     * @param  array<string, mixed>|null  $stake
     */
    protected function isOnChainLiveStake(?array $stake): bool
    {
        if ($stake === null) {
            return false;
        }
        if (! empty($stake['withdrawn'])) {
            return false;
        }

        return bccomp((string) ($stake['principal_usdt'] ?? '0'), '0', 18) > 0;
    }

    protected function readEngineStakeCount(string $wallet): ?int
    {
        return $this->reader()?->readStakeCount($wallet);
    }

    protected function readWalletRaceStakeCount(string $wallet): ?int
    {
        return $this->walletRaceReader()?->readStakeCount($wallet);
    }

    protected function readWalletRaceLegacyStakeCount(string $wallet): ?int
    {
        return $this->walletRaceLegacyReader()?->readStakeCount($wallet);
    }

    /**
     * Max across Engine + new WRS + legacy WRS so old wallet_race stakers still claim.
     */
    protected function readStakeCount(string $wallet): ?int
    {
        $engine = $this->readEngineStakeCount($wallet);
        $walletRace = $this->readWalletRaceStakeCount($wallet);
        $legacy = $this->readWalletRaceLegacyStakeCount($wallet);
        if ($engine === null && $walletRace === null && $legacy === null) {
            return null;
        }

        return max((int) ($engine ?? 0), (int) ($walletRace ?? 0), (int) ($legacy ?? 0));
    }

    /**
     * Every open indexed stake row. Same stake_index can exist twice (ICO + wallet_race);
     * each row is its own daily payout.
     *
     * @return list<array{stake_index: int, row_id: int}>
     */
    protected function cronStakeTargetsFromDb(User $user): array
    {
        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return [];
        }

        $targets = $this->openStakeRows($user)
            ->map(fn (BlockchainEngineStake $row) => [
                'stake_index' => (int) $row->stake_index,
                'row_id' => (int) $row->id,
            ])
            ->values()
            ->all();

        if (! Schema::hasTable('blockchain_participations')) {
            return $targets;
        }

        $covered = BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where('withdrawn', false)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->where('principal_usdt', '>', 0)
            ->where('daily_rate_bps', '>', 0)
            ->where(function ($q) {
                $q->whereNull('source_type')
                    ->orWhere('source_type', '!=', BlockchainEngineStake::SOURCE_WALLET_RACE);
            })
            ->pluck('stake_index')
            ->map(fn ($index) => (int) $index)
            ->all();

        $enginePrincipals = [];
        foreach ($this->openStakeRows($user) as $row) {
            $enginePrincipals[(int) $row->stake_index][] = number_format((float) $row->principal_usdt, 2, '.', '');
        }

        $seen = [];
        $parts = BlockchainParticipation::query()
            ->where('user_id', $user->id)
            ->orderBy('stake_index')
            ->orderByDesc('principal_usdt')
            ->get();
        foreach ($parts as $part) {
            $index = (int) $part->stake_index;
            if (isset($seen[$index]) || in_array($index, $covered, true)) {
                continue;
            }
            $partPrincipal = number_format((float) $part->principal_usdt, 2, '.', '');
            if (in_array($partPrincipal, $enginePrincipals[$index] ?? [], true)) {
                continue;
            }
            $seen[$index] = true;
            $targets[] = [
                'stake_index' => $index,
                'row_id' => 0,
                'participation_id' => (int) $part->id,
            ];
        }

        return $targets;
    }

    /**
     * Active package = one principal per real stake.
     * A participation is not added again when an open engine row already has that same principal.
     *
     * @return array{principal: string, count: int}
     */
    public function activePackage(User $user): array
    {
        $principal = '0';
        $count = 0;
        foreach ($this->cronStakeTargetsFromDb($user) as $target) {
            $participationId = (int) ($target['participation_id'] ?? 0);
            $stake = $participationId > 0
                ? $this->readParticipationStake($user, $participationId)
                : $this->readIndexedStake($user, (int) $target['stake_index'], (int) $target['row_id']);
            if ($stake === null || bccomp((string) ($stake['principal_usdt'] ?? '0'), '0', 8) <= 0) {
                continue;
            }
            $principal = bcadd($principal, number_format((float) $stake['principal_usdt'], 2, '.', ''), 2);
            $count++;
        }

        return [
            'principal' => $principal,
            'count' => $count,
        ];
    }

    protected function openStakeRows(User $user)
    {
        return BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where('withdrawn', false)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->where('principal_usdt', '>', 0)
            ->where('daily_rate_bps', '>', 0)
            ->orderBy('stake_index')
            ->orderBy('id')
            ->get();
    }

    /**
     * Build the stake shape used by reward/cron math from an indexed DB row.
     *
     * @return array<string, mixed>|null
     */
    protected function readIndexedStake(User $user, int $stakeIndex, int $rowId = 0): ?array
    {
        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return null;
        }

        $query = BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where('withdrawn', false);
        if ($rowId > 0) {
            $query->where('id', $rowId);
        } else {
            $query->where('stake_index', $stakeIndex);
        }

        $row = $query
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->first();

        if ($row === null || bccomp((string) $row->principal_usdt, '0', 18) <= 0) {
            return null;
        }

        $started = (int) ($row->started_at ?? 0);
        $adv = StakeMintAdvance::query()
            ->where('user_id', $user->id)
            ->where('stake_index', $stakeIndex)
            ->value('last_onchain_reward_at');
        $lastRewardAt = (int) ($adv ?? 0);
        if ($lastRewardAt <= 0) {
            $lastClaimAt = StakeMintClaim::query()
                ->where('user_id', $user->id)
                ->where('stake_index', $stakeIndex)
                ->where('status', StakeMintClaim::STATUS_COMPLETED)
                ->where(function ($q) {
                    $q->whereNull('meta->overlay_compound_daily')
                        ->orWhere('meta->overlay_compound_daily', false)
                        ->orWhere('meta->overlay_compound_daily', 0);
                })
                ->orderByDesc('id')
                ->value('created_at');
            if ($lastClaimAt !== null) {
                $lastRewardAt = $lastClaimAt instanceof \DateTimeInterface
                    ? $lastClaimAt->getTimestamp()
                    : (int) strtotime((string) $lastClaimAt);
            }
        }
        if ($lastRewardAt <= 0) {
            $lastRewardAt = $started > 0 ? $started : max(0, $this->now() - self::SECONDS_PER_DAY);
        }

        $built = [
            'principal_usdt' => (string) $row->principal_usdt,
            'staked_race' => (string) ($row->staked_race ?? '0'),
            'lock_seconds' => (int) ($row->lock_seconds ?? 0),
            'started_at' => $started,
            'unlock_at' => (int) ($row->unlock_at ?? 0),
            'last_reward_at' => $lastRewardAt,
            'daily_rate_bps' => (int) ($row->daily_rate_bps ?? 0),
            'withdrawn' => false,
            'source_type' => (string) ($row->source_type ?? ''),
            'from_indexed_db' => true,
            'stake_row_id' => (int) $row->id,
        ];

        return $this->applySyncedParticipationPrincipal($user, $row, $built);
    }

    /**
     * Engine/ICO rows often store a small principal. The synced participation is the real stake.
     * Apply it once, on the oldest non-wallet row for that stake index.
     *
     * @param  array<string, mixed>  $stake
     * @return array<string, mixed>
     */
    protected function applySyncedParticipationPrincipal(User $user, BlockchainEngineStake $row, array $stake): array
    {
        $source = strtolower((string) ($row->source_type ?? ''));
        if ($source === BlockchainEngineStake::SOURCE_WALLET_RACE || ! Schema::hasTable('blockchain_participations')) {
            return $stake;
        }

        $oldestId = (int) BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where('stake_index', (int) $row->stake_index)
            ->where('withdrawn', false)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->where('principal_usdt', '>', 0)
            ->where('daily_rate_bps', '>', 0)
            ->where(function ($q) {
                $q->whereNull('source_type')
                    ->orWhere('source_type', '!=', BlockchainEngineStake::SOURCE_WALLET_RACE);
            })
            ->orderBy('id')
            ->value('id');
        if ($oldestId !== (int) $row->id) {
            return $stake;
        }

        $part = BlockchainParticipation::query()
            ->where('user_id', $user->id)
            ->where('stake_index', (int) $row->stake_index)
            ->orderByDesc('principal_usdt')
            ->first();
        if ($part === null || bccomp((string) $part->principal_usdt, (string) $stake['principal_usdt'], 8) <= 0) {
            return $stake;
        }

        $stake['principal_usdt'] = (string) $part->principal_usdt;
        if ((int) $part->daily_rate_bps > 0) {
            $stake['daily_rate_bps'] = (int) $part->daily_rate_bps;
        }
        if ((int) $part->lock_seconds > 0) {
            $stake['lock_seconds'] = (int) $part->lock_seconds;
        }
        $stake['principal_source'] = 'blockchain_participations';

        return $stake;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readParticipationStake(User $user, int $participationId): ?array
    {
        $part = BlockchainParticipation::query()
            ->where('user_id', $user->id)
            ->whereKey($participationId)
            ->first();
        if ($part === null || bccomp((string) $part->principal_usdt, '0', 8) <= 0 || (int) $part->daily_rate_bps <= 0) {
            return null;
        }

        $stakeIndex = (int) $part->stake_index;
        $adv = (int) (StakeMintAdvance::query()
            ->where('user_id', $user->id)
            ->where('stake_index', $stakeIndex)
            ->value('last_onchain_reward_at') ?? 0);
        $lastRewardAt = $adv;
        if ($lastRewardAt <= 0) {
            $lastRewardAt = max(0, $this->now() - self::SECONDS_PER_DAY);
        }

        return [
            'principal_usdt' => (string) $part->principal_usdt,
            'staked_race' => '0',
            'lock_seconds' => (int) ($part->lock_seconds ?? 0),
            'started_at' => 0,
            'unlock_at' => 0,
            'last_reward_at' => $lastRewardAt,
            'daily_rate_bps' => (int) $part->daily_rate_bps,
            'withdrawn' => false,
            'source_type' => 'participation',
            'from_indexed_db' => true,
            'stake_row_id' => 0,
            'participation_id' => (int) $part->id,
            'principal_source' => 'blockchain_participations',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $stake
     * @return array<string, mixed>|null
     */
    protected function applyVirtualCompoundOverlay(User $user, int $stakeIndex, ?array $stake): ?array
    {
        if ($stake === null) {
            return null;
        }
        $extra = app(VirtualIncomeStakeCompoundService::class)->extraPrincipalUsd($user, $stakeIndex);
        if (bccomp($extra, '0', 8) > 0) {
            $stake['principal_usdt'] = bcadd((string) ($stake['principal_usdt'] ?? '0'), $extra, 18);
        }

        return $stake;
    }

    protected function readNextAllowedClaimAt(string $wallet): ?int
    {
        return $this->reader()?->readNextAllowedClaimAt($wallet);
    }

    protected function now(): int
    {
        return now()->getTimestamp();
    }

    // ── Pure calculations ───────────────────────────────────────────────────

    /**
     * Whole days the Engine still owes for this stake (before subtracting mint advances).
     *
     * @param  array<string, mixed>  $stake
     */
    public function engineOwedDays(array $stake, int $now): int
    {
        if (! empty($stake['withdrawn'])) {
            return 0;
        }
        if ((int) ($stake['daily_rate_bps'] ?? 0) <= 0) {
            return 0; // matured (rate zeroed) or no reward rate
        }
        if (bccomp((string) ($stake['principal_usdt'] ?? '0'), '0', 18) <= 0) {
            return 0;
        }

        $lastRewardAt = (int) ($stake['last_reward_at'] ?? 0);
        $lockSeconds = (int) ($stake['lock_seconds'] ?? 0);
        $unlockAt = (int) ($stake['unlock_at'] ?? 0);
        // Unix-0 unlock (bad indexer) must not cap the window to 1970.
        $end = ($lockSeconds === 0 || $unlockAt <= 0) ? $now : min($now, $unlockAt);
        if ($lastRewardAt <= 0 || $end <= $lastRewardAt) {
            return 0;
        }

        return intdiv($end - $lastRewardAt, self::SECONDS_PER_DAY);
    }

    protected function cronIncomeDate(): string
    {
        return now((string) config('income.claim.timezone', 'Asia/Kolkata'))->toDateString();
    }

    /**
     * @param  array<string, mixed>  $stake
     */
    protected function cronStakePayable(array $stake, int $now): bool
    {
        if (! empty($stake['withdrawn'])) {
            return false;
        }
        if ((int) ($stake['daily_rate_bps'] ?? 0) <= 0) {
            return false;
        }
        if (bccomp((string) ($stake['principal_usdt'] ?? '0'), '0', 18) <= 0) {
            return false;
        }
        $lockSeconds = (int) ($stake['lock_seconds'] ?? 0);
        $unlockAt = (int) ($stake['unlock_at'] ?? 0);
        if ($lockSeconds > 0 && $unlockAt > 0 && $now >= $unlockAt) {
            return false;
        }

        return true;
    }

    protected function alreadyCronPaidToday(int $userId, int $stakeIndex, int $rowId = 0): bool
    {
        $today = $this->cronIncomeDate();

        $base = StakeMintClaim::query()
            ->where('user_id', $userId)
            ->where('status', StakeMintClaim::STATUS_COMPLETED)
            ->where(function ($q) use ($today) {
                $q->where('meta->period', $today)
                    ->orWhereDate('created_at', $today);
            })
            ->where(function ($q) {
                $q->whereNull('meta->overlay_compound_daily')
                    ->orWhere('meta->overlay_compound_daily', false)
                    ->orWhere('meta->overlay_compound_daily', 0);
            });

        if ($rowId <= 0) {
            return (clone $base)->where('stake_index', $stakeIndex)->exists();
        }

        if ((clone $base)->where('meta->stake_row_id', $rowId)->exists()) {
            return true;
        }

        $legacyCoversIndex = (clone $base)
            ->where('stake_index', $stakeIndex)
            ->where(function ($q) {
                $q->whereNull('meta->stake_row_id')
                    ->orWhere('meta->stake_row_id', 0)
                    ->orWhere('meta->stake_row_id', '');
            })
            ->exists();
        if (! $legacyCoversIndex) {
            return false;
        }

        $oldestId = (int) BlockchainEngineStake::query()
            ->where('user_id', $userId)
            ->where('stake_index', $stakeIndex)
            ->where('withdrawn', false)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->where('principal_usdt', '>', 0)
            ->where('daily_rate_bps', '>', 0)
            ->orderBy('id')
            ->value('id');

        return $oldestId === $rowId;
    }

    /**
     * Advance days still outstanding after the Engine settled days since our last snapshot (pure).
     *
     * @param  array<string, mixed>  $stake
     * @return array{days: int, absorbed: int}
     */
    public function projectAdvance(?StakeMintAdvance $adv, array $stake): array
    {
        $outstanding = (int) ($adv?->days_outstanding ?? 0);
        if ($adv === null || $outstanding <= 0) {
            return ['days' => 0, 'absorbed' => 0];
        }

        $snapshot = (int) ($adv->last_onchain_reward_at ?? 0);
        $current = (int) ($stake['last_reward_at'] ?? 0);
        $settled = $snapshot > 0 && $current > $snapshot
            ? intdiv($current - $snapshot, self::SECONDS_PER_DAY)
            : 0;
        $absorbed = min($outstanding, $settled);

        return ['days' => $outstanding - $absorbed, 'absorbed' => $absorbed];
    }

    /**
     * Days claimable by mint = Engine owed days − advance days not yet absorbed (capped per claim).
     *
     * @param  array<string, mixed>  $stake
     */
    public function eligibleDays(array $stake, ?StakeMintAdvance $adv, int $now): int
    {
        $owed = $this->engineOwedDays($stake, $now);
        $advance = $this->projectAdvance($adv, $stake)['days'];
        $max = max(1, (int) config('race_income_mint.stake_claim_max_days', 30));

        return max(0, min($owed - $advance, $max));
    }

    /**
     * Engine USDT formula (principal × daily bps × days). RACE uses today's InternalSwap
     * price — never stake-time reward_price_usdt (that was only for stake create).
     *
     * @param  array<string, mixed>  $stake
     * @return array{usdt: string, race: string, price: string}
     */
    public function rewardFor(array $stake, int $days): array
    {
        $empty = ['usdt' => '0.00000000', 'race' => '0.00000000', 'price' => '0'];
        if ($days <= 0) {
            return $empty;
        }

        $usdt = bcdiv(
            bcmul(bcmul((string) $stake['principal_usdt'], (string) ((int) $stake['daily_rate_bps']), 18), (string) $days, 18),
            '10000',
            8,
        );

        try {
            $price = $this->resolveLiveRewardPriceUsdt();
        } catch (\Throwable $e) {
            Log::warning('stake mint: live swap price unavailable', ['error' => $e->getMessage()]);

            return ['usdt' => $usdt, 'race' => '0.00000000', 'price' => '0'];
        }

        if (bccomp($price, '0', 18) <= 0) {
            return ['usdt' => $usdt, 'race' => '0.00000000', 'price' => '0'];
        }

        $race = bcdiv($usdt, $price, 8);

        return ['usdt' => $usdt, 'race' => $race, 'price' => $price];
    }

    /**
     * Today's InternalSwap USDT-per-RACE. Overridable in fakes/tests.
     */
    protected function resolveLiveRewardPriceUsdt(): string
    {
        return app(RaceCoinService::class)->liveSwapPriceUsdtString(18);
    }

    // ── Read model for the dashboard ────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public function status(User $user): array
    {
        $base = [
            'enabled' => $this->enabled(),
            'window_open' => $this->window->isWindowOpen(),
            'window_label' => $this->window->windowLabel(),
            'cooldown_active' => false,
            'next_allowed_at' => 0,
            'can_claim' => false,
            'debt_usdt' => '0.00000000',
            'stakes' => [],
            'recent' => [],
        ];
        if (! $base['enabled']) {
            return $base;
        }

        $wallet = $this->walletOf($user);
        if ($wallet === null) {
            return $base;
        }

        $now = $this->now();
        $next = $this->readNextAllowedClaimAt($wallet);
        $count = $this->readStakeCount($wallet);
        if ($next === null || $count === null) {
            $base['error'] = __('Could not read the Engine right now. Try again shortly.');

            return $base;
        }

        $base['next_allowed_at'] = $next;
        $base['cooldown_active'] = $next > $now;

        $advances = StakeMintAdvance::query()->where('user_id', $user->id)->get()->keyBy('stake_index');
        for ($i = 0; $i < $count; $i++) {
            $stake = $this->applyVirtualCompoundOverlay($user, $i, $this->readStake($wallet, $i));
            if ($stake === null) {
                continue;
            }
            $adv = $advances->get($i);
            $days = $this->eligibleDays($stake, $adv, $now);
            $reward = $this->rewardFor($stake, $days);
            if ($days <= 0 && (int) ($adv?->days_outstanding ?? 0) <= 0) {
                continue;
            }
            $base['stakes'][] = [
                'index' => $i,
                'principal_usdt' => $stake['principal_usdt'],
                'daily_rate_bps' => (int) $stake['daily_rate_bps'],
                'eligible_days' => $days,
                'reward_usdt' => $reward['usdt'],
                'reward_race' => $reward['race'],
                'advance_days' => $this->projectAdvance($adv, $stake)['days'],
            ];
        }

        $base['debt_usdt'] = (string) ($advances->sum('recoup_pending_usdt') ?? '0');
        $base['can_claim'] = $base['window_open'] && $base['cooldown_active'];
        $base['recent'] = StakeMintClaim::query()
            ->where('user_id', $user->id)
            ->where('status', StakeMintClaim::STATUS_COMPLETED)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'stake_index', 'days', 'race_amount', 'usdt_amount', 'tx_hash', 'created_at'])
            ->toArray();

        return $base;
    }

    // ── Claim ───────────────────────────────────────────────────────────────

    /**
     * @param  array{from_cron?: bool, skip_onchain_gate?: bool, force?: bool}  $options
     */
    public function claim(User $user, int $stakeIndex, array $options = []): StakeMintClaim
    {
        $force = (bool) ($options['force'] ?? false);
        if ((bool) $user->withdrawals_disabled) {
            throw ValidationException::withMessages([
                'claim' => __('Withdrawals are temporarily disabled for your account. Please contact support / admin will check.'),
            ]);
        }
        if (! $this->enabled() && ! $force) {
            throw ValidationException::withMessages(['claim' => __('Claim for remaining stakes is not enabled yet.')]);
        }

        $fromCron = (bool) ($options['from_cron'] ?? false);
        $skipOnchainGate = (bool) ($options['skip_onchain_gate'] ?? false) || $fromCron;

        $wallet = $this->walletOf($user);
        if ($wallet === null) {
            throw ValidationException::withMessages(['claim' => __('Bind a valid BEP20 wallet first.')]);
        }

        if (! $fromCron && ! $this->window->isWindowOpen()) {
            throw ValidationException::withMessages([
                'claim' => __('Claim is open only :window.', ['window' => $this->window->windowLabel()]),
            ]);
        }

        $lock = Cache::lock('stake-mint-claim:'.$user->id, 180);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['claim' => __('A claim is already in progress. Please wait.')]);
        }

        try {
            if ($fromCron) {
                // Cron must not die on RPC/contract reads — pay from indexed DB stakes.
                try {
                    $this->reconcileUser($user);
                } catch (\Throwable $e) {
                    Log::warning('stake-mint cron reconcile soft-fail', [
                        'user_id' => $user->id,
                        'message' => $e->getMessage(),
                    ]);
                }
            } else {
                $this->reconcileUser($user);
            }

            $now = $this->now();
            if (! $fromCron) {
                $next = $this->readNextAllowedClaimAt($wallet);
                if ($next === null) {
                    throw ValidationException::withMessages(['claim' => __('Could not read the Engine right now. Try again shortly.')]);
                }
                // Manual UI: only after the one on-chain claim (wallet cooldown).
                if (! $skipOnchainGate && $next <= $now) {
                    throw ValidationException::withMessages([
                        'claim' => __('Claim one stake on-chain first. This option is only for your other stakes after that claim.'),
                    ]);
                }
            }

            $rowId = (int) ($options['stake_row_id'] ?? 0);
            $participationId = (int) ($options['participation_id'] ?? 0);
            // Daily cron: prefer blockchain_engine_stakes (already invested). Chain is fallback only.
            $stake = null;
            if ($fromCron && $participationId > 0) {
                $stake = $this->readParticipationStake($user, $participationId);
            } elseif ($fromCron) {
                $stake = $this->readIndexedStake($user, $stakeIndex, $rowId);
            }
            if ($stake === null) {
                $stake = $this->readStake($wallet, $stakeIndex);
            }
            if ($stake === null) {
                throw ValidationException::withMessages([
                    'claim' => $fromCron
                        ? __('Stake not found in database for this member.')
                        : __('Stake not found on-chain.'),
                ]);
            }

            $adv = StakeMintAdvance::query()
                ->where('user_id', $user->id)
                ->where('stake_index', $stakeIndex)
                ->first();
            $days = $this->eligibleDays($stake, $adv, $now);
            if ($fromCron) {
                // Daily job: at most 1 day per stake per run (missed days catch up on later mornings).
                $days = min($days, max(1, (int) config('race_income_mint.stake_claim_auto_max_days', 1)));
                // 04:00 IST calendar: unix-0 lastRewardAt / evening Engine clock / already-advanced
                // days must not skip an active stake that has no claim today.
                if ($days <= 0
                    && $this->cronStakePayable($stake, $now)
                    && ! $this->alreadyCronPaidToday((int) $user->id, $stakeIndex, (int) ($stake['stake_row_id'] ?? $rowId))
                ) {
                    $days = 1;
                }
            }

            $baseClaim = null;
            if ($days > 0) {
                $reward = $this->rewardFor($stake, $days);
                $usdt4 = number_format((float) $reward['usdt'], 4, '.', '');
                if (bccomp($reward['race'], '0', 8) > 0 && bccomp($usdt4, '0.0001', 4) >= 0) {
                    $baseClaim = $this->recordEngineVirtualClaim(
                        $user,
                        $wallet,
                        $stakeIndex,
                        $stake,
                        $days,
                        $reward,
                        $usdt4,
                        $fromCron,
                    );
                }
            }

            // Overlay compound has no own lastRewardAt / lock clock. 04:00 pays it on the parent stake.
            $overlayClaim = $fromCron
                ? $this->creditOverlayCompoundDaily($user, $wallet, $stakeIndex, $stake)
                : null;

            if ($baseClaim !== null) {
                return $baseClaim;
            }
            if ($overlayClaim !== null) {
                return $overlayClaim;
            }

            throw ValidationException::withMessages(['claim' => __('Nothing to claim for this stake yet.')]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('stake virtual claim failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages([
                'claim' => __('Could not credit Virtual Income: :msg', [
                    'msg' => Str::limit($e->getMessage(), 160),
                ]),
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $stake
     * @param  array{usdt: string, race: string}  $reward
     */
    protected function recordEngineVirtualClaim(
        User $user,
        string $wallet,
        int $stakeIndex,
        array $stake,
        int $days,
        array $reward,
        string $usdt4,
        bool $fromCron,
    ): StakeMintClaim {
        return DB::transaction(function () use ($user, $wallet, $stakeIndex, $days, $reward, $usdt4, $stake, $fromCron) {
                $claim = StakeMintClaim::query()->create([
                    'user_id' => $user->id,
                    'stake_index' => $stakeIndex,
                    'wallet_address' => $wallet,
                    'days' => $days,
                    'usdt_amount' => $reward['usdt'],
                    'race_amount' => $reward['race'],
                    'race_price_usdt' => bcadd((string) ($reward['price'] ?? '0'), '0', 8),
                    'status' => StakeMintClaim::STATUS_PENDING,
                    'meta' => [
                        'engine_last_reward_at' => (int) $stake['last_reward_at'],
                        'settlement' => 'virtual_income',
                        'from_cron' => $fromCron,
                        'from_indexed_db' => ! empty($stake['from_indexed_db']),
                        'source_type' => (string) ($stake['source_type'] ?? ''),
                        'stake_row_id' => (int) ($stake['stake_row_id'] ?? 0),
                        'period' => $fromCron ? $this->cronIncomeDate() : null,
                        'schedule_anchor' => $fromCron ? '03:58' : null,
                        'price_source' => 'internal_swap_live',
                        'note' => $fromCron
                            ? 'Daily auto-claim → Virtual Income (04:00 IST)'
                            : 'Credited to Virtual Income; RACE mint + fees on withdraw',
                    ],
                ]);

                // Virtual USDT only — no RaceCoin.mint here. Withdraw path takes fees then mints.
                $this->virtualWallet->credit(
                    $user,
                    IncomeWalletTransaction::TYPE_INCOME_CLAIM,
                    $usdt4,
                    "stake_mint_claim:{$claim->id}",
                    "stake_mint_claim:{$claim->id}",
                    [
                        'stake_index' => $stakeIndex,
                        'stake_row_id' => (int) ($stake['stake_row_id'] ?? 0),
                        'source_type' => (string) ($stake['source_type'] ?? ''),
                        'days' => $days,
                        'race_amount' => $reward['race'],
                        'race_price_usdt' => $reward['price'] ?? '0',
                        'price_source' => 'internal_swap_live',
                        'usdt_amount' => $reward['usdt'],
                        'claim_id' => $claim->id,
                        'from_cron' => $fromCron,
                        'note' => $fromCron
                            ? 'Daily auto staking ROI → Virtual Income'
                            : 'Remaining-stake ROI credited to Virtual Income (fees + RACE mint on withdraw)',
                    ],
                );

                $row = StakeMintAdvance::query()
                    ->where('user_id', $user->id)
                    ->where('stake_index', $stakeIndex)
                    ->lockForUpdate()
                    ->first()
                    ?? new StakeMintAdvance(['user_id' => $user->id, 'stake_index' => $stakeIndex]);

                $row->days_outstanding = (int) $row->days_outstanding + $days;
                $row->usdt_outstanding = bcadd((string) ($row->usdt_outstanding ?? '0'), $reward['usdt'], 8);
                $row->race_minted_total = bcadd((string) ($row->race_minted_total ?? '0'), $reward['race'], 8);
                $row->last_onchain_reward_at = (int) $stake['last_reward_at'];
                $row->save();

                $claim->forceFill([
                    'status' => StakeMintClaim::STATUS_COMPLETED,
                    'tx_hash' => null,
                ])->save();

                $claim = $claim->refresh();

                // L1 ROI sharing for this claim only (idempotent on claim id). Never runs global share sweep.
                if ($fromCron) {
                    try {
                        app(AffiliateNetworkRoiService::class)->onStakeMintClaimed(
                            $user,
                            $usdt4,
                            (int) $claim->id,
                            $stakeIndex,
                            is_array($claim->meta) ? ($claim->meta['period'] ?? null) : null,
                        );
                    } catch (\Throwable $e) {
                        Log::warning('stake-mint roi-sharing soft-fail', [
                            'user_id' => $user->id,
                            'claim_id' => $claim->id,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }

                return $claim;
        });
    }

    /**
     * Overlay compound ROI at 04:00 on the parent stake's rate/lock.
     * No compound lastRewardAt, no 24h wait from the click, no Engine advance (not on-chain).
     *
     * @param  array<string, mixed>  $stake
     */
    protected function creditOverlayCompoundDaily(
        User $user,
        string $wallet,
        int $stakeIndex,
        array $stake,
    ): ?StakeMintClaim {
        if (! empty($stake['withdrawn'])) {
            return null;
        }
        if ((int) ($stake['daily_rate_bps'] ?? 0) <= 0) {
            return null;
        }
        if ((int) ($stake['lock_seconds'] ?? 0) <= 0) {
            return null;
        }
        $unlockAt = (int) ($stake['unlock_at'] ?? 0);
        if ($unlockAt > 0 && $this->now() >= $unlockAt) {
            return null;
        }

        $extra = app(VirtualIncomeStakeCompoundService::class)->extraPrincipalUsd($user, $stakeIndex);
        if (bccomp($extra, '0', 8) <= 0) {
            return null;
        }

        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $period = now($tz)->toDateString();
        $idem = 'overlay_compound_daily:'.$user->id.':'.$stakeIndex.':'.$period;
        $already = IncomeWalletTransaction::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $idem)
            ->exists();
        if ($already) {
            return null;
        }

        $overlay = $stake;
        $overlay['principal_usdt'] = $extra;
        $reward = $this->rewardFor($overlay, 1);
        $usdt4 = number_format((float) $reward['usdt'], 4, '.', '');
        if (bccomp($reward['race'], '0', 8) <= 0 || bccomp($usdt4, '0.0001', 4) < 0) {
            return null;
        }

        return DB::transaction(function () use ($user, $wallet, $stakeIndex, $stake, $extra, $reward, $usdt4, $period, $idem) {
            $claim = StakeMintClaim::query()->create([
                'user_id' => $user->id,
                'stake_index' => $stakeIndex,
                'wallet_address' => $wallet,
                'days' => 1,
                'usdt_amount' => $reward['usdt'],
                'race_amount' => $reward['race'],
                'race_price_usdt' => bcadd((string) ($reward['price'] ?? '0'), '0', 8),
                'status' => StakeMintClaim::STATUS_PENDING,
                'meta' => [
                    'overlay_compound_daily' => true,
                    'period' => $period,
                    'parent_last_reward_at' => (int) ($stake['last_reward_at'] ?? 0),
                    'extra_principal_usdt' => $extra,
                    'settlement' => 'virtual_income',
                    'from_cron' => true,
                    'price_source' => 'internal_swap_live',
                    'note' => 'Compound overlay daily ROI → Virtual Income (04:00 IST; parent stake lock, no compound timer)',
                ],
            ]);

            $this->virtualWallet->credit(
                $user,
                IncomeWalletTransaction::TYPE_INCOME_CLAIM,
                $usdt4,
                "overlay_compound_daily:{$claim->id}",
                $idem,
                [
                    'overlay_compound_daily' => true,
                    'period' => $period,
                    'stake_index' => $stakeIndex,
                    'days' => 1,
                    'extra_principal_usdt' => $extra,
                    'race_amount' => $reward['race'],
                    'race_price_usdt' => $reward['price'] ?? '0',
                    'price_source' => 'internal_swap_live',
                    'usdt_amount' => $reward['usdt'],
                    'claim_id' => $claim->id,
                    'from_cron' => true,
                    'note' => 'Compound amount uses parent stake lock; daily ROI at 04:00 IST',
                ],
            );

            $claim->forceFill([
                'status' => StakeMintClaim::STATUS_COMPLETED,
                'tx_hash' => null,
            ])->save();

            return $claim->refresh();
        });
    }

    /**
     * Credit every open stake into Virtual Income from indexed DB rows first.
     * Contract / token RPC is not required for the daily cron path.
     *
     * @param  array{force?: bool}  $options
     * @return array{claims: int, usdt: string, skipped: int, errors: list<string>}
     */
    public function autoClaimUser(User $user, array $options = []): array
    {
        $out = ['claims' => 0, 'usdt' => '0.0000', 'skipped' => 0, 'errors' => []];
        if ((bool) $user->withdrawals_disabled) {
            $out['skipped']++;

            return $out;
        }
        if (! $this->enabled() && ! (bool) ($options['force'] ?? false)) {
            $out['errors'][] = 'disabled';

            return $out;
        }

        $wallet = $this->walletOf($user);
        if ($wallet === null) {
            $out['skipped']++;

            return $out;
        }

        // Prefer each DB stake row (duplicate stake_index still pays). Chain only if none indexed.
        $targets = $this->cronStakeTargetsFromDb($user);
        if ($targets === []) {
            $count = $this->readStakeCount($wallet);
            if ($count === null || $count <= 0) {
                $out['skipped']++;

                return $out;
            }
            $targets = array_map(
                fn (int $i) => ['stake_index' => $i, 'row_id' => 0],
                range(0, $count - 1),
            );
        }

        foreach ($targets as $target) {
            $i = (int) $target['stake_index'];
            try {
                $claim = $this->claim($user, $i, [
                    'from_cron' => true,
                    'skip_onchain_gate' => true,
                    'force' => (bool) ($options['force'] ?? false),
                    'stake_row_id' => (int) $target['row_id'],
                    'participation_id' => (int) ($target['participation_id'] ?? 0),
                ]);
                $out['claims']++;
                $out['usdt'] = bcadd($out['usdt'], number_format((float) $claim->usdt_amount, 4, '.', ''), 4);
                $meta = is_array($claim->meta) ? $claim->meta : [];
                if (empty($meta['overlay_compound_daily'])) {
                    $period = now((string) config('income.claim.timezone', 'Asia/Kolkata'))->toDateString();
                    $overlayAmt = (string) (IncomeWalletTransaction::query()
                        ->where('user_id', $user->id)
                        ->where('idempotency_key', 'overlay_compound_daily:'.$user->id.':'.$i.':'.$period)
                        ->value('amount') ?? '0');
                    if (bccomp($overlayAmt, '0', 4) > 0) {
                        $out['usdt'] = bcadd($out['usdt'], number_format((float) $overlayAmt, 4, '.', ''), 4);
                    }
                }
            } catch (ValidationException $e) {
                $msg = (string) collect($e->errors())->flatten()->first();
                if (str_contains(strtolower($msg), 'nothing to claim')) {
                    $out['skipped']++;
                } else {
                    $out['errors'][] = "stake {$i}: {$msg}";
                }
            } catch (\Throwable $e) {
                $out['errors'][] = "stake {$i}: ".$e->getMessage();
            }
        }

        return $out;
    }

    // ── Recoup (advance absorbed by Engine payments) ────────────────────────

    /** Cheap DB check — true when the member has any advance still to reconcile. */
    public function hasOpenAdvance(User $user): bool
    {
        return StakeMintAdvance::query()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('days_outstanding', '>', 0)->orWhere('recoup_pending_usdt', '>', 0))
            ->exists();
    }

    /**
     * Compare each advance with the Engine's current lastRewardAt; days the Engine paid again are recouped
     * from virtual income (any shortfall stays pending and is taken from the next available balance).
     *
     * @throws \RuntimeException when the chain cannot be read (fail closed)
     */
    public function reconcileUser(User $user): void
    {
        if (! $this->hasOpenAdvance($user)) {
            return;
        }

        $wallet = $this->walletOf($user);
        if ($wallet === null) {
            return;
        }

        $rows = StakeMintAdvance::query()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('days_outstanding', '>', 0)->orWhere('recoup_pending_usdt', '>', 0))
            ->get();

        foreach ($rows as $row) {
            if ((int) $row->days_outstanding > 0) {
                $stake = $this->readStake($wallet, (int) $row->stake_index);
                if ($stake === null) {
                    // WalletRace-only (e.g. #1179): no Engine stake exists. Do not block withdraw.
                    if ($this->advanceIsWalletRaceOnly($user, (int) $row->stake_index)) {
                        continue;
                    }
                    throw new \RuntimeException('Could not read stake '.$row->stake_index.' from the Engine.');
                }
                $this->applyAbsorption($row, $stake);
            }
            $this->settlePending($user, $row);
        }
    }

    /**
     * Indexed Wallet RACE stake and no Engine/ICO stake at the same index.
     */
    protected function advanceIsWalletRaceOnly(User $user, int $stakeIndex): bool
    {
        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return false;
        }

        $hasWalletRace = BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where('stake_index', $stakeIndex)
            ->where('source_type', BlockchainEngineStake::SOURCE_WALLET_RACE)
            ->where('withdrawn', false)
            ->exists();
        if (! $hasWalletRace) {
            return false;
        }

        return ! BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where('stake_index', $stakeIndex)
            ->where('source_type', '!=', BlockchainEngineStake::SOURCE_WALLET_RACE)
            ->where('withdrawn', false)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $stake
     */
    protected function applyAbsorption(StakeMintAdvance $row, array $stake): void
    {
        DB::transaction(function () use ($row, $stake) {
            /** @var StakeMintAdvance $locked */
            $locked = StakeMintAdvance::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            $projection = $this->projectAdvance($locked, $stake);
            $absorbed = $projection['absorbed'];

            if ($absorbed > 0) {
                $outstandingDays = (int) $locked->days_outstanding;
                $recoup = $absorbed >= $outstandingDays
                    ? (string) $locked->usdt_outstanding
                    : bcdiv(bcmul((string) $locked->usdt_outstanding, (string) $absorbed, 8), (string) $outstandingDays, 8);

                $locked->days_outstanding = $outstandingDays - $absorbed;
                $locked->usdt_outstanding = bcsub((string) $locked->usdt_outstanding, $recoup, 8);
                $locked->recoup_pending_usdt = bcadd((string) $locked->recoup_pending_usdt, $recoup, 8);
            }

            $current = (int) ($stake['last_reward_at'] ?? 0);
            if ($current > (int) $locked->last_onchain_reward_at) {
                $locked->last_onchain_reward_at = $current;
            }
            $locked->save();
            $row->setRawAttributes($locked->getAttributes(), true);
        });
    }

    protected function settlePending(User $user, StakeMintAdvance $row): void
    {
        $pending = (string) $row->recoup_pending_usdt;
        if (bccomp($pending, '0', 8) <= 0) {
            return;
        }

        $pendingFloor = bcdiv($pending, '1', 4);
        if (bccomp($pendingFloor, '0.0001', 4) < 0) {
            // Sub-cent dust (below ledger precision) — clear it.
            $row->forceFill(['recoup_pending_usdt' => '0'])->save();

            return;
        }

        $balanceFloor = bcdiv($this->wallets->virtualIncomeBalance($user), '1', 4);
        $pay = bccomp($balanceFloor, $pendingFloor, 4) >= 0 ? $pendingFloor : $balanceFloor;
        if (bccomp($pay, '0.0001', 4) < 0) {
            return;
        }

        try {
            $this->virtualWallet->debit(
                $user,
                IncomeWalletTransaction::TYPE_ADJUSTMENT,
                $pay,
                "stake_mint_recoup:{$row->id}",
                "stake_mint_recoup:{$row->id}:".(string) Str::uuid(),
                [
                    'stake_index' => $row->stake_index,
                    'note' => 'Recoup: stake ROI already paid by RACE mint was settled again by the Engine',
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('stake mint recoup debit failed', ['advance_id' => $row->id, 'error' => $e->getMessage()]);

            return;
        }

        DB::transaction(function () use ($row, $pay) {
            $locked = StakeMintAdvance::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            $left = bcsub((string) $locked->recoup_pending_usdt, $pay, 8);
            $locked->recoup_pending_usdt = bccomp($left, '0.0001', 8) >= 0 ? $left : '0';
            $locked->save();
            $row->setRawAttributes($locked->getAttributes(), true);
        });
    }

    protected function walletOf(User $user): ?string
    {
        $wallet = strtolower(trim((string) ($user->wallet_address ?? '')));

        return preg_match('/^0x[a-f0-9]{40}$/', $wallet) ? $wallet : null;
    }
}

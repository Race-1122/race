<?php

namespace App\Services\Member;

use App\Models\BlockchainEngineStake;
use App\Models\Investment;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * RACE Community Rewards — activation ladder:
 * 1) Register → can access dashboard and participate
 * 2) $1+ Participation → personal ROI + leadership volume
 * 3) $50+ Participation → full program and referral incomes
 */
class MemberActivationService
{
    public function hasParticipation(User $user): bool
    {
        return $user->participation_activated_at !== null;
    }

    /**
     * Open Laravel investment or indexed engine/wallet-race stake (UI + blockchain_only fallback).
     * Does not prove on-chain liveness by itself — phantom SQL rows can still look "open".
     */
    public function hasOpenStakeRecord(User $user): bool
    {
        if (Investment::query()
            ->where('user_id', $user->id)
            ->where('status', Investment::STATUS_ACTIVE)
            ->where('amount_usd', '>=', 1)
            ->exists()) {
            return true;
        }

        if (! Schema::hasTable('blockchain_engine_stakes')) {
            return false;
        }

        return BlockchainEngineStake::query()
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->where('withdrawn', false)->orWhereNull('withdrawn');
            })
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhere('status', '!=', BlockchainEngineStake::STATUS_WITHDRAWN);
            })
            ->exists();
    }

    public function isMemberActive(User $user): bool
    {
        return ! $user->is_blocked;
    }

    public function canEarnParticipationIncome(User $user): bool
    {
        return $this->hasParticipation($user) && ! $user->is_blocked;
    }

    public function assertCanPurchaseParticipation(User $user): void
    {
        if ($user->is_blocked) {
            throw ValidationException::withMessages([
                'participation' => __('Your account is blocked and cannot participate.'),
            ]);
        }
    }

    /**
     * Display-only dashboard state. Does not change payout gates.
     *
     * Member ID and Member Status follow the same program activation as staking
     * ($50+ participation, or an explicit id_activated_at). A registered but
     * non-blocked account is NOT shown as Active / Full program.
     *
     * Wallet-RACE stakes never set Engine.participationActive — trust Laravel flags
     * and open stake records so blockchain_only UI does not force Pending.
     *
     * @return array<string, mixed>
     */
    public function statusFor(User $user): array
    {
        $blocked = (bool) $user->is_blocked;
        $participating = $this->hasParticipation($user);
        $hasOpenStake = $this->hasOpenStakeRecord($user);
        $idRecorded = $user->id_activated_at !== null;
        // Display: stake record or activation timestamps count as Active (Wallet RACE path).
        $stakingActive = $participating || $hasOpenStake;
        $idActive = ! $blocked && ($idRecorded || $stakingActive);
        $memberActive = $idActive;

        return [
            'member_status' => $memberActive ? 'active' : 'inactive',
            'member_status_label' => $memberActive ? __('Active') : __('Inactive'),
            'id_status' => $idActive ? 'active' : 'pending',
            'id_status_label' => $idActive ? __('Activated') : __('Pending'),
            'id_activated_at' => $user->id_activated_at?->toIso8601String(),
            'participation_status' => $stakingActive ? 'active' : 'inactive',
            'participation_status_label' => $stakingActive ? __('Active') : __('Inactive'),
            'participation_activated_at' => $user->participation_activated_at?->toIso8601String(),
            'has_open_stake' => $hasOpenStake,
            'income_eligibility' => $blocked
                ? 'disabled'
                : ($stakingActive ? 'full' : 'participation_pending'),
            'income_eligibility_label' => match (true) {
                $blocked => __('Disabled — account blocked'),
                ! $stakingActive => __('Add $50+ staking for full program incomes'),
                default => __('Full program enabled'),
            },
            'can_purchase_participation' => ! $blocked && ! $stakingActive,
            'next_step' => match (true) {
                $blocked => 'none',
                ! $stakingActive => 'participation',
                default => 'none',
            },
        ];
    }
}

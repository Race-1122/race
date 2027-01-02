<?php

namespace App\Models;

use App\Models\Concerns\HasPlatformPermissions;
use App\Support\MemberCode;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements FilamentUser
{
    use HasPlatformPermissions;
    use Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasAccess('platform.index')
            || $this->hasAccess('platform.data')
            || $this->hasAccess('platform.watch');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(PlatformRole::class, 'role_users', 'user_id', 'role_id');
    }

    /**
     * @param  list<int>|list<PlatformRole>  $roles
     */
    public function replaceRoles(array $roles): void
    {
        $ids = array_map(static function ($role): int {
            return $role instanceof PlatformRole ? (int) $role->id : (int) $role;
        }, $roles);
        $this->roles()->sync($ids);
    }
    public const LENDING_STATUS_ACTIVE = 'ACTIVE';

    public const LENDING_STATUS_BLOCKED = 'BLOCKED';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'permissions',
        'wallet_address',
        'balance_usd',
        'level',
        'referral_code',
        'joined_with_code',
        'referred_by',
        'is_blocked',
        'withdrawals_disabled',
        'withdrawals_locked_until',
        'lending_user_status',
        'lending_blocked_at',
        'lending_blocked_by',
        'lending_block_reason',
        'id_activated_at',
        'bonza_rank_at',
        'bonza_direct_bonus_at',
        'placement_l1_done_at',
        'placement_l2_done_at',
        'participation_activated_at',
        'compound_rewards_enabled',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'permissions',
    ];

    /**
     * @var array<string, string>
     */
    protected $appends = [
        'member_code',
    ];

    protected $casts = [
        'permissions' => 'array',
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_blocked' => 'boolean',
        'withdrawals_disabled' => 'boolean',
        'withdrawals_locked_until' => 'datetime',
        'id_activated_at' => 'datetime',
        'bonza_rank_at' => 'datetime',
        'bonza_direct_bonus_at' => 'datetime',
        'placement_l1_done_at' => 'datetime',
        'placement_l2_done_at' => 'datetime',
        'participation_activated_at' => 'datetime',
        'last_income_claim_at' => 'datetime',
        'compound_rewards_enabled' => 'boolean',
        'lending_blocked_at' => 'datetime',
        'level' => 'integer',
        'balance_usd' => 'decimal:2',
        'member_number' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (blank($user->referral_code)) {
                $user->referral_code = static::generateUniqueReferralCode();
            }
            if ($user->member_number === null) {
                $user->member_number = static::allocateMemberNumber();
            }
            $user->level = (int) ($user->level ?? 1);
            $user->is_blocked = (bool) ($user->is_blocked ?? false);
            $user->lending_user_status = $user->lending_user_status ?? self::LENDING_STATUS_ACTIVE;
        });

        static::created(function (User $user) {
            UserWallet::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['balance_usd' => $user->balance_usd ?? 0],
            );
        });
    }

    public function getMemberCodeAttribute(): string
    {
        return MemberCode::format($this->member_number);
    }

    public static function allocateMemberNumber(): int
    {
        $next = (int) static::query()->max('member_number') + 1;
        if ($next < 1000) {
            $next = 1000;
        }
        if ($next <= 9999 && ! static::query()->where('member_number', $next)->exists()) {
            return $next;
        }

        for ($i = 0; $i < 40; $i++) {
            $n = random_int(1000, 9999);
            if (! static::query()->where('member_number', $n)->exists()) {
                return $n;
            }
        }

        throw new \RuntimeException('Could not assign a unique 4-digit member number.');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by');
    }

    public function investments(): HasMany
    {
        return $this->hasMany(Investment::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function userWallet(): HasOne
    {
        return $this->hasOne(UserWallet::class);
    }

    public static function generateUniqueReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (static::query()->where('referral_code', $code)->exists());

        return $code;
    }

    public static function idByWallet(?string $wallet): ?int
    {
        $wallet = strtolower(trim((string) $wallet));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $wallet)) {
            return null;
        }

        return static::query()->where('wallet_address', $wallet)->value('id');
    }

    public function canRequestWithdrawal(): bool
    {
        if (SiteSetting::withdrawalsGloballyBlocked()) {
            return false;
        }

        if ((bool) $this->withdrawals_disabled) {
            return false;
        }

        if (! app(\App\Services\Member\MemberActivationService::class)->isIdActive($this)) {
            return false;
        }

        // Testing override: ignore 24h stake lock only — admin temporary OFF always blocks.
        if ((bool) config('income.withdrawal_ignore_personal_locks', false)) {
            return true;
        }

        if ($this->withdrawals_locked_until !== null && $this->withdrawals_locked_until->isFuture()) {
            return false;
        }

        return true;
    }

    /**
     * Human-readable reason when withdrawals are blocked (global admin lock, per-user flag, or 24h stake lock).
     */
    public function withdrawalLockMessage(): ?string
    {
        if (SiteSetting::withdrawalsGloballyDisabled()) {
            return 'Withdrawals are temporarily disabled for all members. Please try again later.';
        }

        $globalUntil = SiteSetting::withdrawalsGloballyLockedUntil();
        if ($globalUntil !== null) {
            $when = $globalUntil
                ->timezone(config('app.timezone'))
                ->format('d M Y, h:i A');

            return 'Withdrawals are locked for all members until '.$when.'.';
        }

        if (! app(\App\Services\Member\MemberActivationService::class)->isIdActive($this)) {
            return 'Your Member ID is inactive. Activate with staking before you can withdraw.';
        }

        if ((bool) $this->withdrawals_disabled) {
            return 'Your withdrawal is temporarily off. Please contact support — admin will review your account.';
        }

        if ((bool) config('income.withdrawal_ignore_personal_locks', false)) {
            return null;
        }

        if ($this->withdrawals_locked_until !== null && $this->withdrawals_locked_until->isFuture()) {
            $when = $this->withdrawals_locked_until
                ->timezone(config('app.timezone'))
                ->format('d M Y, h:i A');

            return 'Withdrawals are locked for 24 hours after your stake was created. You can withdraw after '.$when.'.';
        }

        return null;
    }

    /**
     * After ICO createStake / wallet RACE StakeOpened / Engine stake: activate Member ID and lock withdrawals 24h.
     */
    public function activateIdAndLockWithdrawalsAfterStake(): void
    {
        $patch = [];

        if ($this->id_activated_at === null) {
            $patch['id_activated_at'] = now();
        }
        if ($this->participation_activated_at === null) {
            $patch['participation_activated_at'] = now();
        }

        $until = now()->addHours(24);
        if ($this->withdrawals_locked_until === null || $this->withdrawals_locked_until->lt($until)) {
            $patch['withdrawals_locked_until'] = $until;
        }

        if ($patch !== []) {
            $this->forceFill($patch)->save();
        }
    }

    /**
     * Activate Member ID + participation for an existing on-chain stake without touching
     * withdrawals_locked_until (repair path for old stakes).
     */
    public function activateIdWithoutLock(): void
    {
        $patch = [];

        if ($this->id_activated_at === null) {
            $patch['id_activated_at'] = now();
        }
        if ($this->participation_activated_at === null) {
            $patch['participation_activated_at'] = now();
        }

        if ($patch !== []) {
            $this->forceFill($patch)->save();
        }
    }

    public function isLendingAccessActive(): bool
    {
        return ($this->lending_user_status ?? self::LENDING_STATUS_ACTIVE) === self::LENDING_STATUS_ACTIVE;
    }

    /**
     * @return array<string, mixed>
     */
    public function lendingAccessForUi(): array
    {
        $blocked = ! $this->isLendingAccessActive();

        return [
            'status' => $blocked ? self::LENDING_STATUS_BLOCKED : self::LENDING_STATUS_ACTIVE,
            'blocked' => $blocked,
            'reason' => $blocked ? (string) ($this->lending_block_reason ?? '') : null,
            'blocked_at' => $blocked ? $this->lending_blocked_at?->toIso8601String() : null,
        ];
    }

    public function lendingBlockedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lending_blocked_by');
    }

    public function lendingAdminActions(): HasMany
    {
        return $this->hasMany(LendingAdminAction::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\SiteSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Filament\Notifications\Notification;
class DataMemberWithdrawalsPage extends DataBridgePage
{
    protected static ?string $slug = 'member-withdrawals';

    protected function orchidView(): string
    {
        return 'filament.partials.member-withdrawals';
    }

protected function pageData(): array
    {
        $disabled = SiteSetting::withdrawalsGloballyDisabled();
        $until = SiteSetting::withdrawalsGloballyLockedUntil();
        $rawUntil = SiteSetting::get(SiteSetting::KEY_WITHDRAWALS_GLOBALLY_LOCKED_UNTIL);
        $personalLocked = User::query()
            ->where(function ($q): void {
                $q->where('withdrawals_disabled', true)
                    ->orWhere(function ($q2): void {
                        $q2->whereNotNull('withdrawals_locked_until')
                            ->where('withdrawals_locked_until', '>', now());
                    });
            })
            ->count();

        if ($disabled) {
            $status = __('GLOBAL Permanent OFF — no member can withdraw');
        } elseif ($until !== null) {
            $status = __('GLOBAL timed lock until :when', [
                'when' => $until->timezone(config('app.timezone'))->format('d M Y, h:i A'),
            ]);
        } else {
            $status = __('GLOBAL withdrawals ON');
        }

        if ((bool) config('income.withdrawal_ignore_personal_locks', false)) {
            $status .= ' · '.__('TEST MODE: 24h stake lock ignored (admin per-member OFF still applies; WITHDRAWAL_IGNORE_PERSONAL_LOCKS=true)');
        } elseif ($personalLocked > 0) {
            $status .= ' · '.__(':count members still have personal OFF/timed stake lock', [
                'count' => $personalLocked,
            ]);
        }

        return [
            'status_preview' => $status,
            'withdrawals_disabled' => $disabled,
            'lock_hours' => null,
            'withdrawals_locked_until' => $rawUntil ? Carbon::parse($rawUntil) : null,
            'clear_timed_lock' => false,
            'clear_all_personal_locks' => true,
        ];
    }

    public function startNow(): RedirectResponse
    {
        SiteSetting::set(SiteSetting::KEY_WITHDRAWALS_GLOBALLY_DISABLED, '0');
        SiteSetting::set(SiteSetting::KEY_WITHDRAWALS_GLOBALLY_LOCKED_UNTIL, null);
        $cleared = $this->clearAllPersonalLocks();

        Notification::make()->title(__('Global withdrawals ON. Cleared personal locks on :count members.', [
            'count' => $cleared,
        ]))->send();

        return redirect(static::getUrl());
    }

    public function save(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'withdrawals_disabled' => ['nullable', 'boolean'],
            'lock_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'withdrawals_locked_until' => ['nullable', 'date'],
            'clear_timed_lock' => ['nullable', 'boolean'],
            'clear_all_personal_locks' => ['nullable', 'boolean'],
        ]);

        $disabled = (bool) ($validated['withdrawals_disabled'] ?? false);
        $clearTimed = (bool) ($validated['clear_timed_lock'] ?? false);
        $clearPersonal = (bool) ($validated['clear_all_personal_locks'] ?? false);
        $lockHours = isset($validated['lock_hours']) && $validated['lock_hours'] !== '' && $validated['lock_hours'] !== null
            ? (int) $validated['lock_hours']
            : null;
        $untilRaw = $validated['withdrawals_locked_until'] ?? null;

        SiteSetting::set(
            SiteSetting::KEY_WITHDRAWALS_GLOBALLY_DISABLED,
            $disabled ? '1' : '0',
        );

        if ($clearTimed) {
            SiteSetting::set(SiteSetting::KEY_WITHDRAWALS_GLOBALLY_LOCKED_UNTIL, null);
        } elseif (is_string($untilRaw) && trim($untilRaw) !== '') {
            $until = Carbon::parse($untilRaw, config('app.timezone'));
            SiteSetting::set(
                SiteSetting::KEY_WITHDRAWALS_GLOBALLY_LOCKED_UNTIL,
                $until->isFuture() ? $until->toIso8601String() : null,
            );
        } elseif ($lockHours !== null && $lockHours > 0) {
            SiteSetting::set(
                SiteSetting::KEY_WITHDRAWALS_GLOBALLY_LOCKED_UNTIL,
                now()->addHours($lockHours)->toIso8601String(),
            );
        }

        $globallyOpen = ! $disabled && SiteSetting::withdrawalsGloballyLockedUntil() === null;
        $cleared = 0;
        if ($globallyOpen && $clearPersonal) {
            $cleared = $this->clearAllPersonalLocks();
        }

        if ($disabled) {
            Notification::make()->title(__('Global Permanent OFF saved — all members blocked.'))->send();
        } elseif (SiteSetting::withdrawalsGloballyLockedUntil() !== null) {
            $when = SiteSetting::withdrawalsGloballyLockedUntil()
                ->timezone(config('app.timezone'))
                ->format('d M Y, h:i A');
            Notification::make()->title(__('Global timed lock until :when for all members.', ['when' => $when]))->send();
        } else {
            Notification::make()->title(__('Global withdrawals ON.:extra', [
                'extra' => $cleared > 0
                    ? ' '.__('Cleared personal locks on :count members.', ['count' => $cleared])
                    : '',
            ]))->send();
        }

        return redirect(static::getUrl());
    }

    private function clearAllPersonalLocks(): int
    {
        return User::query()->update([
            'withdrawals_disabled' => false,
            'withdrawals_locked_until' => null,
        ]);
    }
}

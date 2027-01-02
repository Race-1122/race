<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Support\PlatformPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminViewAsUserService
{
    public const SESSION_FLAG = 'admin_view_only';

    public const SESSION_ADMIN_ID = 'admin_view_as_admin_id';

    public function enter(User $admin, User $target): RedirectResponse
    {
        if (! $admin->hasAccess('platform.data')) {
            abort(403);
        }

        if ((int) $admin->id === (int) $target->id) {
            return back()->with('warning', __('You are already signed in as that user.'));
        }

        if ($this->isStaff($target)) {
            return back()->with('warning', __('Cannot open an admin account in view-only member login.'));
        }

        session([
            self::SESSION_FLAG => true,
            self::SESSION_ADMIN_ID => $admin->id,
        ]);
        Auth::login($target);

        Log::info('admin_view_as', [
            'admin_id' => $admin->id,
            'target_id' => $target->id,
            'target_member' => $target->member_number,
        ]);

        return redirect()->route('dashboard')->with(
            'status',
            __('View-only: you can look, not change this account.'),
        );
    }

    public function exit(): RedirectResponse
    {
        $adminId = (int) session(self::SESSION_ADMIN_ID, 0);
        session()->forget([self::SESSION_FLAG, self::SESSION_ADMIN_ID]);

        if ($adminId > 0) {
            $admin = User::query()->find($adminId);
            if ($admin !== null) {
                Auth::login($admin);
            }
        }

        return redirect()->to(PlatformPermissions::panelUrl().'/members')
            ->with('status', __('Returned to admin.'));
    }

    public function isActive(): bool
    {
        return (bool) session(self::SESSION_FLAG) && Auth::check();
    }

    public function isStaff(User $user): bool
    {
        return $user->hasAccess('platform.index')
            || $user->hasAccess('platform.data')
            || $user->hasAccess('platform.systems.users');
    }
}
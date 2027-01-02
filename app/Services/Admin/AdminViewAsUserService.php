<?php

namespace App\Services\Admin;

use App\Filament\Pages\Data\DataUserFullDataListPage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminViewAsUserService
{
    public const SESSION_FLAG = 'admin_view_only';

    public const SESSION_ADMIN_ID = 'admin_view_as_admin_id';

    /**
     * @return array{ok: bool, url?: string, message?: string}
     */
    public function tryEnter(User $admin, User $target): array
    {
        if (! $admin->hasAccess('platform.data')) {
            return ['ok' => false, 'message' => __('Only full admins can log in as a member.')];
        }

        if ((int) $admin->id === (int) $target->id) {
            return ['ok' => false, 'message' => __('You are already signed in as that user.')];
        }

        if ($this->isStaff($target)) {
            return ['ok' => false, 'message' => __('Cannot open an admin account in view-only member login.')];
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

        return [
            'ok' => true,
            'url' => route('dashboard'),
        ];
    }

    public function enter(User $admin, User $target): RedirectResponse
    {
        $result = $this->tryEnter($admin, $target);
        if (! $result['ok']) {
            return back()->with('warning', $result['message'] ?? __('Could not log in.'));
        }

        return redirect()->to($result['url'])->with(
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

        return redirect()->to(DataUserFullDataListPage::getUrl())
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
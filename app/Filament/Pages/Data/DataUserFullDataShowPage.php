<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\User;
use App\Support\MemberCode;
use App\Services\Admin\AdminViewAsUserService;
use App\Services\Admin\UserDossierService;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DataUserFullDataShowPage extends DataBridgePage
{
    public User $user;

    protected static ?string $slug = 'user-full-data/{user}';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    protected function orchidView(): string
    {
        return 'filament.partials.user-full-data-show';
    }

    public function mount(User $user): void
    {
        $this->user = $user;
    }

    protected function pageData(): array
    {
        $dossier = app(UserDossierService::class)->summarize($this->user);

        $admin = auth()->user();

        return [
            'user' => $this->user,
            'dossier' => $dossier,
            'member_label' => MemberCode::format($this->user->member_number),
            'withdrawal_disabled_flag' => (bool) $this->user->withdrawals_disabled,
            'show_user_id' => $this->user->id,
            'can_login_as' => $admin?->hasAccess('platform.data') === true,
            'can_manage_withdraw' => $admin?->hasAccess('platform.data') === true,
            'back_url' => DataUserFullDataListPage::getUrl(),
        ];
    }

    public function disableWithdrawals(): RedirectResponse
    {
        $this->user->forceFill(['withdrawals_disabled' => true])->save();
        Notification::make()->title(__('Withdrawals temporary OFF (1).'))->send();

        return redirect(static::getUrl(['user' => $this->user->id]));
    }

    public function enableWithdrawals(): RedirectResponse
    {
        $this->user->forceFill(['withdrawals_disabled' => false])->save();
        Notification::make()->title(__('Withdrawals ON (0).'))->send();

        return redirect(static::getUrl(['user' => $this->user->id]));
    }

    public function loginAsViewOnly(Request $request, AdminViewAsUserService $viewAs): RedirectResponse
    {
        return $viewAs->enter($request->user(), $this->user);
    }
}
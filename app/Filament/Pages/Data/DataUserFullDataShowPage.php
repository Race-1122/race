<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Pages\Data\Concerns\LogsInAsMemberFromJanamkundli;
use App\Models\User;
use App\Support\MemberCode;
use App\Services\Admin\AdminViewAsUserService;
use App\Services\Admin\UserDossierService;
use Filament\Notifications\Notification;
class DataUserFullDataShowPage extends DataBridgePage
{
    use LogsInAsMemberFromJanamkundli;

    public int $userId;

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

    public function mount(int $user): void
    {
        $this->userId = $user;
    }

    protected function member(): User
    {
        return User::query()->findOrFail($this->userId);
    }

    protected function pageData(): array
    {
        $user = $this->member();
        $dossier = app(UserDossierService::class)->summarize($user);

        $admin = auth()->user();

        return [
            'user' => $user,
            'dossier' => $dossier,
            'member_label' => MemberCode::format($user->member_number),
            'withdrawal_disabled_flag' => (bool) $user->withdrawals_disabled,
            'show_user_id' => $user->id,
            'can_login_as' => $this->canLoginAsMember($user),
            'can_manage_withdraw' => $admin?->hasAccess('platform.data') === true,
            'back_url' => DataUserFullDataListPage::getUrl(),
        ];
    }

    public function disableWithdrawals(): void
    {
        $user = $this->member();
        $user->forceFill(['withdrawals_disabled' => true])->save();
        Notification::make()->title(__('Withdrawals temporary OFF (1).'))->send();
    }

    public function enableWithdrawals(): void
    {
        $user = $this->member();
        $user->forceFill(['withdrawals_disabled' => false])->save();
        Notification::make()->title(__('Withdrawals ON (0).'))->send();
    }

    public function loginAsViewOnly(AdminViewAsUserService $viewAs): void
    {
        $this->loginAsMember($this->member(), $viewAs);
    }
}
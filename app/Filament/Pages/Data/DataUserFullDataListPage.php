<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Concerns\AdminLivewireListSearch;
use App\Filament\Pages\Data\Concerns\ResolvesJanamkundliUser;
use App\Models\User;
use App\Services\Admin\AdminViewAsUserService;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
class DataUserFullDataListPage extends DataBridgePage
{
    use AdminLivewireListSearch;
    use ResolvesJanamkundliUser;

    public string $loginUserId = '';

    protected static ?string $slug = 'user-full-data';

    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $navigationLabel = 'User janamkundli';

    protected static ?string $title = 'User janamkundli';

    protected static string|\UnitEnum|null $navigationGroup = 'Members';

    protected static ?int $navigationSort = 3;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('platform.data') || $user->hasAccess('platform.watch'));
    }

    public function mount(): void
    {
        $this->syncSearchFromRequest();
    }

    protected function orchidView(): string
    {
        return 'filament.partials.user-full-data-list';
    }

    protected function pageData(): array
    {
        $users = User::query()
            ->with(['roles', 'referrer:id,name,email,member_number'])
            ->withCount([
                'referrals as direct_team_count',
                'investments as investments_count',
                'ledgerEntries as ledger_entries_count',
            ]);

        if ($this->search !== '') {
            $this->applyUserSearch($users, $this->search);
        }

        $admin = auth()->user();

        return [
            'search' => $this->search,
            'login_user_id' => $this->loginUserId,
            'can_login_as' => $admin?->hasAccess('platform.data') === true,
            'users' => $users->orderByDesc('id')->paginate(25)->withQueryString(),
        ];
    }

    public function openJanamkundliByLoginId(): RedirectResponse
    {
        $user = $this->resolveQuickUser($this->loginUserId);
        if ($user === null) {
            Notification::make()->title(__('No member found for that User ID / RC / wallet.'))->warning()->send();

            return redirect(static::getUrl());
        }

        return redirect(DataUserFullDataShowPage::getUrl(['user' => $user->id]));
    }

    public function loginAsByLoginId(AdminViewAsUserService $viewAs): RedirectResponse
    {
        if (auth()->user()?->hasAccess('platform.data') !== true) {
            Notification::make()->title(__('Only full admins can log in as a member.'))->warning()->send();

            return redirect(static::getUrl());
        }

        $user = $this->resolveQuickUser($this->loginUserId);
        if ($user === null) {
            Notification::make()->title(__('No member found for that User ID / RC / wallet.'))->warning()->send();

            return redirect(static::getUrl());
        }

        return $viewAs->enter(request()->user(), $user);
    }

    public function searchMembers(): RedirectResponse
    {
        $search = trim($this->search);

        $user = $this->resolveQuickUser($search);
        if ($user !== null && $this->shouldOpenDossierDirectly($search)) {
            return redirect(DataUserFullDataShowPage::getUrl(['user' => $user->id]));
        }

        if (preg_match('/^0x[a-fA-F0-9]{40}$/', $search) === 1) {
            Notification::make()->title(__('No member found for that wallet address.'))->warning()->send();

            return redirect(static::getUrl());
        }

        $this->search = $search;

        return redirect(static::getUrl(array_filter(['search' => $search !== '' ? $search : null])));
    }

    private function shouldOpenDossierDirectly(string $search): bool
    {
        if (preg_match('/^0x[a-fA-F0-9]{40}$/', $search) === 1) {
            return true;
        }

        if (ctype_digit($search)) {
            return true;
        }

        return (bool) preg_match('/^RC?\s*\d+$/i', $search);
    }

    public function loginAsViewOnly(int $id, AdminViewAsUserService $viewAs): RedirectResponse
    {
        $target = User::query()->findOrFail($id);

        return $viewAs->enter(request()->user(), $target);
    }

    private function applyUserSearch(Builder $users, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $users->where(function (Builder $inner) use ($like, $search): void {
            $inner->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('member_number', 'like', $like)
                ->orWhere('referral_code', 'like', $like)
                ->orWhere('wallet_address', 'like', $like);
            if (ctype_digit($search)) {
                $inner->orWhere('id', (int) $search);
            }
        });
    }
}
<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Concerns\AdminLivewireListSearch;
use App\Models\User;
use App\Services\Admin\AdminViewAsUserService;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DataUserFullDataListPage extends DataBridgePage
{
    use AdminLivewireListSearch;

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

        return [
            'search' => $this->search,
            'users' => $users->orderByDesc('id')->paginate(25)->withQueryString(),
        ];
    }

    public function searchMembers(Request $request): RedirectResponse
    {
        $search = trim((string) $request->input('search', $this->search));

        if (preg_match('/^0x[a-fA-F0-9]{40}$/', $search) === 1) {
            $wallet = strtolower($search);
            $user = User::query()->whereRaw('LOWER(wallet_address) = ?', [$wallet])->first();
            if ($user) {
                return redirect(DataUserFullDataShowPage::getUrl(['user' => $user->id]));
            }
            Notification::make()->title(__('No member found for that wallet address.'))->warning()->send();

            return redirect(static::getUrl());
        }

        $digits = preg_replace('/\D+/', '', $search);
        if ($digits !== null && $digits !== '') {
            $memberNo = (int) ltrim($digits, '0');
            $byMember = $memberNo > 0 ? User::query()->where('member_number', $memberNo)->first() : null;
            if ($byMember) {
                return redirect(DataUserFullDataShowPage::getUrl(['user' => $byMember->id]));
            }
            if (ctype_digit($search)) {
                $byId = User::query()->find((int) $search);
                if ($byId) {
                    return redirect(DataUserFullDataShowPage::getUrl(['user' => $byId->id]));
                }
            }
        }

        $this->search = $search;

        return redirect(static::getUrl(array_filter(['search' => $search !== '' ? $search : null])));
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
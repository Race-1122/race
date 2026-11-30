<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\BlockchainParticipation;
use App\Models\User;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\UserFullDataSearchLayout;
use App\Orchid\Layouts\Data\UserFullDataSearchListLayout;
use App\Services\Admin\AdminViewAsUserService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Orchid\Screen\Action;
use Orchid\Support\Facades\Toast;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;

class UserFullDataListScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public string $search = '';

    public function query(): iterable
    {
        $this->search = trim((string) request()->query('search', ''));

        $users = User::query()
            ->with(['roles', 'referrer:id,name,email,member_number'])
            ->withCount([
                'referrals as direct_team_count',
                'investments as investments_count',
                'ledgerEntries as ledger_entries_count',
            ]);

        if ($this->search !== '') {
            $this->applySearch($users, $this->search);
        }

        return [
            'search' => $this->search,
            'users' => $users
                ->defaultSort('id', 'desc')
                ->paginate(25)
                ->withQueryString(),
        ];
    }

    public function name(): ?string
    {
        return __('User Full Data');
    }

    public function description(): ?string
    {
        return __('Search member ID / RC number / wallet (0x…) to open janamkundli. There you can temporary-disable withdrawal (1) or turn it ON (0).');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return [
            Button::make(__('Search'))
                ->icon('bs.search')
                ->method('search'),

            Link::make(__('Clear'))
                ->icon('bs.x-circle')
                ->route('platform.data.user-full-data')
                ->canSee($this->search !== ''),
        ];
    }

    public function layout(): iterable
    {
        return [
            UserFullDataSearchLayout::class,
            UserFullDataSearchListLayout::class,
        ];
    }

    public function search(Request $request): RedirectResponse
    {
        $raw = $request->input('search', '');
        if (is_array($raw)) {
            $raw = $raw['search'] ?? reset($raw) ?: '';
        }
        $search = trim((string) $raw);

        if (preg_match('/^0x[a-fA-F0-9]{40}$/', $search) === 1) {
            $wallet = strtolower($search);
            $user = User::query()->whereRaw('LOWER(wallet_address) = ?', [$wallet])->first();
            if ($user) {
                return redirect()->route('platform.data.user-full-data.show', $user->id);
            }
            Toast::warning(__('No member found for that wallet address.'));
        }

        // Member ID / RC number → open janamkundli directly.
        $digits = preg_replace('/\D+/', '', $search);
        if ($digits !== null && $digits !== '') {
            $memberNo = (int) ltrim($digits, '0');
            $byMember = $memberNo > 0
                ? User::query()->where('member_number', $memberNo)->first()
                : null;
            if ($byMember) {
                return redirect()->route('platform.data.user-full-data.show', $byMember->id);
            }
            if (ctype_digit($search)) {
                $byId = User::query()->find((int) $search);
                if ($byId) {
                    return redirect()->route('platform.data.user-full-data.show', $byId->id);
                }
            }
        }

        return redirect()->route(
            'platform.data.user-full-data',
            $search === '' ? [] : ['search' => $search],
        );
    }

    public function loginAsViewOnly(Request $request, AdminViewAsUserService $viewAs): RedirectResponse
    {
        $id = (int) ($request->input('id') ?? $request->input('user'));
        $target = User::query()->findOrFail($id);

        return $viewAs->enter($request->user(), $target);
    }

    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
        $digits = preg_replace('/\D+/', '', $search);
        $userColumns = array_flip(Schema::getColumnListing('users'));

        $query->where(function (Builder $q) use ($search, $like, $digits, $userColumns): void {
            if (ctype_digit($search)) {
                $q->orWhere('id', (int) $search);
            }

            if ($digits !== null && $digits !== '' && isset($userColumns['member_number'])) {
                $q->orWhere('member_number', (int) ltrim($digits, '0'));
            }

            foreach (['name', 'email', 'referral_code', 'joined_with_code', 'wallet_address'] as $column) {
                if (isset($userColumns[$column])) {
                    $q->orWhere($column, 'like', $like);
                }
            }

            if (class_exists(BlockchainParticipation::class) && Schema::hasTable('blockchain_participations')) {
                $q->orWhereIn('id', BlockchainParticipation::query()
                    ->select('user_id')
                    ->where('wallet_address', 'like', $like));
            }
        });
    }
}

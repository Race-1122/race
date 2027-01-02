<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Concerns\AdminLivewireListSearch;
use App\Models\User;
use App\Support\MemberCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Filament\Notifications\Notification;
class DataTeamStructurePage extends DataBridgePage
{
    use AdminLivewireListSearch;

    protected static ?string $slug = 'team-structure';

    public function mount(): void
    {
        $this->syncSearchFromRequest();
    }

    protected function orchidView(): string
    {
        return 'filament.partials.team-structure';
    }

protected function pageData(): array
    {
        $q = User::query()
            ->with(['referrer:id,name,email,member_number,referral_code,level'])
            ->withCount('referrals as direct_team_count');

        if ($this->search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $this->search).'%';
            $q->where(function (Builder $inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('member_number', 'like', $like)
                    ->orWhere('referral_code', 'like', $like);
                if (ctype_digit($this->search)) {
                    $inner->orWhere('id', (int) $this->search)
                        ->orWhere('referred_by', (int) $this->search);
                }
            });
        }

        return [
            'search' => $this->search,
            'members' => $q->defaultSort('id', 'desc')->paginate(30)->withQueryString(),
        ];
    }

    public function disableWithdrawals(int $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        $user->forceFill(['withdrawals_disabled' => true])->save();

        Notification::make()->title(__('Withdrawals disabled for :member.', [
            'member' => MemberCode::format($user->member_number),
        ]))->send();

        return redirect(static::getUrl());
    }

    public function enableWithdrawals(int $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        $user->forceFill(['withdrawals_disabled' => false])->save();

        Notification::make()->title(__('Withdrawals enabled for :member.', [
            'member' => MemberCode::format($user->member_number),
        ]))->send();

        return redirect(static::getUrl());
    }
}

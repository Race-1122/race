<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Concerns\AdminLivewireListSearch;
use App\Models\UserWallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Filament\Notifications\Notification;
class DataUserWalletsPage extends DataBridgePage
{
    use AdminLivewireListSearch;

    protected static ?string $slug = 'user-wallets';

    public function mount(): void
    {
        $this->syncSearchFromRequest();
    }

    protected function orchidView(): string
    {
        return 'filament.partials.user-wallets';
    }

protected function pageData(): array
    {
        $q = UserWallet::query()->with('user:id,name,email');
        $this->applyAdminSearch($q, $this->search, [], ['name', 'email', 'member_number']);

        return [
            'search' => $this->search,
            'user_wallets' => $q->defaultSort('id', 'desc')->paginate(30)->withQueryString(),
        ];
    }

    public function remove(int $id): RedirectResponse
    {
        UserWallet::query()->whereKey($id)->delete();
        Notification::make()->title(__('Removed'))->send();

        return redirect(static::getUrl());
    }
}

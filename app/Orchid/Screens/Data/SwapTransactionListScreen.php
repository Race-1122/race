<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\SwapTransaction;
use App\Orchid\Concerns\HasAdminListSearch;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\AdminListSearchLayout;
use App\Orchid\Layouts\Data\SwapTransactionListLayout;
use Orchid\Screen\Action;
use Orchid\Screen\Screen;

class SwapTransactionListScreen extends Screen
{
    use HasAdminListSearch;
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $this->loadSearchFromRequest();

        $q = SwapTransaction::query()->with('user:id,name,email,member_number');
        $this->applyAdminSearch($q, $this->search, [
            'side',
            'tx_hash',
            'wallet_address',
            'member_number',
            'status',
            'route',
        ]);

        return [
            'search' => $this->search,
            'swap_transactions' => $q->defaultSort('id', 'desc')->paginate(30)->withQueryString(),
        ];
    }

    public function name(): ?string
    {
        return __('Swap transactions');
    }

    public function description(): ?string
    {
        return __('Internal Swap (BSC) buys and sells recorded for system members.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return $this->searchCommandBar('platform.data.swap-transactions');
    }

    public function layout(): iterable
    {
        return [
            AdminListSearchLayout::class,
            SwapTransactionListLayout::class,
        ];
    }

    protected function searchRedirectRoute(): string
    {
        return 'platform.data.swap-transactions';
    }
}

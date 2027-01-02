<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\SwapTransaction;
use App\Orchid\Concerns\HasAdminListSearch;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\AdminListSearchLayout;
use App\Orchid\Layouts\Data\SwapTransactionListLayout;
use App\Services\Blockchain\SwapTransactionRecorder;
use App\Support\AdminContractAddressBook;
use App\Support\AdminHubStats;
use Carbon\Carbon;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class SwapTransactionListScreen extends Screen
{
    use HasAdminListSearch;
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $this->loadSearchFromRequest();

        app(SwapTransactionRecorder::class)->syncMissingCompanyFunds();
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');
        $start = Carbon::now($tz)->startOfDay()->utc();
        $today = SwapTransaction::query()
            ->where('status', '!=', SwapTransaction::STATUS_FAILED)
            ->where('created_at', '>=', $start);
        $buy = (float) (clone $today)->where('side', SwapTransaction::SIDE_BUY)->sum('amount_in');
        $sell = (float) (clone $today)->where('side', SwapTransaction::SIDE_SELL)->sum('amount_out');

        $q = SwapTransaction::query()->with('user:id,name,email,member_number');
        $this->applyAdminSearch($q, $this->search, [
            'side',
            'tx_hash',
            'wallet_address',
            'member_number',
            'status',
            'route',
        ]);

        $swapTotal = AdminHubStats::swapTransactionTotals();

        return [
            'search' => $this->search,
            'contracts' => AdminContractAddressBook::swapRelated(),
            'swap_company_buy' => number_format($buy, 2, '.', ''),
            'swap_company_sell' => number_format($sell, 2, '.', ''),
            'swap_company_net' => number_format($buy - $sell, 2, '.', ''),
            'swap_today_label' => Carbon::now($tz)->toDateString(),
            'swap_today_count' => (int) (clone $today)->count(),
            'swap_total_count' => $swapTotal['count'],
            'swap_total_buy' => $swapTotal['buy_usdt'],
            'swap_total_sell' => $swapTotal['sell_usdt'],
            'swap_transactions' => $q->defaultSort('id', 'desc')->paginate(30)->withQueryString(),
        ];
    }

    public function name(): ?string
    {
        return __('Swap');
    }

    public function description(): ?string
    {
        return __('Contracts, today/total stats, and all indexed swap rows.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return array_merge($this->searchCommandBar('platform.data.swap-transactions'), [
            Link::make(__('Race Coin swaps'))->icon('bs.coin')->route('platform.data.race-coin-swaps'),
            Link::make(__('Multisig swap ops'))->icon('bs.gear')->route('platform.data.multisig-hub'),
        ]);
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.swap-admin-header'),
            AdminListSearchLayout::class,
            SwapTransactionListLayout::class,
        ];
    }

    protected function searchRedirectRoute(): string
    {
        return 'platform.data.swap-transactions';
    }
}

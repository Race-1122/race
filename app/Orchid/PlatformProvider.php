<?php

declare(strict_types=1);

namespace App\Orchid;

use Orchid\Platform\Dashboard;
use Orchid\Platform\ItemPermission;
use Orchid\Platform\OrchidServiceProvider;
use Orchid\Screen\Actions\Menu;

class PlatformProvider extends OrchidServiceProvider
{
    /**
     * Bootstrap the application services.
     *
     * @param Dashboard $dashboard
     *
     * @return void
     */
    public function boot(Dashboard $dashboard): void
    {
        parent::boot($dashboard);
    }

    /**
     * Register the application menu.
     *
     * @return Menu[]
     */
    public function menu(): array
    {
        // Orchid Menu::canSee() requires bool (not Closure).
        $dataOrWatch = $this->userHasAnyAccess(['platform.data', 'platform.watch']);
        $dataOnly = $this->userHasAnyAccess(['platform.data']);

        return [
            Menu::make(__('Watch Panel'))
                ->icon('bs.eye')
                ->route('platform.data.watch-home')
                ->permission('platform.watch')
                ->title(__('Watch')),

            Menu::make(__('Dashboard'))
                ->icon('bs.speedometer2')
                ->route(config('platform.index'))
                ->title(__('Navigation')),

            Menu::make(__('All contracts & reports'))
                ->icon('bs.graph-up')
                ->route('platform.data.blockchain-overview')
                ->canSee($dataOrWatch)
                ->title(__('Blockchain')),

            Menu::make(__('On-chain stakes'))
                ->icon('bs.stack')
                ->route('platform.data.blockchain-stakes')
                ->canSee($dataOrWatch),

            Menu::make(__('Contracts detail'))
                ->icon('bs.eye')
                ->route('platform.data.contracts-watch')
                ->canSee($dataOrWatch),

            Menu::make(__('ICO deposit / start'))
                ->icon('bs.cash-coin')
                ->route('platform.data.ico-contract')
                ->permission('platform.data'),

            Menu::make(__('RACE fee wallets'))
                ->icon('bs.wallet2')
                ->route('platform.data.race-fee-wallets')
                ->permission('platform.data'),

            // —— Multisig V3 (organized ops) ——
            Menu::make(__('Multisig Control Center'))
                ->icon('bs.shield-lock')
                ->route('platform.data.multisig-hub')
                ->permission('platform.data')
                ->title(__('Multisig V3')),

            Menu::make(__('Pause / Unpause'))
                ->icon('bs.pause-circle')
                ->route('platform.data.multisig-pause')
                ->permission('platform.data'),

            Menu::make(__('Withdraw funds'))
                ->icon('bs.box-arrow-up-right')
                ->route('platform.data.multisig-withdraw-funds')
                ->permission('platform.data'),

            Menu::make(__('Add liquidity'))
                ->icon('bs.plus-circle')
                ->route('platform.data.add-liquidity')
                ->permission('platform.data'),

            Menu::make(__('Set swap price'))
                ->icon('bs.currency-dollar')
                ->route('platform.data.multisig-set-price')
                ->permission('platform.data'),

            Menu::make(__('Liquidity withdraw'))
                ->icon('bs.droplet')
                ->route('platform.data.multisig-liquidity')
                ->permission('platform.data'),

            Menu::make(__('Token settings'))
                ->icon('bs.coin')
                ->route('platform.data.multisig-token-ops')
                ->permission('platform.data'),

            Menu::make(__('Swap settings'))
                ->icon('bs.arrow-left-right')
                ->route('platform.data.multisig-swap-ops')
                ->permission('platform.data'),

            Menu::make(__('BUY 55/45 wallets'))
                ->icon('bs.pie-chart')
                ->route('platform.data.multisig-buy-distribution')
                ->permission('platform.data'),

            Menu::make(__('Income / Poster'))
                ->icon('bs.cash-stack')
                ->route('platform.data.multisig-income-ops')
                ->permission('platform.data'),

            Menu::make(__('V3 Go-Live wiring'))
                ->icon('bs.lightning-charge')
                ->route('platform.data.v3-golive-multisig')
                ->permission('platform.data'),

            Menu::make(__('Fund addresses (read-only)'))
                ->icon('bs.safe2')
                ->route('platform.data.multisig-funds')
                ->permission('platform.data'),

            Menu::make(__('Team structure'))
                ->icon('bs.diagram-3')
                ->route('platform.data.team')
                ->canSee($dataOrWatch)
                ->title(__('Members')),

            Menu::make(__('Change team structure'))
                ->icon('bs.arrow-left-right')
                ->route('platform.data.change-sponsor')
                ->canSee($dataOnly),

            Menu::make(__('User janamkundli'))
                ->icon('bs.person-lines-fill')
                ->route('platform.data.user-full-data')
                ->canSee($dataOrWatch),

            Menu::make(__('User wallets'))
                ->icon('bs.wallet2')
                ->route('platform.data.user-wallets')
                ->canSee($dataOrWatch),

            Menu::make(__('Admin deposit'))
                ->icon('bs.plus-circle')
                ->route('platform.data.admin-deposit')
                ->canSee($dataOnly),

            Menu::make(__('Global withdrawals'))
                ->icon('bs.slash-circle')
                ->route('platform.data.member-withdrawals')
                ->canSee($dataOnly),

            Menu::make(__('Settle income as RACE'))
                ->icon('bs.currency-exchange')
                ->route('platform.data.income-race-settle')
                ->canSee($dataOnly),

            Menu::make(__('Income minter (Multisig)'))
                ->icon('bs.shield-lock')
                ->route('platform.data.income-minter-multisig')
                ->canSee($dataOnly),

            Menu::make(__('Stake 4% fee exempt (Multisig)'))
                ->icon('bs.shield-check')
                ->route('platform.data.stake-fee-exempt-multisig')
                ->canSee($dataOnly),

            Menu::make(__('Support & complaints'))
                ->icon('bs.headset')
                ->route('platform.data.support-tickets')
                ->canSee($dataOrWatch),

            Menu::make(__('Withdrawals'))
                ->icon('bs.cash-coin')
                ->route('platform.data.withdrawals')
                ->canSee($dataOrWatch)
                ->title(__('Money')),

            Menu::make(__('Finance & stake reports'))
                ->icon('bs.file-earmark-bar-graph')
                ->route('platform.data.monthly-report')
                ->canSee($dataOrWatch)
                ->title(__('Reports')),

            Menu::make(__('Treasury address'))
                ->icon('bs.box-arrow-in-down')
                ->route('platform.data.treasury')
                ->canSee($dataOnly),

            Menu::make(__('Income plan (read-only)'))
                ->icon('bs.percent')
                ->route('platform.data.income')
                ->canSee($dataOrWatch),

            Menu::make(__('Income release (manual)'))
                ->icon('bs.play-circle')
                ->route('platform.data.income-jobs')
                ->canSee($dataOnly),

            Menu::make(__('Investments'))
                ->icon('bs.cash-stack')
                ->route('platform.data.investments')
                ->canSee($dataOrWatch),

            Menu::make(__('Ledger'))
                ->icon('bs.journal-text')
                ->route('platform.data.ledger-entries')
                ->canSee($dataOrWatch),

            Menu::make(__('Milestones'))
                ->icon('bs.flag')
                ->route('platform.data.milestone-payouts')
                ->canSee($dataOrWatch),

            Menu::make(__('Race Coin swaps'))
                ->icon('bs.arrow-left-right')
                ->route('platform.data.race-coin-swaps')
                ->canSee($dataOrWatch),

            Menu::make(__('Swap transactions'))
                ->icon('bs.arrow-repeat')
                ->route('platform.data.swap-transactions')
                ->canSee($dataOrWatch),

            Menu::make(__('Member popup'))
                ->icon('bs.chat-square-text')
                ->route('platform.data.member-popup')
                ->canSee($dataOnly),

            Menu::make(__('Users'))
                ->icon('bs.people')
                ->route('platform.systems.users')
                ->permission('platform.systems.users')
                ->title(__('System')),

            Menu::make(__('Roles'))
                ->icon('bs.shield')
                ->route('platform.systems.roles')
                ->permission('platform.systems.roles'),

            Menu::make(__('Lending users'))
                ->icon('bs.person-badge')
                ->route('platform.lending.users')
                ->permission(['lending.user.block', 'lending.user.unblock']),
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userHasAnyAccess(array $permissions): bool
    {
        $user = auth()->user();
        if ($user === null || ! method_exists($user, 'hasAccess')) {
            return false;
        }

        foreach ($permissions as $permission) {
            if ($user->hasAccess($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Register permissions for the application.
     *
     * @return ItemPermission[]
     */
    public function permissions(): array
    {
        return [
            ItemPermission::group(__('System'))
                ->addPermission('platform.systems.roles', __('Roles'))
                ->addPermission('platform.systems.users', __('Users')),

            ItemPermission::group(__('Application data'))
                ->addPermission('platform.data', __('Treasury, income, investments, ledger, wallets (admin edit)'))
                ->addPermission('platform.watch', __('Watch panel — view all data, no edits')),

            ItemPermission::group(__('Lending'))
                ->addPermission('lending.user.block', __('Block Lending ID'))
                ->addPermission('lending.user.unblock', __('Unblock Lending ID')),
        ];
    }
}

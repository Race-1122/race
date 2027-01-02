<?php

declare(strict_types=1);

namespace App\Support;

use App\Filament\Pages\AdminAllTools;
use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\CompanyFundReport;
use App\Filament\Pages\Data\DataAdminDepositPage;
use App\Filament\Pages\Data\DataBlockchainOverviewPage;
use App\Filament\Pages\Data\DataBlockchainStakesPage;
use App\Filament\Pages\Data\DataChangeSponsorPage;
use App\Filament\Pages\Data\DataContractWatchPage;
use App\Filament\Pages\Data\DataIcoContractPage;
use App\Filament\Pages\Data\DataIncomeJobsPage;
use App\Filament\Pages\Data\DataIncomeMinterPage;
use App\Filament\Pages\Data\DataIncomeRaceSettlePage;
use App\Filament\Pages\Data\DataIncomeSettingsPage;
use App\Filament\Pages\Data\DataMemberPopupPage;
use App\Filament\Pages\Data\DataMemberWithdrawalsPage;
use App\Filament\Pages\Data\DataMultisigFundsPage;
use App\Filament\Pages\Data\DataRaceFeeWalletsPage;
use App\Filament\Pages\Data\DataStakeFeeExemptPage;
use App\Filament\Pages\Data\DataStakesHubPage;
use App\Filament\Pages\Data\DataTeamStructurePage;
use App\Filament\Pages\Data\DataTreasuryPage;
use App\Filament\Pages\Data\DataUserFullDataListPage;
use App\Filament\Pages\Data\DataUserWalletsPage;
use App\Filament\Pages\Data\DataLendingUsersPage;
use App\Filament\Pages\Multisig\AddLiquidityPage;
use App\Filament\Pages\Multisig\MultisigBuyDistributionPage;
use App\Filament\Pages\Multisig\MultisigIncomeOpsPage;
use App\Filament\Pages\Multisig\MultisigLiquidityPage;
use App\Filament\Pages\Multisig\MultisigPausePage;
use App\Filament\Pages\Multisig\MultisigSetPricePage;
use App\Filament\Pages\Multisig\MultisigSwapOpsPage;
use App\Filament\Pages\Multisig\MultisigTokenOpsPage;
use App\Filament\Pages\Multisig\MultisigV3GoLivePage;
use App\Filament\Pages\Multisig\MultisigWithdrawFundsPage;
use App\Filament\Pages\MultisigControlCenter;
use App\Filament\Pages\StakesOverview;
use App\Filament\Pages\WatchPanel;
use App\Filament\Resources\Investments\InvestmentResource;
use App\Filament\Resources\LedgerEntries\LedgerEntryResource;
use App\Filament\Resources\RaceCoinSwaps\RaceCoinSwapResource;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Filament\Resources\SwapTransactions\SwapTransactionResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Withdrawals\WithdrawalResource;

/**
 * Purane Orchid admin menu ki poori list — Filament URLs ke saath.
 *
 * @phpstan-type Item array{label: string, desc: string, url: string|null, power: string, perms: list<string>}
 */
final class AdminMenuCatalog
{
    /**
     * @return list<array{title: string, items: list<Item>}>
     */
    public static function sections(): array
    {
        return [
            self::section(__('Navigation'), [
                self::item(__('Dashboard'), __('Aaj / pehle aaj metrics + live swap pool'), AdminDashboard::getUrl(), __('stats + links'), ['platform.data', 'platform.watch']),
                self::item(__('All admin tools (index)'), __('Har purana option ek list mein'), AdminAllTools::getUrl(), __('index'), ['platform.data', 'platform.watch']),
            ]),
            self::section(__('Watch'), [
                self::item(__('Watch Panel'), __('Aaj ki income ledger — read-only watchers'), WatchPanel::getUrl(), __('read'), ['platform.watch', 'platform.data']),
            ]),
            self::section(__('Blockchain'), [
                self::item(__('All contracts & reports'), __('Addresses, RPC, ICO/stake indexed totals'), DataBlockchainOverviewPage::getUrl(), __('read + links'), ['platform.data', 'platform.watch']),
                self::item(__('Contracts detail'), __('Per-contract live watch'), DataContractWatchPage::getUrl(), __('read'), ['platform.data', 'platform.watch']),
                self::item(__('ICO deposit / start phase'), __('ICO wallets, phases, Multisig start'), DataIcoContractPage::getUrl(), __('wallet + save settings'), ['platform.data']),
                self::item(__('RACE fee wallets'), __('Fee recipient / ICO admin wallets list'), DataRaceFeeWalletsPage::getUrl(), __('read'), ['platform.data']),
                self::item(__('Multisig funds (legacy view)'), __('Multisig balance summary screen'), DataMultisigFundsPage::getUrl(), __('read'), ['platform.data']),
            ]),
            self::section(__('Multisig V3'), self::multisigItems()),
            self::section(__('Members'), [
                self::item(__('Team structure'), __('Search members, sponsor, direct team'), DataTeamStructurePage::getUrl(), __('search + withdraw on/off'), ['platform.data', 'platform.watch']),
                self::item(__('Change team structure'), __('Move member under new sponsor'), DataChangeSponsorPage::getUrl(), __('write tree'), ['platform.data']),
                self::item(__('User janamkundli'), __('Full member dossier search'), DataUserFullDataListPage::getUrl(), __('read + view-as'), ['platform.data', 'platform.watch']),
                self::item(__('Members (Filament CRUD)'), __('users table edit/create'), UserResource::getUrl(), __('CRUD'), ['platform.data']),
                self::item(__('User wallets'), __('Bank / UPI wallets list'), DataUserWalletsPage::getUrl(), __('list + remove'), ['platform.data', 'platform.watch']),
                self::item(__('Lending users'), __('Block / unblock lending access'), DataLendingUsersPage::getUrl(), __('block/unblock'), ['lending.user.block', 'lending.user.unblock']),
            ]),
            self::section(__('Money & income'), [
                self::item(__('Admin deposit'), __('Manual credit member wallet'), DataAdminDepositPage::getUrl(), __('ledger write'), ['platform.data']),
                self::item(__('Settle income as RACE'), __('Queue RACE settlement + Multisig'), DataIncomeRaceSettlePage::getUrl(), __('queue + complete'), ['platform.data']),
                self::item(__('Income minter (Multisig)'), __('Poster / minter wiring txs'), DataIncomeMinterPage::getUrl(), __('Multisig 3/5'), ['platform.data']),
                self::item(__('Stake 4% fee exempt (Multisig)'), __('On-chain fee exempt flags'), DataStakeFeeExemptPage::getUrl(), __('Multisig 3/5'), ['platform.data']),
                self::item(__('Member petrol withdrawals'), __('Admin member withdrawal tool'), DataMemberWithdrawalsPage::getUrl(), __('process'), ['platform.data']),
                self::item(__('Treasury deposit address'), __('Site_settings deposit address'), DataTreasuryPage::getUrl(), __('save'), ['platform.data']),
            ]),
            self::section(__('Operations'), [
                self::item(__('Swap transactions'), __('Internal / company swap list'), SwapTransactionResource::getUrl(), __('list'), ['platform.data', 'platform.watch']),
                self::item(__('Race coin swaps'), __('RaceCoin swap rows'), RaceCoinSwapResource::getUrl(), __('list'), ['platform.data', 'platform.watch']),
                self::item(__('Stakes hub'), __('Indexed stakes hub (orchid layout)'), DataStakesHubPage::getUrl(), __('read'), ['platform.data', 'platform.watch']),
                self::item(__('Stakes overview (Filament)'), __('Table + today filter'), StakesOverview::getUrl(), __('read'), ['platform.data', 'platform.watch']),
                self::item(__('On-chain stakes list'), __('Blockchain stakes search'), DataBlockchainStakesPage::getUrl(), __('read'), ['platform.data', 'platform.watch']),
                self::item(__('Transactions (withdrawals)'), __('Withdrawal requests'), WithdrawalResource::getUrl(), __('list/edit'), ['platform.data', 'platform.watch']),
                self::item(__('Investments'), __('Laravel packages'), InvestmentResource::getUrl(), __('CRUD'), ['platform.data']),
                self::item(__('Ledger entries'), __('Income ledger rows'), LedgerEntryResource::getUrl(), __('CRUD'), ['platform.data']),
                self::item(__('Support & complaints'), __('Tickets'), SupportTicketResource::getUrl(), __('CRUD'), ['platform.data', 'platform.watch']),
            ]),
            self::section(__('Reports & settings'), [
                self::item(__('Company fund report'), __('Monthly finance channels'), CompanyFundReport::getUrl(), __('run report'), ['platform.data', 'platform.watch']),
                self::item(__('Income plan (read-only)'), __('Percentages / rules explain'), DataIncomeSettingsPage::getUrl(), __('read'), ['platform.data', 'platform.watch']),
                self::item(__('Income release (manual)'), __('Run ROI / leadership cron by hand'), DataIncomeJobsPage::getUrl(), __('Artisan jobs'), ['platform.data']),
                self::item(__('Member popup'), __('Site-wide modal'), DataMemberPopupPage::getUrl(), __('save'), ['platform.data']),
            ]),
        ];
    }

    /**
     * @return list<Item>
     */
    private static function multisigItems(): array
    {
        $hub = MultisigControlCenter::getUrl();
        $items = [
            self::item(__('Multisig Control Center'), __('Saari chain ops ka hub'), $hub, __('wallet 3/5'), ['platform.data']),
        ];
        foreach (MultisigAdminContext::hubPages() as $p) {
            if (($p['url'] ?? '') === $hub) {
                continue;
            }
            $items[] = self::item(
                (string) $p['title'],
                (string) $p['desc'],
                (string) $p['url'],
                __('Multisig + wallet'),
                ['platform.data'],
            );
        }

        return $items;
    }

    /**
     * @param  list<Item>  $items
     * @return array{title: string, items: list<Item>}
     */
    private static function section(string $title, array $items): array
    {
        $user = auth()->user();
        $visible = [];
        foreach ($items as $item) {
            if ($user === null) {
                continue;
            }
            if (! self::userHasAny($user, $item['perms'])) {
                continue;
            }
            $visible[] = $item;
        }

        return ['title' => $title, 'items' => $visible];
    }

    /**
     * @param  list<string>  $perms
     */
    private static function item(string $label, string $desc, ?string $url, string $power, array $perms): array
    {
        return [
            'label' => $label,
            'desc' => $desc,
            'url' => $url,
            'power' => $power,
            'perms' => $perms,
        ];
    }

    /**
     * @param  list<string>  $perms
     */
    private static function userHasAny(object $user, array $perms): bool
    {
        if (! method_exists($user, 'hasAccess')) {
            return false;
        }
        foreach ($perms as $perm) {
            if ($user->hasAccess($perm)) {
                return true;
            }
        }

        return false;
    }
}
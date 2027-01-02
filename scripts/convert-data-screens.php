<?php

declare(strict_types=1);

$gitRef = 'bde8bca4^';
$outDir = dirname(__DIR__).'/app/Filament/Pages/Data';

$map = [
    'BlockchainOverviewScreen.php' => ['class' => 'DataBlockchainOverviewPage', 'slug' => 'blockchain-overview', 'view' => 'orchid.blockchain-overview'],
    'ContractWatchScreen.php' => ['class' => 'DataContractWatchPage', 'slug' => 'contracts-watch', 'view' => 'orchid.contract-watch'],
    'IcoContractSettingsScreen.php' => ['class' => 'DataIcoContractPage', 'slug' => 'ico-contract', 'view' => 'orchid.ico-contract-setup'],
    'TreasurySettingsScreen.php' => ['class' => 'DataTreasuryPage', 'slug' => 'treasury', 'view' => 'filament.partials.treasury-settings'],
    'BlockchainStakesListScreen.php' => ['class' => 'DataBlockchainStakesPage', 'slug' => 'blockchain-stakes', 'view' => 'orchid.blockchain-stakes-summary'],
    'MultisigFundsScreen.php' => ['class' => 'DataMultisigFundsPage', 'slug' => 'multisig-funds', 'view' => 'orchid.multisig-funds'],
    'RaceFeeWalletsScreen.php' => ['class' => 'DataRaceFeeWalletsPage', 'slug' => 'race-fee-wallets', 'view' => 'orchid.race-fee-wallets'],
    'AdminDepositScreen.php' => ['class' => 'DataAdminDepositPage', 'slug' => 'admin-deposit', 'view' => 'filament.partials.admin-deposit'],
    'AdminStakesHubScreen.php' => ['class' => 'DataStakesHubPage', 'slug' => 'stakes-hub', 'view' => 'orchid.stakes-hub'],
    'AdminMemberWithdrawalScreen.php' => ['class' => 'DataMemberWithdrawalsPage', 'slug' => 'member-withdrawals', 'view' => 'filament.partials.member-withdrawals'],
    'AdminIncomeRaceSettleScreen.php' => ['class' => 'DataIncomeRaceSettlePage', 'slug' => 'income-race-settle', 'view' => 'orchid.income-race-settle'],
    'AdminRaceIncomeMinterScreen.php' => ['class' => 'DataIncomeMinterPage', 'slug' => 'income-minter-multisig', 'view' => 'orchid.race-income-minter'],
    'AdminStakeFeeExemptScreen.php' => ['class' => 'DataStakeFeeExemptPage', 'slug' => 'stake-fee-exempt-multisig', 'view' => 'orchid.stake-fee-exempt'],
    'IncomeSettingsScreen.php' => ['class' => 'DataIncomeSettingsPage', 'slug' => 'income-plan', 'view' => 'orchid.income-settings-explain'],
    'IncomeJobsScreen.php' => ['class' => 'DataIncomeJobsPage', 'slug' => 'income-jobs', 'view' => 'filament.partials.income-jobs'],
    'MemberPopupSettingsScreen.php' => ['class' => 'DataMemberPopupPage', 'slug' => 'member-popup', 'view' => 'filament.partials.member-popup'],
    'AdminChangeSponsorScreen.php' => ['class' => 'DataChangeSponsorPage', 'slug' => 'change-sponsor', 'view' => 'filament.partials.change-sponsor'],
    'TeamStructureListScreen.php' => ['class' => 'DataTeamStructurePage', 'slug' => 'team-structure', 'view' => 'filament.partials.team-structure'],
    'UserWalletListScreen.php' => ['class' => 'DataUserWalletsPage', 'slug' => 'user-wallets', 'view' => 'filament.partials.user-wallets'],
    'LendingUserListScreen.php' => ['class' => 'DataLendingUsersPage', 'slug' => 'lending-users', 'view' => 'filament.partials.lending-users'],
];

if (! is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

foreach ($map as $file => $meta) {
    $cmd = 'git show '.escapeshellarg($gitRef.':app/Orchid/Screens/Data/'.$file);
    $code = shell_exec($cmd);
    if (! is_string($code) || $code === '') {
        fwrite(STDERR, "missing {$file}\n");
        continue;
    }

    $code = preg_replace('/^\xEF\xBB\xBF/', '', $code);
    $classOld = pathinfo($file, PATHINFO_FILENAME);

    $code = preg_replace('/namespace App\\\\Orchid\\\\Screens\\\\Data;/', 'namespace App\\Filament\\Pages\\Data;', $code);
    $code = preg_replace('/use App\\\\Orchid\\\\Concerns\\\\[^;]+;\s*/', '', $code);
    $code = preg_replace('/use App\\\\Orchid\\\\Layouts\\\\[^;]+;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Screen\\\\Screen;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Support\\\\Facades\\\\Layout;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Screen\\\\Actions\\\\[^;]+;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Screen\\\\Fields\\\\[^;]+;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Screen\\\\Action;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Support\\\\Facades\\\\Toast;\s*/', "use Filament\\Notifications\\Notification;\n", $code);

    $code = preg_replace('/Toast::(warning|info|success|error)\(([^)]+)\);/', 'Notification::make()->title($2)->send();', $code);
    $code = preg_replace('/Toast::(warning|info|success|error)\(([^;]+)\);/', 'Notification::make()->title($2)->send();', $code);

    $code = preg_replace('/class '.$classOld.' extends Screen/', 'class '.$meta['class'].' extends DataBridgePage', $code);
    $code = preg_replace('/\s+use RequiresPlatformDataPermission;\s*/', "\n", $code);
    $code = preg_replace('/\s+use HasAdminListSearch;\s*/', "\n", $code);

    $code = preg_replace('/public function query\([^)]*\): iterable/', 'protected function pageData(): array', $code);
    $code = preg_replace('/public function query\(\): iterable/', 'protected function pageData(): array', $code);

    $code = preg_replace('/\s+public function name\(\): \?string[\s\S]*?public function layout\(\): iterable[\s\S]*?\];\s*\}/', '', $code);
    $code = preg_replace('/\s+public function name\(\): \?string[\s\S]*?public function commandBar\(\): iterable[\s\S]*?public function layout\(\): iterable[\s\S]*?\];\s*\}/', '', $code);
    $code = preg_replace('/\s+public function commandBar\(\): iterable[\s\S]*?public function layout\(\): iterable[\s\S]*?\];\s*\}/', '', $code);

    $code = preg_replace("/'back_route' => 'platform\\.data\\.[^']+',/", '', $code);
    $code = preg_replace('/route\(\'platform\.data\.[^\']+\'\)/', '\\App\\Filament\\Pages\\AdminAllTools::getUrl()', $code);

    $insert = "\n    protected static ?string \$slug = '{$meta['slug']}';\n\n    protected function orchidView(): string\n    {\n        return '{$meta['view']}';\n    }\n";
    $code = preg_replace('/(class '.$meta['class'].' extends DataBridgePage\s*\{)/', '$1'.$insert, $code);

    file_put_contents($outDir.'/'.$meta['class'].'.php', $code);
    echo "wrote {$meta['class']}\n";
}

echo "done\n";
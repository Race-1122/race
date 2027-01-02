<?php

declare(strict_types=1);

$map = [
    'AdminMultisigPauseScreen.php' => ['class' => 'MultisigPausePage', 'slug' => 'multisig-pause', 'view' => 'orchid.multisig-ops-page'],
    'AdminMultisigWithdrawFundsScreen.php' => ['class' => 'MultisigWithdrawFundsPage', 'slug' => 'multisig-withdraw-funds', 'view' => 'orchid.multisig-funds'],
    'AdminMultisigLiquidityScreen.php' => ['class' => 'MultisigLiquidityPage', 'slug' => 'multisig-liquidity', 'view' => 'orchid.multisig-ops-page'],
    'AdminMultisigSetPriceScreen.php' => ['class' => 'MultisigSetPricePage', 'slug' => 'multisig-set-price', 'view' => 'orchid.multisig-ops-page'],
    'AdminMultisigTokenOpsScreen.php' => ['class' => 'MultisigTokenOpsPage', 'slug' => 'multisig-token-ops', 'view' => 'orchid.multisig-ops-page'],
    'AdminMultisigSwapOpsScreen.php' => ['class' => 'MultisigSwapOpsPage', 'slug' => 'multisig-swap-ops', 'view' => 'orchid.multisig-ops-page'],
    'AdminMultisigIncomeOpsScreen.php' => ['class' => 'MultisigIncomeOpsPage', 'slug' => 'multisig-income-ops', 'view' => 'orchid.multisig-ops-page'],
    'AdminV3GoLiveMultisigScreen.php' => ['class' => 'MultisigV3GoLivePage', 'slug' => 'multisig-v3-golive', 'view' => 'orchid.v3-golive-multisig'],
    'AdminAddLiquidityScreen.php' => ['class' => 'AddLiquidityPage', 'slug' => 'add-liquidity', 'view' => 'orchid.admin-add-liquidity'],
    'AdminMultisigBuyDistributionScreen.php' => ['class' => 'MultisigBuyDistributionPage', 'slug' => 'multisig-buy-distribution', 'view' => 'orchid.multisig-buy-distribution-form'],
];

$srcDir = dirname(__DIR__).'/app/Filament/Pages/Multisig/_import';
$outDir = dirname(__DIR__).'/app/Filament/Pages/Multisig';

foreach ($map as $file => $meta) {
    $src = $srcDir.'/'.$file;
    $code = file_get_contents($src);
    $code = preg_replace('/^\xEF\xBB\xBF/', '', $code);
    $code = preg_replace('/namespace App\\\\Orchid\\\\Screens\\\\Data;/', 'namespace App\\Filament\\Pages\\Multisig;', $code);
    $code = preg_replace('/use App\\\\Orchid\\\\Concerns\\\\ProvidesMultisigAdminContext;\s*/', '', $code);
    $code = preg_replace('/use App\\\\Orchid\\\\Concerns\\\\RequiresPlatformDataPermission;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Screen\\\\Screen;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Support\\\\Facades\\\\Layout;\s*/', '', $code);
    $code = preg_replace('/use Orchid\\\\Support\\\\Facades\\\\Toast;\s*/', "use Filament\\Notifications\\Notification;\n", $code);
    $code = preg_replace('/Toast::(warning|info|success|error)\(([^)]+)\);/', 'Notification::make()->title($2)->send();', $code);

    $classOld = pathinfo($file, PATHINFO_FILENAME);
    $code = preg_replace('/class '.$classOld.' extends Screen/', 'class '.$meta['class'].' extends MultisigToolPage', $code);
    $code = preg_replace('/\s+use RequiresPlatformDataPermission;\s*/', "\n", $code);
    $code = preg_replace('/\s+use ProvidesMultisigAdminContext;\s*/', "\n", $code);

    $code = preg_replace('/public function query\(\): iterable/', 'protected function pageData(): array', $code);
    $code = preg_replace("/'back_route' => 'platform\\.data\\.multisig-hub',/", "'back_url' => \\App\\Filament\\Pages\\MultisigControlCenter::getUrl(),", $code);

    $code = preg_replace('/\s+public function name\(\): \?string[\s\S]*?public function layout\(\): iterable[\s\S]*?\];\s*\}/', '', $code);

    $insert = "\n    protected static ?string \$slug = '{$meta['slug']}';\n\n    protected function orchidView(): string\n    {\n        return '{$meta['view']}';\n    }\n";
    $code = preg_replace('/(class '.$meta['class'].' extends MultisigToolPage\s*\{)/', '$1'.$insert, $code);

    file_put_contents($outDir.'/'.$meta['class'].'.php', $code);
}
echo "done\n";
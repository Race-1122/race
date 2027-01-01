<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\BlockchainEngineStake;
use App\Models\User;
use App\Services\Income\VirtualIncomeStakeCompoundService;
use App\Services\Blockchain\OnChainIncomeReadService;
use App\Services\Income\VirtualIncomeWalletService;
use App\Services\Income\WalletBalanceService;
use Illuminate\Support\Facades\Schema;

$rc = $argv[1] ?? 'RC1019';
$user = User::query()
    ->where('member_number', $rc)
    ->orWhere('member_number', ltrim($rc, 'RC'))
    ->first();

if (! $user) {
    echo "User {$rc} not found\n";
    exit(1);
}

$compound = app(VirtualIncomeStakeCompoundService::class);

$avail = $compound->totalCompoundableUsd($user);
$virt = $compound->availableUsd($user);
$raceUsd = $compound->availableUsdFromRaceCoins($user);
$stake = $compound->bestActiveStake($user);
$can = bccomp($avail, '0.01', 4) >= 0 && $stake !== null;

echo "Member: {$user->member_number} (id {$user->id})\n";
echo 'Wallet: '.($user->wallet_address ?: '—')."\n";
echo 'ID activated: '.($user->id_activated_at ? 'yes' : 'no')."\n";
$buckets = app(WalletBalanceService::class)->incomeBuckets($user);
$ledger = app(VirtualIncomeWalletService::class);
$onChain = app(OnChainIncomeReadService::class);
$onBal = $onChain->balanceForUser($user);
echo "Compoundable total: \${$avail} (virtual \${$virt} + RACE≈\${$raceUsd})\n";
echo "Income wallet total: \${$buckets['total_usd']} (daily {$buckets['daily_claim_usd']} / other {$buckets['other_usd']})\n";
echo 'On-chain vault authoritative: '.($onChain->isAuthoritative() ? 'yes' : 'no')."\n";
echo 'On-chain indexed balance: '.($onBal === null ? '(no row — ledger fallback)' : '$'.$onBal)."\n";
echo 'Ledger sum (IWT): $'.$ledger->sumBalance((int) $user->id)."\n";
if (Schema::hasTable('on_chain_income_balances')) {
    $w = strtolower(trim((string) $user->wallet_address));
    $row = \Illuminate\Support\Facades\DB::table('on_chain_income_balances')->where('wallet_address', $w)->first();
    echo 'on_chain_income_balances row: '.($row ? 'yes balance='.$row->balance_amount : 'MISSING')."\n";
}
echo 'Can compound (UI): '.($can ? 'YES' : 'NO')."\n";
echo 'Target stake: '.json_encode($stake, JSON_PRETTY_PRINT)."\n\n";
echo "Engine stakes:\n";
foreach (BlockchainEngineStake::query()->where('user_id', $user->id)->orderBy('stake_index')->get() as $s) {
    echo sprintf(
        "  #%d lock=%ds withdrawn=%s status=%s src=%s principal=%s\n",
        (int) $s->stake_index,
        (int) $s->lock_seconds,
        $s->withdrawn ? '1' : '0',
        (string) $s->status,
        (string) $s->principal_usdt,
        (string) $s->source_type,
    );
}
$routes = @(
'/xyz','/xyz/add-liquidity','/xyz/admin-all-tools','/xyz/admin-deposit','/xyz/blockchain-overview',
'/xyz/blockchain-stakes','/xyz/change-sponsor','/xyz/company-fund-report','/xyz/contracts-watch',
'/xyz/ico-contract','/xyz/income-jobs','/xyz/income-minter-multisig','/xyz/income-plan',
'/xyz/income-race-settle','/xyz/investments','/xyz/investments/create','/xyz/ledger-entries',
'/xyz/ledger-entries/create','/xyz/lending-users','/xyz/login','/xyz/member-popup',
'/xyz/member-withdrawals','/xyz/multisig-buy-distribution','/xyz/multisig-control-center',
'/xyz/multisig-funds','/xyz/multisig-income-ops','/xyz/multisig-liquidity','/xyz/multisig-pause',
'/xyz/multisig-set-price','/xyz/multisig-swap-ops','/xyz/multisig-token-ops','/xyz/multisig-v3-golive',
'/xyz/multisig-withdraw-funds','/xyz/race-coin-swaps','/xyz/race-coin-swaps/create',
'/xyz/race-fee-wallets','/xyz/stake-fee-exempt-multisig','/xyz/stakes-hub','/xyz/stakes-overview',
'/xyz/support-tickets','/xyz/support-tickets/create','/xyz/swap-transactions',
'/xyz/swap-transactions/create','/xyz/team-structure','/xyz/treasury','/xyz/user-full-data',
'/xyz/user-wallets','/xyz/users','/xyz/users/create','/xyz/watch-panel','/xyz/withdrawals',
'/xyz/withdrawals/create'
)
$root = Split-Path -Parent $PSScriptRoot
$out = Join-Path $PSScriptRoot '_probe-all-results.txt'
Remove-Item $out -ErrorAction SilentlyContinue
foreach ($p in $routes) {
  $proc = Start-Process -FilePath php -ArgumentList @("scripts/probe-one-admin-route.php", $p) -WorkingDirectory $root -PassThru -NoNewWindow -Wait
  Get-Content (Join-Path $root 'scripts\_probe-last.txt') -ErrorAction SilentlyContinue
}
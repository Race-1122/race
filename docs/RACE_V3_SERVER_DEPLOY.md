# RACE V3 — Git + Server deploy

## Admin

**Blockchain → V3 Go-Live Multisig**  
Har step: Submit → Confirm (3 wallets) → Execute.

## User app

`.env` pe V3 addresses already set (`RACE_TOKEN_CONTRACT`, `RACE_SWAP_CONTROLLER`, `RACE_INTERNAL_SWAP`, `RACE_INCOME_MODULE`, Multisig V3).  
Wallet connect pe naya RACE import prompt.

## Server deploy (after git pull)

```bash
cd /path/to/Rynexcapital   # apna app root

git pull origin feat/wallet-race-stake-mainnet

composer install --no-dev --optimize-autoloader
npm ci
npm run build

php artisan migrate --force
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan route:cache

# agar PHP-FPM / queue workers:
# sudo systemctl reload php8.2-fpm
# php artisan queue:restart
```

Hostinger pe agar `php` path alag ho: `php83` / `ea-php82` use karo.

## After Multisig wiring

1. Live check page pe green (module wired / poster / gateway)  
2. `RACE_INCOME_MINT_ON_WITHDRAW=true` (already if set)  
3. Admin se InternalSwap `addLiquidity` (RACE+USDT)  
4. Swap / withdraw test

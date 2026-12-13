# V3 .env — check / update on server

`.env` git me commit **nahi** hota (secrets). Addresses `.env.example` + `scripts/check-v3-env.sh` se sync karo.

## After git pull

```bash
cd /path/to/Rynexcapital   # apna app root

git pull origin feat/wallet-race-stake-mainnet

# Check addresses
bash scripts/check-v3-env.sh

# Missing / wrong ho to auto-fix (public addresses only)
bash scripts/check-v3-env.sh --apply

php artisan config:clear
php artisan config:cache
```

## Manual one-liners (agar script nahi chalega)

```bash
# Check
grep -E '^(RACE_TOKEN_CONTRACT|RACE_MULTISIG_CONTRACT|RACE_SWAP_CONTROLLER|RACE_INTERNAL_SWAP|RACE_INCOME_MODULE)=' .env

# Set / replace (Linux)
set_env() { k="$1"; v="$2"; grep -qE "^${k}=" .env && sed -i "s|^${k}=.*|${k}=${v}|" .env || echo "${k}=${v}" >> .env; }

set_env RACE_TOKEN_CONTRACT 0xd1ae6d32e57edc607dAE2C330952069c419bAe5E
set_env RACE_MULTISIG_CONTRACT 0xd656Aba082159dC68E15F6Dabc07A8184edc4A39
set_env RACE_SWAP_CONTROLLER 0x1cc4657c30D6ADCe1e0E9F73EC4C72e54578b57e
set_env RACE_INTERNAL_SWAP 0x56Abe9ba291DD2E433D5514032C935071B0dA818
set_env RACE_INCOME_MODULE 0x0bF6b1710B44422BAa098618e8258Cf094Bf8e5e

php artisan config:clear && php artisan config:cache
```

## Secrets (manual — never in git)

```bash
# Internal Swap auth (Controller authSigner private key)
# nano .env  →  RACE_SWAP_AUTH_PRIVATE_KEY=0x...

# Income mint poster (after Multisig setPoster)
# RACE_INCOME_MINT_ON_WITHDRAW=true
# RACE_INCOME_MINTER_ADDRESS=0x...
# RACE_INCOME_MINTER_PRIVATE_KEY=0x...
```

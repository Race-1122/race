#!/usr/bin/env bash
# Check + set V3 mainnet contract addresses in .env (no private keys).
# Usage (on server, from app root):
#   bash scripts/check-v3-env.sh          # check only
#   bash scripts/check-v3-env.sh --apply  # upsert missing/wrong values

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="${ENV_FILE:-$ROOT/.env}"

if [[ ! -f "$ENV_FILE" ]]; then
  echo "ERROR: .env not found at $ENV_FILE"
  exit 1
fi

apply=0
if [[ "${1:-}" == "--apply" ]]; then
  apply=1
fi

# key=expected_value
REQUIRED=(
  "RACE_TOKEN_CONTRACT=0xd1ae6d32e57edc607dAE2C330952069c419bAe5E"
  "RACE_MULTISIG_CONTRACT=0xd656Aba082159dC68E15F6Dabc07A8184edc4A39"
  "RACE_SWAP_CONTROLLER=0x3e21c49fCc333D32831316698Decc36b498C815b"
  "RACE_INTERNAL_SWAP=0x447C22f84a4D63De6d7c7a0dAC65D6DD2C746387"
  "RACE_INCOME_MODULE=0x0bF6b1710B44422BAa098618e8258Cf094Bf8e5e"
  "USDT_CONTRACT_BEP20=0x55d398326f99059ff775485246999027b3197955"
  "BSC_CHAIN_ID=56"
)

upsert() {
  local key="$1"
  local val="$2"
  if grep -qE "^${key}=" "$ENV_FILE"; then
    # portable sed (GNU/BusyBox)
    if sed --version >/dev/null 2>&1; then
      sed -i "s|^${key}=.*|${key}=${val}|" "$ENV_FILE"
    else
      sed -i '' "s|^${key}=.*|${key}=${val}|" "$ENV_FILE"
    fi
  else
    printf '\n%s=%s\n' "$key" "$val" >> "$ENV_FILE"
  fi
}

echo "=== V3 .env check: $ENV_FILE ==="
fail=0
for pair in "${REQUIRED[@]}"; do
  key="${pair%%=*}"
  want="${pair#*=}"
  got="$(grep -E "^${key}=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | tr -d '\r' || true)"
  if [[ "$got" == "$want" ]]; then
    echo "OK   $key=$got"
  else
    echo "MISS $key"
    echo "     have: ${got:-<missing>}"
    echo "     want: $want"
    fail=1
    if [[ "$apply" -eq 1 ]]; then
      upsert "$key" "$want"
      echo "     -> UPDATED"
    fi
  fi
done

echo
echo "=== secrets present? (values hidden) ==="
for key in RACE_SWAP_AUTH_PRIVATE_KEY RACE_INCOME_MINTER_PRIVATE_KEY RACE_INCOME_MINTER_ADDRESS; do
  if grep -qE "^${key}=.+" "$ENV_FILE"; then
    echo "SET  $key (non-empty)"
  else
    echo "EMPTY/MISSING $key  (set manually — never commit)"
  fi
done

if [[ "$fail" -eq 1 && "$apply" -eq 0 ]]; then
  echo
  echo "Fix with: bash scripts/check-v3-env.sh --apply"
  echo "Then: php artisan config:clear && php artisan config:cache"
  exit 2
fi

if [[ "$apply" -eq 1 ]]; then
  echo
  echo "Applied. Run: php artisan config:clear && php artisan config:cache"
fi

echo "DONE"

# RACE — Mainnet Deployment Steps (Operator Runbook)

**Chain:** BNB Smart Chain Mainnet — **Chain ID 56 only**  
**Do not run these steps until readiness blockers in `RACE_MAINNET_DEPLOYMENT_READINESS.md` are cleared and you give explicit approval.**

Agent/automation must **never**:

- Set `CONFIRM_MAINNET_DEPLOYMENT=YES`
- Modify production `contracts/.env`
- Reuse testnet private keys
- Print private keys / seed phrases
- Configure `RaceSwapGatewayDirect` as `tradeGateway`

---

## 0. Preconditions

- [ ] Live RaceCoin bytecode equals RaceCoinNext (or Multisig-approved migration) — **as of 2026-12-03 live `0x7603…` does NOT match**
- [ ] Testnet swap stack validated on chain **97** with evidence
- [ ] Fresh mainnet deployer wallet funded with BNB (dedicated; not testnet key)
- [ ] Multisig 3-of-5 signers available for 48h timelock ops
- [ ] Admin Fee Wallet address confirmed
- [ ] EIP-712 auth signer key secured in Laravel only (address on-chain)
- [ ] Follow `docs/RACE_GATEWAY_MULTISIG_SEQUENCE.md` including `setFeeExempt(controller, true)` before sells

---

## 1. Create mainnet env file

```bash
cd contracts
copy .env.mainnet.example .env.mainnet
```

Fill values. Leave `CONFIRM_MAINNET_DEPLOYMENT` **unset** until the moment you intentionally deploy.

### Required variables

| Variable | Meaning |
|----------|---------|
| `DEPLOY_ENV` | `mainnet` |
| `EXPECTED_CHAIN_ID` | `56` |
| `BSC_MAINNET_RPC` | Mainnet RPC URL |
| `MAINNET_DEPLOYER_PRIVATE_KEY` | Mainnet-only deployer key |
| `MAINNET_MULTISIG` | Existing 3-of-5 Multisig |
| `MAINNET_RACE_TOKEN` | Existing RaceCoinNext-compatible token |
| `MAINNET_USDT` | `0x55d398326f99059fF775485246999027B3197955` |
| `MAINNET_PANCAKE_ROUTER` | `0x10ED43C718714eb63d5aA57B78B54704E256024E` |
| `MAINNET_FEE_RECIPIENT` | Admin Fee Wallet (2% USDT) |
| `MAINNET_SWAP_AUTH_SIGNER` | Public address of Laravel signer |
| `MAINNET_INTERNAL_PRICE` | USDT per 1 RACE for internal vault |
| `ALLOW_NEW_RACE_TOKEN` | Must be `NO` |

Optional: `MAINNET_INTERNAL_SWAP` if vault already deployed; `BSCSCAN_API_KEY`.

---

## 2. Pre-flight (read-only)

```bash
cd contracts
npx hardhat compile
npx hardhat test
```

Manual RPC check (expect `0x38` = 56):

```bash
# Use your MAINNET RPC — expect chainId 56
curl -s -X POST $BSC_MAINNET_RPC -H "content-type: application/json" --data "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"eth_chainId\",\"params\":[]}"
```

Abort if chainId ≠ 56.

---

## 3. Deploy InternalSwap + Controller (explicit approval required)

1. Operator sets in `.env.mainnet` **manually**: `CONFIRM_MAINNET_DEPLOYMENT=YES`
2. Run:

```bash
cd contracts
npx hardhat run scripts/deploy-swap-stack-mainnet.js --network bsc
```

3. Script will:
   - Load **only** `.env.mainnet`
   - Probe RPC `eth_chainId == 56`
   - Abort if confirm flag missing / wrong chain / token ABI incompatible
   - Deploy `RaceInternalSwap` (unless address provided) + `RaceSwapController`
   - Write `deployments/mainnet/swap-stack-deployment-latest.json`
   - Print Multisig wiring calldata

4. Immediately clear or comment `CONFIRM_MAINNET_DEPLOYMENT` after the run.

**Deployment order**

1. Existing Multisig + RaceCoin (already live)
2. RaceInternalSwap `(admin, multisig, race, usdt, price)`
3. RaceSwapController `(multisig, race, usdt, internal, router, feeRecipient, authSigner)`
4. Multisig timelocked wiring (below)
5. Fund internal vault + sync reserves
6. Laravel/UI config
7. Verify script
8. Optional: set official pair on token + controller when Pancake listing ready

---

## 4. Multisig wiring (3-of-5, 48h timelock)

Submit via Multisig `submitTimelockedTransaction` (not emergency):

| Target | Function | Argument |
|--------|----------|----------|
| Race token | `setTradingController` | Controller address |
| Race token | `setTradeGateway` | **Controller only** (never GatewayDirect) |
| InternalSwap | `setExecutor` | Controller |
| InternalSwap | `setFeeRecipient` | Admin Fee Wallet |

Calldata is emitted in the deploy JSON (`multisigWiringCalldata`).

Also:

- Transfer enough RACE + USDT into InternalSwap
- Multisig `syncReservesFromBalances()` on InternalSwap
- Keep Controller `officialPair` **unset** until listing (Pancake path stays closed; Internal works)

Emergency runbook:

- EMERGENCY protected trading → Multisig `submitEmergencyPause(controller)` (calls Controller `pause()` → token MODE_EMERGENCY)
- Do **not** emergency-pause the token itself unless FULL_PAUSE is intended (`RaceCoin.pause()` = FULL_PAUSE)

---

## 5. Post-deploy verification

```bash
cd contracts
npx hardhat run scripts/verify-swap-stack-mainnet.js --network bsc
```

Must PASS including:

- `tradeGateway == controller`
- `tradingController == controller`
- `executor == controller`
- `BUY_FEE_BPS == 0`, `SELL_FEE_BPS == 200`
- Multisig ownership matches

Save `deployments/mainnet/swap-stack-verify-latest.json`.

---

## 6. BscScan verification

```bash
# Example — adjust constructor args from deployment JSON
npx hardhat verify --network bsc <INTERNAL_SWAP> <admin> <multisig> <race> <usdt> <priceWei>
npx hardhat verify --network bsc <CONTROLLER> <multisig> <race> <usdt> <internal> <router> <feeRecipient> <authSigner>
```

Use Etherscan API v2 / `BSCSCAN_API_KEY` as configured in Hardhat.

---

## 7. Laravel / React cutover

Set production app env (server-side only):

- `RACE_TOKEN_CONTRACT`
- `RACE_SWAP_CONTROLLER`
- `RACE_INTERNAL_SWAP` (if used)
- `USDT_CONTRACT_BEP20` / official USDT
- `PANCAKE_ROUTER`
- `RACE_SWAP_AUTH_PRIVATE_KEY` (signer matching on-chain `authSigner`)
- RPC mainnet URLs

Confirm UI:

- Swap requires Controller
- RPC failure disables BUY/SELL
- No direct-router path

---

## 8. Functional smoke (mainnet — after approval)

Minimal real-value tests with tiny amounts:

1. Internal BUY → user RACE increases; fee 0%
2. Internal SELL → user receives ~98% USDT; Admin receives ~2%
3. Direct transfer RACE → pair reverts `use gateway`
4. EMERGENCY pause controller → pair blocked; authorized internal still works
5. Recover NORMAL via Multisig `unpause` path

Record tx hashes in an ops log (not committed secrets).

---

## 9. Rollback / incident

- Pair sells already forced through gateway once set — clearing gateway is **not** available (`setTradeGateway` rejects zero). Changing gateway requires Multisig set to a new compliant Controller.
- FULL_PAUSE: Multisig `fullPause` on Controller / token pause path
- Compromised auth signer: Multisig `setAuthSigner` (bumps `authEpoch`)

---

## STOP

No Mainnet transaction should run until you explicitly approve after reading `RACE_MAINNET_DEPLOYMENT_READINESS.md`.

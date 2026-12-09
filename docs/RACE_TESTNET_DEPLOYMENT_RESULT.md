# RACE — BSC Testnet Deployment Result (Swap Stack)

**Date:** 2026-12-03  
**Target:** BNB Smart Chain **TESTNET only** (Chain ID **97**)  
**Mainnet:** **NOT used. NO production transactions. `contracts/.env` NOT modified.**

---

## Verdict: STOPPED — DEPLOYMENT NOT EXECUTED

Live `deploy-swap-stack-testnet.js` **did not deploy** any contracts.

**Reason:** required **testnet-only credentials file is missing**.

| Requirement | Status |
|-------------|--------|
| `contracts/.env.testnet` | **MISSING** |
| `TESTNET_DEPLOYER_PRIVATE_KEY` (testnet-only) | **MISSING** |
| `TESTNET_MULTISIG_SIGNER_1..5` | **MISSING** |
| `CONFIRM_TESTNET_DEPLOYMENT=YES` in `.env.testnet` | **MISSING** |
| Production `contracts/.env` | Present — **intentionally unused** |
| Chain ID 56 / Mainnet | **Not touched** |

---

## Pre-flight checks performed

### 1. Environment isolation
- Confirmed `contracts/.env.testnet` does **not** exist.
- Confirmed production `contracts/.env` exists and remains **untouched**.
- Hardhat `bscTestnet` network accounts now load **only** `TESTNET_DEPLOYER_PRIVATE_KEY` from `.env.testnet` (never production `DEPLOYER_PRIVATE_KEY`).
- Deploy script now calls `loadTestnetEnvOnly()` — refuses missing `.env.testnet`; clears `CONFIRM_MAINNET_DEPLOYMENT`; forces `EXPECTED_CHAIN_ID=97`.

### 2. RPC connectivity (no keys required)

| RPC | Result |
|-----|--------|
| `https://bsc-testnet.bnbchain.org` | **OK — chainId 97** |
| `https://data-seed-prebsc-1-s1.binance.org:8545` | **OK — chainId 97** |
| `https://data-seed-prebsc-2-s1.binance.org:8545` | **OK — chainId 97** |
| `https://bsc-testnet-rpc.publicnode.com` | **FAIL** (TLS certificate expired on this machine) |

### 3. Deployer wallet / tBNB
- **Cannot verify** — no testnet private key available without reading production secrets (forbidden).

### 4. Script dry abort
Command executed:

```text
npx hardhat run scripts/deploy-swap-stack-testnet.js --network bscTestnet
```

Expected/observed: abort because `.env.testnet` is missing (no contracts created).

---

## Contracts deployed this run

| Contract | Address | Tx hash |
|----------|---------|---------|
| RaceMultiSigV2 | — | — |
| RaceCoinNext | — | — |
| RaceInternalSwap | — | — |
| RaceSwapController | — | — |
| MockERC20 USDT (optional) | — | — |

**Bytecode / Multisig / Controller wiring / BUY 0% / SELL 2% / Emergency / FULL_PAUSE / EIP-712 / bot protection on chain 97:** **NOT RUN** (blocked on credentials).

Local Hardhat suite from prior session remains the only executed evidence (**347 passing**) — that is **not** a substitute for chain-97 deployment evidence.

---

## What you must provide (then re-run)

1. Create `contracts/.env.testnet` from the template:

```bash
cd contracts
copy .env.testnet.example .env.testnet
```

2. Fill **TESTNET-ONLY** values (never copy from production `.env`):

| Key | Required |
|-----|----------|
| `TESTNET_DEPLOYER_PRIVATE_KEY` | Yes — dedicated testnet wallet with **tBNB** |
| `TESTNET_MULTISIG_SIGNER_1` … `_5` | Yes — 5 distinct addresses |
| `CONFIRM_TESTNET_DEPLOYMENT=YES` | Yes |
| `DEPLOY_ENV=testnet` | Yes |
| `EXPECTED_CHAIN_ID=97` | Yes |
| `BSC_TESTNET_RPC` | Yes — use a working endpoint above |
| `TESTNET_PANCAKE_ROUTER` | Yes (default in example is Pancake testnet router) |
| `TESTNET_FEE_RECIPIENT` | Recommended |
| `TESTNET_SWAP_AUTH_SIGNER` | Recommended |
| `TESTNET_USDT_ADDRESS` | Optional (omit → deploy MockERC20) |

3. **Do not set** `CONFIRM_MAINNET_DEPLOYMENT`.  
4. Fund the testnet deployer with tBNB.  
5. Re-approve this agent to run:

```bash
cd contracts
npx hardhat run scripts/deploy-swap-stack-testnet.js --network bscTestnet
```

6. After deploy, Multisig (3-of-5 + 48h where required) must wire:
   - `setTradingController(controller)`
   - `setTradeGateway(controller)` — **never** GatewayDirect
   - `internal.setExecutor(controller)`
   - fund vault + `syncReservesFromBalances`
   - leave Controller `officialPair` unset until Pancake listing

---

## Files prepared this session

| File | Purpose |
|------|---------|
| `contracts/.env.testnet.example` | Template for testnet-only secrets |
| `contracts/scripts/lib/loadContractsEnv.js` | Added `loadTestnetEnvOnly()` |
| `contracts/hardhat.config.js` | `bscTestnet` accounts = testnet key only |
| `contracts/scripts/deploy-swap-stack-testnet.js` | Loads only `.env.testnet`; RPC chainId probe |
| `docs/RACE_TESTNET_DEPLOYMENT_RESULT.md` | This report |

---

## Final status

| Gate | Status |
|------|--------|
| Chain 97 RPC reachable | **YES** (multiple endpoints) |
| Testnet credentials ready | **NO** |
| Contracts deployed on 97 | **NO** |
| Mainnet | **NOT TOUCHED** |
| Next action | Provide `.env.testnet` + tBNB, then explicit approval to deploy |

**STOP.** Awaiting testnet-only credentials before any on-chain deployment.

# RACE — Mainnet Deployment Readiness

**Date:** 2026-12-03 (blocker-resolution pass)  
**Scope:** Resolve NOT READY blockers **without** Mainnet deploy/txs  
**Mainnet transactions:** **NONE**  
**Production `contracts/.env`:** **NOT modified**  
**`CONFIRM_MAINNET_DEPLOYMENT`:** **NOT set by agent**

---

## Final verdict

# NOT READY FOR MAINNET DEPLOYMENT

Code hardening and local evidence advanced, but **mandatory blockers remain** (live token ≠ RaceCoinNext; no chain-97 deploy evidence; Mainnet env pack incomplete).

---

## 1. Live token bytecode verification (evidence)

| Item | Value |
|------|--------|
| Address | `0xd1ae6d32e57edc607dAE2C330952069c419bAe5E` (BSC 56, V3) |
| RPC | `https://bsc-dataseed.binance.org` (`eth_getCode` / `eth_call`) |
| Live runtime bytecode length | **11,222** hex chars (~5.6 KB) |
| Local `RaceCoinNext` deployedBytecode | **46,820** hex chars |
| Exact / core match | **FALSE / FALSE** |
| Live `name` / `symbol` | Race Coin / RACE |
| Live `MAX_SUPPLY` | **150,000,000** RACE (matches lock) |
| Live `totalSupply` | **1,000,000** |
| Live `owner` | `0x46ac99282929bb95b4362aa06cbbadecec3d2e4b` (Multisig) |
| Selectors `tradeGateway` / `tradingMode` / `setTradeGateway` / `attributeSell` / `tradeRestrictUntil` | **ABSENT** in live bytecode |
| `eth_call tradeGateway()` / `tradingMode()` | **execution reverted** |

**Compiler (local RaceCoinNext artifact target — not proven on live):** solc **0.8.22**, optimizer **enabled runs=200**, **viaIR=true** (`hardhat.config.js`). Live contract constructor args / solc settings **not** recoverable from bytecode alone without verified source match.

### Migration verdict

**Redeployment / token migration is necessary** before Controller gateway, EMERGENCY/FULL_PAUSE modes, temp-restrict, or fee-enforced sells can work on the existing address.  
**Live V3 RaceCoin** is `0xd1ae6d32e57edc607dAE2C330952069c419bAe5E`.

---

## 2. BSC Testnet (chain 97) validation

| Check | Status |
|-------|--------|
| `contracts/.env.testnet` present | **NO** |
| Explicit Testnet deploy approval + keys | **NOT provided this session** |
| Swap stack deployed on 97 | **NOT DONE** |
| BUY 0% / SELL 2% / vault / pause / EIP-712 / bots on-chain | **NO tx hashes** |

**Block reason:** No isolated Testnet env/credentials; rules forbid using production `.env` or Mainnet keys.  
Hardhat-local coverage of the same behaviors: **PASS** (suite below).

---

## 3. Gateway configuration (resolved in source)

| Control | Status | Evidence |
|---------|--------|----------|
| Direct Pair/Router SELL blocked when gateway set | **OK** | Hardhat: `RACE: use gateway` |
| Unset gateway cannot silently bypass fee | **OK (code)** | `RACE: gateway unset` when `officialPair` set |
| Wrong gateway overwrite | Multisig `setTradeGateway(controller)` | See `docs/RACE_GATEWAY_MULTISIG_SEQUENCE.md` |
| Mainnet Multisig wiring executed | **NO** | Forbidden this pass |

---

## 4. IncomeVault ownership (plan only)

- Reviewed Ownable2Step admin surface; push-fund `depositLiquidity`.
- Plan: `docs/RACE_INCOME_VAULT_OWNERSHIP_PLAN.md`
- **No Mainnet `transferOwnership` / `acceptOwnership` executed.**

---

## 5. Slither High (original 8) — remediated

| ID | Detector | Location | Post-remediation |
|----|----------|----------|------------------|
| H1–H2 | `arbitrary-send-erc20` | IncomeVault credit/migrate | **Cleared** (push liquidity) |
| H3–H4 | `reentrancy-balance` | Controller buy/sell Pancake | **Cleared** (return amounts / exact pull) |
| H5–H8 | `reentrancy-balance` | GatewayDirect / USDTGateway | **Cleared** (same pattern) |

Full write-up: `docs/RACE_SLITHER_HIGH_REMEDIATION.md`  
**Re-run:** 0 High / 0 Critical (243 findings total; Medium+ residual).

---

## 6. Checks this pass

| Check | Result |
|-------|--------|
| `npx hardhat compile` | **PASS** |
| `npx hardhat test` (full) | **PASS — 350 passing** |
| PHPUnit `SwapTradeAuth` | **PASS — 4/4** |
| Slither High re-run | **0 High** |
| Live bytecode compare (read-only RPC) | **Executed — mismatch** |
| Chain-97 deploy | **BLOCKED** (no `.env.testnet`) |
| Mainnet deploy / txs | **NONE** |
| Production `.env` edited | **NO** |

---

## 7. Remaining mandatory blockers

1. **Live token is not RaceCoinNext** — Multisig-approved migration/redeploy required.  
2. **No chain-97 swap-stack evidence** (addresses + tx hashes).  
3. Operator `.env.mainnet` + explicit Mainnet approval still required after (1)(2).  
4. Post-migration Multisig gateway sequence not executed on 56.

---

## STOP

**Current verdict: NOT READY FOR MAINNET DEPLOYMENT.**

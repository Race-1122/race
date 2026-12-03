# RaceSwapController — Security Hardening Report

**Date:** 2026-12-03  
**Scope:** Six identified weaknesses only (no full-repo audit, no deploy, no tokenomics change).  
**Production status:** **NOT production-ready.** Tests passing ≠ production approval. No contracts were deployed.

---

## 1. Exact files modified

| File | Role |
|------|------|
| `contracts/src/RaceCoin.sol` | NORMAL-mode sell → `tradeGateway` enforcement (`RACE: use gateway`) — already present / retained |
| `contracts/src/RaceSwapController.sol` | EIP-712 `authEpoch` in digest + signer rotation bump (retained) |
| `contracts/src/RaceInternalSwap.sol` | Anti-bot hard-revert documentation (behaviour already `require(!_lockAndRejectBot)`) |
| `contracts/scripts/sign-swap-auth.js` | Signs with `authEpoch` (retained) |
| `app/Services/Blockchain/SwapTradeAuthService.php` | Fail-closed trading mode + `authEpoch` RPC reads |
| `app/Http/Controllers/SwapController.php` | Passes `trading_mode_state` (not assumed NORMAL) |
| `resources/js/Pages/Swap.jsx` | Removes legacy direct-router fallback; disables UI on RPC/mode failure |
| `resources/js/lib/web3RaceSwapController.js` | `modeLabel` never defaults unavailable → NORMAL |
| `contracts/test/RaceSwapController.test.js` | Hardening coverage (bypass, signer, bot, modes) |
| `tests/Unit/SwapTradeAuthServiceTest.php` | **New** RPC fail-closed unit tests |
| `docs/RACE_SWAP_CONTROLLER_SECURITY_HARDENING_REPORT.md` | This report |

---

## 2. Vulnerabilities identified

| # | Issue | Severity (pre-fix) | Root cause |
|---|--------|---------------------|------------|
| 1 | Direct Pancake Pair / Router SELL bypass | **High** | When `tradeGateway` unset/unused, user→pair transfer skips Controller 2% USDT fee |
| 2 | EIP-712 signer rotation / replay | **High** | Old signer digests could remain valid without epoch binding |
| 3 | InternalSwap anti-bot soft success | **High** | Historical soft-fail returned 0 and looked “successful” to callers |
| 4 | Frontend legacy Router fallback | **High** | UI swapped via Pancake Router when Controller missing → fee bypass |
| 5 | RPC failure → assume NORMAL | **High** | Laravel/UI treated failed `tradingMode` reads as NORMAL and kept BUY/SELL open |
| 6 | Missing regression coverage | **Medium** | Bypass / rotation / bot / RPC paths under-tested |

---

## 3. Exact fixes implemented

### 1 — Direct Pair / Router fee bypass
- Token `_guardMarketTrade`: if `tradeGateway != 0` and NORMAL sell to `officialPair`, non-gateway / non-multisig senders revert `RACE: use gateway`.
- Gateway sells must be attributed (`attributeSell`); Multisig LP moves still allowed.
- **BUY remains 0%** (pair buys are not fee-routed through gateway for USDT fee).
- **SELL remains 2% USDT** on Controller Pancake + Internal paths.

### 2 — EIP-712 signer security
- `SwapAuthorization` includes `authEpoch`.
- Domain uses `name`, `version`, `chainId`, `verifyingContract`.
- Nonce consumed per user; deadline checked; bad signer reverts `RSC: bad auth`.
- `setAuthSigner` increments `authEpoch` so pre-rotation signatures die.
- Laravel signer reads live `authEpoch` before signing.

### 3 — InternalSwap anti-bot
- Buy/sell paths: `require(!_lockAndRejectBot(user), "RaceInternalSwap: bot")`.
- Zero-pull / slippage / insolvency also hard-revert; Controller requires `raceOut/usdtOut > 0`.
- No soft “success with 0 out” on bot hits.

### 4 — Frontend fail-closed
- Removed `buyRaceWithUsdt` / `sellRaceForUsdt` legacy path from `Swap.jsx`.
- Swap requires configured `swap_controller`; clear error if missing.
- BUY/SELL disabled when mode status ≠ `ok` or FULL_PAUSE.

### 5 — RPC failure
- `readTradingModeState()` returns `{ mode: null, status: 'unavailable'|'unconfigured'|'ok' }`.
- Never maps RPC failure → NORMAL.
- Authorize endpoint refuses when mode unavailable.
- UI disables trading until mode confirmed.

### 6 — Testing
- Hardhat + PHP unit tests added (see §4). Slither run (see §6).

---

## 4. New / expanded tests

**Hardhat `RaceSwapController` (10 tests):**
- Fee invariants (internal + pancake)
- Direct Pair sell bypass blocked
- Direct Router sell bypass blocked
- EMERGENCY pair/pancake block + authorized internal
- Replay + expired auth
- Wrong verifyingContract / compromised signer / `authEpoch` rotation
- Anti-bot hard revert with unchanged balances
- Zero amount / zero minOut rejects
- FULL_PAUSE stops internal + pancake

**PHPUnit `SwapTradeAuthServiceTest` (4 tests):**
- RPC error → `unavailable`, mode null
- Empty RPC URL → `unavailable`
- Successful RPC → mode intact
- Empty token → `unconfigured` (not NORMAL)

---

## 5. Full test results

| Suite | Result |
|-------|--------|
| Hardhat full suite | **342 passing** |
| RaceSwapController | **10/10 passing** |
| PHPUnit `SwapTradeAuthServiceTest` | **4/4 passing** |
| Solidity compile | **successful** (after `hardhat clean` + compile) |
| Production deploy | **NOT performed** |

---

## 6. Security tools

| Tool | Status |
|------|--------|
| Slither 0.11.6 | **Ran** on Hardhat project after clean compile. **105 contracts, 239 detector hits** (mostly informational / repo-wide). |
| Mythril | **Not available** on PATH |
| solhint | **Not available** on PATH |

**Slither notes relevant to Controller (not claimed fixed by this pass):**
- `reentrancy-balance` on `buyPancake` / `sellPancake` — functions use `nonReentrant`; findings are balance-check-around-router-call style alerts.
- `reentrancy-benign` / `reentrancy-events` on Multisig-only `pause` / `unpause` / `fullPause`.
- Timestamp deadline comparisons (expected for swap deadlines).
- No claim that Slither proves production safety.

---

## 7. Remaining vulnerabilities / residual risk

1. **`tradeGateway == address(0)`** — fee bypass returns. Ops must Multisig-set gateway to Controller before claiming 2% enforcement.
2. **Live token without RaceCoinNext gateway hooks** — older bytecode cannot enforce `use gateway`; requires token migration/redeploy of the trading token implementation.
3. **RaceSwapGatewayDirect** still has a different fee model; must not be set as production `tradeGateway` if 0%/2% Controller policy is authoritative.
4. **Off-chain auth signer key** — compromise until rotation; epoch rotation mitigates old digests but Laravel key custody remains a trust surface.
5. **Pancake BUY without Controller** still possible on-chain when mode is NORMAL (0% fee policy). Website UI blocks it; raw RPC/wallets can still buy via pair/router.
6. **Slither reentrancy-balance** on router swaps — mitigated by `nonReentrant`, but not redesigned CEI; residual review item.
7. **No production deployment / fork verification** against live Pancake pairs.

---

## 8. Token redeployment required?

| Component | Redeploy needed? |
|-----------|------------------|
| Locked tokenomics (150M / ICO 600k / expense 30M) | **No change** |
| `RaceSwapController` | **Yes** for first production use (not deployed) |
| `RaceInternalSwap` | **Yes** if bot hard-revert not already on live vault |
| Race token (`RaceCoinNext`) | **Yes if** live token lacks `tradeGateway` sell guard / trading modes; **No** if already RaceCoinNext with Multisig `setTradeGateway(controller)` |
| Multisig | **No** |

---

## 9. Migration risks

1. Setting `tradeGateway` on a live token **immediately blocks** open Pair/Router sells — liquidity providers and bots that sold directly will break until they use Controller.
2. Switching UI to Controller-only without a deployed `swap_controller` address **disables** website swaps (fail closed by design).
3. Signer rotation bumps `authEpoch` — in-flight user authorizations fail until re-issued.
4. EMERGENCY / FULL_PAUSE ops must be Multisig-tested on staging before mainnet.
5. Do not point `tradeGateway` at RaceSwapGatewayDirect if 2% USDT sell is mandatory.

---

## STOP

Hardening implementation + tests complete.  
**Awaiting explicit approval** before any deploy or production transaction.

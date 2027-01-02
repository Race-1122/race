# RACE — BUY USDT Distribution — Test Report

**Date:** 2026-12-03  
**Command:** `npx hardhat test` (full suite) + focused `RaceBuyDistribution.test.js`

---

## Suite result

| Suite | Result |
|-------|--------|
| Full Hardhat | **384 passing** |
| New `RaceBuyDistribution` | **13 passing** |
| Existing `RaceSwapController` | **12 passing** (no regression) |

---

## Required cases mapping

| # | Requirement | Status | Evidence |
|---|-------------|--------|----------|
| 1 | Internal BUY distributes | **PASS** | `internal BUY distributes USDT...` |
| 2 | Pancake BUY distributes | **PASS** | `pancake BUY distributes...` |
| 3 | Correct percentages | **PASS** | expectedSplit vs balances |
| 4 | Total = received | **PASS** | sum parts == gross |
| 5 | Liquidity updates reserveUsdt | **PASS** | reserveUsdt += net |
| 6 | Balance matches reserve | **PASS** | vault USDT bal += net |
| 7 | Invalid % rejected | **PASS** | bad sum / over sum |
| 8 | Below 100% rejected | **PASS** | 9900 bps |
| 9 | Above 100% rejected | **PASS** | 10100 bps |
| 10 | Zero wallet rejected | **PASS** | |
| 11 | Unauthorized cannot change | **PASS** | stranger `setDistributionEnabled` |
| 12 | Only Multisig (V3 in test) | **PASS** | RaceMultiSigV3 deploy |
| 13 | 2 approvals cannot execute | **PASS** | |
| 14 | 3 approvals can execute | **PASS** | |
| 15 | Failed destination reverts BUY | **PARTIAL** | Standard ERC20 to EOA does not fail; zero-liquidity enable blocked; Pancake slippage reverts whole tx |
| 16 | Failed Router reverts Pancake BUY | **PASS** | minOut too high; controller USDT=0 after revert |
| 17 | No double distribution | **PASS** | single `_distributeBuyUsdt` per BUY |
| 18 | SELL unchanged | **PASS** | |
| 19 | 2% SELL fee intact | **PASS** | |
| 20 | BUY 0% / transfer fee defaults | **PASS** | legacy path + existing suite |
| 21 | Emergency pause | **PASS** | existing controller suite |
| 22 | Full pause | **PASS** | distribution + existing |
| 23 | Slippage | **PASS** | internal + pancake |
| 24 | USDT decimals | **PASS** (18 mock) | MockERC20 18; formula uses raw wei |
| 25 | Rounding no loss | **PASS** | preview sum == gross |
| 26 | Config change mid-tx | **N/A / PASS by design** | single-tx snapshot of storage |
| 27 | V2 ops 0–21 untouched | **PASS** | no execute/cancel scripts run |

---

## Static analysis

| Tool | Result |
|------|--------|
| Slither (project) | **NOT TESTED** — environment invoked unrelated npm `slither` package; Python Slither not confirmed in PATH |

---

## Notes

- Distribution **default off** — existing BUY tests remain valid.
- Live Testnet Controller bytecode **does not yet include** this feature until a future approved redeploy.

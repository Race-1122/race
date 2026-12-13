# Slither High Findings — Individual Review & Remediation

**Re-run:** 2026-12-03 — `slither . --filter-paths node_modules|mocks|test --exclude-dependencies`  
**Result:** **0 Critical, 0 High** (243 total detectors; Medium/Low/Info remain)  
**Artifact:** `docs/_slither_blocker_resolution.json`

Original prioritized High set was **8** (2× `arbitrary-send-erc20` + 6× `reentrancy-balance`).

---

## H1 — `arbitrary-send-erc20` / `creditIncome`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceIncomeVault.sol` |
| Function | `creditIncome` |
| Root cause | `safeTransferFrom(incomeLiquidityPool, …)` — `from` ≠ `msg.sender`; owner-settable pool looked like arbitrary pull |
| Impact | Compromised owner / wrong pool + prior allowance could drain USDT from approved addresses |
| Remediation | Push-fund: `depositLiquidity` (`from == msg.sender`, pool-only); credits consume `pendingLiquidity` |
| Post-status | **Cleared** on re-run |

## H2 — `arbitrary-send-erc20` / `migrateIncome`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceIncomeVault.sol` |
| Function | `migrateIncome` |
| Root cause | Same as H1 |
| Impact | Same as H1 on migration path |
| Remediation | Same pending-liquidity consume path |
| Post-status | **Cleared** on re-run |

## H3 — `reentrancy-balance` / `RaceSwapController.buyPancake`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceSwapController.sol` |
| Function | `buyPancake` |
| Root cause | `balanceOf` before router call, delta after (FoT-style) |
| Impact | Detector flags stale balance; function already `nonReentrant` |
| Remediation | `router.swapExactTokensForTokens` return `amounts[]` (no pre/post balance) |
| Post-status | **Cleared** on re-run |

## H4 — `reentrancy-balance` / `RaceSwapController.sellPancake`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceSwapController.sol` |
| Function | `sellPancake` |
| Root cause | Pre/post `balanceOf` for RACE received + USDT out around external calls |
| Impact | Same class; `nonReentrant` present |
| Remediation | Exact `raceAmount` pull (requires `feeExempt` Controller) + returning swap amounts |
| Post-status | **Cleared** on re-run |

## H5 — `reentrancy-balance` / `RaceSwapGatewayDirect.buy`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceSwapGatewayDirect.sol` |
| Function | `buy` |
| Root cause | Balance delta around router |
| Impact | Non-production fee product; still remediated |
| Remediation | Returning `swapExactTokensForTokens` |
| Post-status | **Cleared** on re-run |

## H6 — `reentrancy-balance` / `RaceSwapGatewayDirect.sell`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceSwapGatewayDirect.sol` |
| Function | `sell` |
| Root cause | Balance delta + `attributeSell` / router |
| Impact | Non-production; remediated for detector hygiene |
| Remediation | Exact pull + returning swap amounts; gateway `feeExempt` ops rule |
| Post-status | **Cleared** on re-run |

## H7 — `reentrancy-balance` / `RaceUSDTGateway.buy`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceUSDTGateway.sol` |
| Function | `buy` |
| Root cause | Balance delta around router |
| Impact | Non-production 1% gateway |
| Remediation | Returning swap amounts |
| Post-status | **Cleared** on re-run |

## H8 — `reentrancy-balance` / `RaceUSDTGateway.sell`

| Field | Detail |
|-------|--------|
| File | `contracts/src/RaceUSDTGateway.sol` |
| Function | `sell` |
| Root cause | Balance delta + external calls |
| Impact | Non-production |
| Remediation | Exact pull + returning swap amounts |
| Post-status | **Cleared** on re-run |

---

## Evidence notes

- Findings were **not** dismissed as false positives without code change.
- Residual: Medium+ detectors remain; `nonReentrant` still required on swap entrypoints.
- Ops invariant: production `tradeGateway` / Controller **must** be `feeExempt` on RaceCoinNext.

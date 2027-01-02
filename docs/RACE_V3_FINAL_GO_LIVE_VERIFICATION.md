# RACE V3 — Final Testnet Go-Live Verification

**Date:** 2026-12-03  
**Mode:** Local Hardhat + read-only chain checks  
**Broadcast / deploy / liquidity / ownership on Testnet:** **NONE**  
**DRY_RUN=0:** **NOT used**  
**Mainnet:** **NONE**  
**V2 ops 0–21:** **untouched** (read-only: 22 ops, executed=0)

---

## Verdict

**READY FOR TESTNET DEPLOYMENT REVIEW** — gaps from prior audit closed in local automation.

STOP — live deploy still requires your **explicit** approval.

---

## 1. New automated test — IncomeVault Ownable2Step handoff

| | |
|--|--|
| **File** | [`contracts/test/RaceV3GoLiveHandoff.test.js`](../contracts/test/RaceV3GoLiveHandoff.test.js) |
| **Case** | `1. IncomeVault Ownable2Step: V3 acceptOwnership → owner=V3, pendingOwner=0` |
| **Flow** | Deployer `transferOwnership(V3)` → pending=V3 → **2/5 cannot execute** → 3rd confirm → `acceptOwnership` via V3 |
| **Assert** | `owner() == V3`, `pendingOwner() == address(0)`, deployer `pause()` reverts `OwnableUnauthorizedAccount` |
| **Result** | **PASS** |

Also verifies item 2: V3 three approvals then immediate `acceptOwnership` (TIMELOCK=0, no `time.increaseTo`).

---

## 2–4. Ownership / admin privileges

| Check | Source | Test | Result |
|-------|--------|------|--------|
| `owner == V3` after accept | `RaceIncomeVault` Ownable2Step | Go-Live test 1 | **PASS** |
| `pendingOwner == 0` | same | Go-Live test 1 | **PASS** |
| Deployer no Vault owner powers | `onlyOwner` | Go-Live test 1 | **PASS** |
| InternalSwap `admin == V3` | constructor arg0 | Go-Live test 2 | **PASS** |
| InternalSwap `multisig == V3` | constructor arg1 | Go-Live test 2 | **PASS** |
| Deployer cannot `rescueStuck` / `setExecutor` | `onlyAdmin` / `onlyMultisig` | Go-Live test 2 | **PASS** |

**Prepared deploy script alignment:** [`deploy-full-ecosystem-v3-testnet.js`](../contracts/scripts/deploy-full-ecosystem-v3-testnet.js) L129–136 — both InternalSwap args are `v3Addr`.

**Temporary deployer ownership:** Vault still deploys with `initialOwner=deployer` then handoff — **required** Ownable2Step pattern; must complete accept before public Testnet use (config script L93–104).

---

## 5. Constructor args + V3 configuration calldata (re-audit)

### Deploy constructors (prepared script)

| Contract | Args (intended) |
|----------|-----------------|
| RaceCoinNext | `(V3)` — codehash V2\|V3 + REQUIRED=3 + SIGNER_COUNT=5 |
| MockERC20 | name/symbol/18 |
| RaceInternalSwap | `(V3 admin, V3 multisig, race, usdt, price)` |
| RaceSwapController | `(V3, race, usdt, internal, router, feeRecipient, authSigner)` |
| RaceIncomeVault | `(deployer, usdt, settlementSigner, feeRecipient, pool)` → later V3 owner |

### Config calldata (prepared `queue-multisig-v3-ecosystem-config.js`)

| Call | Target | Encode |
|------|--------|--------|
| `setQuoteToken(usdt)` | Race | L61 |
| `setFeeExempt(controller,true)` | Race | L62–66 |
| `setFeeExempt(internal,true)` | Race | L67–71 |
| `setTradeGateway(controller)` | Race | L72–76 |
| `setTradingController(controller)` | Race | L77–81 |
| `setExecutor(controller)` | Internal | L82–86 |
| `setFeeRecipient(feeRecipient)` | Internal | L87–91 |
| `acceptOwnership()` | Vault | L100–104 |

**Static encode audit:** Go-Live test 5 parses each selector/name — **PASS**.

**Gate:** config script exits without txs unless `CONFIRM_V3_ECOSYSTEM_CONFIG=YES` (not set this session).

---

## 6. Fees

| Rule | Source | Test | Result |
|------|--------|------|--------|
| BUY = 0% | `RaceInternalSwap.BUY_FEE_BPS`, `quoteBuyRaceOut` fee=0; Controller `BUY_FEE_BPS` | Go-Live test 3 | **PASS** |
| SELL = 2% USDT | `SELL_FEE_BPS=200`; quote 100→fee 2 / net 98 | Go-Live test 3 | **PASS** |
| transferFee default 0%, cap 4% | `transferFeeBps=0`, `MAX_TRANSFER_FEE_BPS=400` | Go-Live test 3 | **PASS** |

---

## 7. Internal Vault vs Pancake LP separation

| | |
|--|--|
| **Status** | **PASS** (local) |
| **Test** | Go-Live test 4: `depositBoth` fills Internal `getReserves`; pair balances independently funded; Internal reserves unchanged after pair seed |
| **Source** | Internal accounting: `reserveRace`/`reserveUsdt`; Pair: separate ERC20 balances on pair address |

---

## 8. V2 operations 0–21

| | |
|--|--|
| **Status** | **PASS — preserved** |
| **Evidence** | Read-only BSC Testnet: `operationCount=22`, `executed=0` |
| **This session** | No execute, no cancel, no Multisig V2 submit |

---

## Test results summary

```text
npx hardhat test test/RaceV3GoLiveHandoff.test.js
  5 passing
```

Prior full suite (previous audit session): **366 passing** (includes V3 Multisig + RaceCoinNextV3 binding).

---

## Unresolved / residual risks (honest)

| Risk | Severity | Note |
|------|----------|------|
| New V3 ecosystem **not live** on Testnet yet | — | ACL/fees/handoff proven locally only |
| Post-deploy Vault handoff must be evidence-recorded on-chain | Process | Require `owner`/`pendingOwner` reads in go-live report |
| Pancake officialPair / setPancakeEnabled not in minimal config script | Gap | Must run pair create + Multisig pair wiring after deploy (migration plan §3 steps 7–8) |
| Auth signer / settlement keys operational security | Ops | Env keys — not rotated in this verification |
| Legacy Slither noise on non-V3 modules | Low | Documented in predeployment audit |

---

## Deployment checklist (for when you approve)

1. Fund deployer + 3 Multisig signers with tBNB (chain 97).  
2. `CONFIRM_TESTNET_DEPLOYMENT=YES` `CONFIRM_V3_ECOSYSTEM_DEPLOY=YES` `DRY_RUN=0` → `deploy-full-ecosystem-v3-testnet.js`  
3. Confirm InternalSwap `admin()==V3` and `multisig()==V3` on-chain.  
4. Create Pancake pair; queue/exec officialPair + pancakeEnabled via V3.  
5. `CONFIRM_V3_ECOSYSTEM_CONFIG=YES` → config script (gateway/executor/feeExempt/vault accept).  
6. Read Vault: `owner==V3`, `pendingOwner==0`.  
7. Seed **new** Internal + Pancake liquidity only (do not touch V2 LP).  
8. Run live BUY/SELL fee matrix; keep V2 ops untouched.  
9. Publish `full-ecosystem-v3-latest.json` evidence — **do not** overwrite V2 `full-ecosystem-latest.json`.

---

## STOP

No Testnet deployment performed.  
Awaiting your **explicit** go-live approval before any broadcast.

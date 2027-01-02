# RACE V3 — Final Pre-Deployment Safety Audit

**Date:** 2026-12-03  
**Scope:** Prepared V3 Testnet ecosystem (not yet live-deployed as a full stack)  
**Constraints honored:** `DRY_RUN=0` not set · no contract deploy · no liquidity move · no ownership transfer · V2 ops 0–21 untouched  

---

## Executive verdict

# READY FOR TESTNET DEPLOYMENT REVIEW

With conditions listed in §Conditions (must be followed at live deploy).  
**Not** Mainnet-ready. **No** live V3 ecosystem deploy in this audit.

---

## Tooling evidence

| Run | Result |
|-----|--------|
| `npx hardhat test` (full suite) | **366 passing** |
| V3 unit + binding | `RaceMultiSigV3` (13) + `RaceCoinNextV3Multisig` (3) included in suite |
| `DRY_RUN=1` `deploy-full-ecosystem-v3-testnet.js` | **DRY_RUN_COMPLETE** — no broadcast; plan refreshed |
| On-chain read (97) | V3 `TIMELOCK=0`, `REQUIRED=3`; V2 `TIMELOCK=172800`, ops **22**, **executed=0**; live token `multisig=V2` |
| Slither | Human-summary: **110 contracts** analyzed. Focused detectors (`reentrancy-eth/no-eth`, `arbitrary-send-*`, `suicidal`, `unprotected-upgrade`, `controlled-delegatecall`): **16 hits**, predominantly **legacy** modules (`RaceCommunityEngine`, `RaceIncomeModule`, `RaceLendingBorrowing`) — **not** the V3 Multisig / new RaceCoinNext↔Controller↔InternalSwap wiring path. Prior swap-stack High remeds: [`RACE_SLITHER_HIGH_REMEDIATION.md`](RACE_SLITHER_HIGH_REMEDIATION.md). Static analysis: **PASS for V3 deploy scope with legacy-noise caveat**. |

---

## Checklist (1–15)

### 1. RaceCoin constructor accepts only approved V2 or V3 Multisig runtime codehash

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | [`contracts/src/RaceCoin.sol`](../contracts/src/RaceCoin.sol) `constructor` L206–L222 |
| **Evidence** | `codehash == keccak256(type(RaceMultiSigV2).runtimeCode) \|\| keccak256(type(RaceMultiSigV3).runtimeCode)` then `REQUIRED==3`, `SIGNER_COUNT==5` |
| **Test** | `RaceCoinNext` → “rejects a contract that only pretends to be a 3-of-5 multisig”; `RaceCoinNextV3Multisig` → “accepts V3…”, “still accepts V2…” |

### 2. No arbitrary Multisig can bypass constructor validation

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | Same constructor; FakeThreeOfFive rejected by codehash |
| **Evidence** | Interface-returning fake fails `RACE: multisig code` |
| **Test** | `test/RaceCoinNext.test.js` L57–L61 |

### 3. Sensitive Token / Controller / InternalSwap / Vault functions controlled by V3 after deployment

| | |
|--|--|
| **Status** | **PASS (design / prepared scripts)** — **UNVERIFIED on live new stack** (stack not deployed yet) |
| **Source** | Token `onlyMultisig` → immutable `multisig`; Controller/Internal `onlyMultisig`; Vault `onlyOwner` after Ownable2Step accept |
| **Evidence** | Deploy plan wires constructors with existing V3 `0x9015684e…Cb4e`; config script queues V3 calls |
| **Test** | Controller/Internal/Vault suites use Multisig ACL locally; live V3 stack ACL **not** on-chain until deploy |

### 4. Deployer has no unintended permanent admin / withdraw / mint / ownership

| | |
|--|--|
| **Status** | **PASS with remediation in prepared script** |
| **Source** | Token: deployer cannot mint (`incomeMint` = incomeModule; `emergencyMint` = Multisig). Controller: no deployer role. Vault: starts as deployer owner until handoff. InternalSwap: `admin` immutable for `rescueStuck` only |
| **Finding** | Prior plan used `admin=deployer` → permanent rescue privilege |
| **Remediation prepared** | [`deploy-full-ecosystem-v3-testnet.js`](../contracts/scripts/deploy-full-ecosystem-v3-testnet.js) now sets **InternalSwap admin = V3** (and multisig = V3) |
| **Residual** | Until Vault `acceptOwnership` via V3, deployer is temporary Ownable owner — **must** complete handoff before public Testnet use |
| **Test** | Unauthorized mint: `RaceCoinNext` / security mint tests; Vault stranger admin: `RaceIncomeVaultSecurity` |

### 5. IncomeVault ownership handoff → owner=V3, pendingOwner=zero

| | |
|--|--|
| **Status** | **PASS (OZ Ownable2Step design) / PARTIAL test coverage** |
| **Source** | [`RaceIncomeVault.sol`](../contracts/src/RaceIncomeVault.sol) inherits `Ownable2Step`; handoff in [`queue-multisig-v3-ecosystem-config.js`](../contracts/scripts/queue-multisig-v3-ecosystem-config.js) (`transferOwnership` + V3 `acceptOwnership`) |
| **Evidence** | OZ 2-step clears pending after accept |
| **Gap** | **No dedicated Hardhat test** asserting `owner()==V3 && pendingOwner()==0` after V3 accept — mark **unimplemented as automated test** |
| **Requirement at go-live** | Record post-accept read of `owner` / `pendingOwner` in deployment evidence |

### 6. V3 executes required governance immediately after 3 approvals

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | [`RaceMultiSigV3.sol`](../contracts/src/RaceMultiSigV3.sol) `TIMELOCK=0`; `confirmOperation` sets `eta=block.timestamp`; `executeOperation` |
| **Evidence** | On-chain V3 Testnet: TIMELOCK=0; prior 14/14 on-chain governance tests |
| **Test** | `RaceMultiSigV3` immediate exec; `RaceCoinNextV3Multisig` setFeeBps without `time.increaseTo` |

### 7. No hidden 48h / hardcoded delay in new V3 stack

| | |
|--|--|
| **Status** | **PASS** for Token / Controller / Internal / Vault / V3 |
| **Source** | No `48 hours` / `172800` delay in those contracts’ execution paths |
| **Note** | Legacy **V2** Multisig still has 48h — intentional preserve. Old V2 queue/wait scripts must **not** be used for V3 stack |
| **Test** | V3 immediate; V2 still asserts 48h in `RaceMultiSigV2` tests |

### 8. BUY remains 0%

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | `RaceInternalSwap.BUY_FEE_BPS=0`, `quoteBuyRaceOut` feeUsdt=0; `RaceSwapController.BUY_FEE_BPS=0` |
| **Test** | `RaceSwapController` “NORMAL internal BUY is 0%…”, “NORMAL pancake BUY 0%…” |

### 9. SELL remains exactly 2% USDT

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | `SELL_FEE_BPS=200` locked Internal + Controller; `feeOnUsdt`; Pancake sell fee skim |
| **Test** | Same Controller suite SELL 2% assertions |

### 10. Transfer fee default 0%, optional max 4% if implemented

| | |
|--|--|
| **Status** | **PASS — genuinely implemented** |
| **Source** | `transferFeeBps` default 0; `setFeeBps` cap `MAX_TRANSFER_FEE_BPS=400` |
| **Test** | `RaceCoinNext fees` “starts at 0%…”, “enable 4%, … rejects 401 bps” |

### 11. BUY cannot accidentally incur wallet transfer fees

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | `_walletTransferFee` L713–715: if `from==officialPair \|\| to==officialPair` → fee 0 |
| **Test** | Fees suite “does not charge buys or sells against the official pair” |
| **Note** | Internal vault BUY is wallet↔Internal (not pair); with default transferFee=0 and planned `feeExempt(internal)`, no wallet commission on vault path |

### 12. Internal Vault and Pancake LP accounting remain separate

| | |
|--|--|
| **Status** | **PASS (architecture)** |
| **Source** | Internal: `reserveRace`/`reserveUsdt` on InternalSwap only. Pancake: pair reserves via Router/`addLiquidity` — separate contract |
| **Evidence** | Deploy plan seeds each independently; no shared reserve variable |
| **Test** | Controller tests exercise both routes without merging reserves — **no single invariant test named “liquidity separation”**; mark as **design-verified / partially named** |

### 13. Direct Pair/Router SELL bypass remains blocked

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | `_guardMarketTrade` fail-closed: unset gateway → `RACE: gateway unset`; wrong caller → `RACE: use gateway` |
| **Test** | Controller: blocks direct Pair/Router sell; AntiBot “unset gateway blocks…” |

### 14. Emergency and FULL_PAUSE permissions work

| | |
|--|--|
| **Status** | **PASS** |
| **Source** | Controller `pause` → MODE_EMERGENCY; `fullPause` → MODE_FULL_PAUSE + internal pause; Multisig-only |
| **Test** | Controller “EMERGENCY blocks…”, “FULL_PAUSE stops internal and pancake”; V3 emergency pause on-chain previously |

### 15. Old V2 contracts and ops 0–21 remain untouched

| | |
|--|--|
| **Status** | **PASS** |
| **Evidence** | Chain 97 read: V2 ops=22, executed=0; live token multisig still V2; this audit performed no execute/cancel; DRY_RUN only |
| **Manifest** | V3 deploy must write `full-ecosystem-v3-*.json` and **must not** overwrite `full-ecosystem-latest.json` (script already preserves) |

---

## Constructor / dependency validation (DRY_RUN)

From dry-run plan (`v3-ecosystem-deploy-plan-latest.json`):

| Arg | Expected |
|-----|----------|
| RaceCoinNext | `multisig = existing V3` |
| RaceInternalSwap | `admin=V3`, `multisig=V3`, race, usdt, price>0 |
| RaceSwapController | `multisig=V3`, race, usdt, internal, router, feeRecipient, authSigner |
| RaceIncomeVault | initialOwner=deployer → later V3 accept |
| Tokenomics constants | 150M / 1M / BUY0 / SELL200 / transferFee default 0 |

Gates: `DEPLOY_ENV=testnet`, no `CONFIRM_MAINNET_DEPLOYMENT`, live deploy requires `CONFIRM_V3_ECOSYSTEM_DEPLOY=YES` + `DRY_RUN=0` (**not used here**).

---

## Conditions before flipping DRY_RUN=0

1. Use prepared script with **InternalSwap admin=V3**.  
2. Immediately run gated V3 config + Vault accept; verify `owner==V3`, `pendingOwner==0`.  
3. Do **not** cancel/execute V2 ops 0–21.  
4. Seed **new** liquidity only.  
5. Capture all deploy + governance tx hashes in a new evidence JSON.  
6. Prefer adding a small Ownable2Step handoff unit test before Mainnet (optional for Testnet).

---

## Unimplemented / unverified (honest)

| Item | Note |
|------|------|
| Live V3 RaceCoinNext / Controller / Internal / Vault | **Not deployed** — ACL post-deploy unverified on-chain |
| Automated `pendingOwner==0` after Vault accept | **Closed** — see [`RaceV3GoLiveHandoff.test.js`](../contracts/test/RaceV3GoLiveHandoff.test.js) + [`RACE_V3_FINAL_GO_LIVE_VERIFICATION.md`](RACE_V3_FINAL_GO_LIVE_VERIFICATION.md) |
| Named “liquidity separation” e2e test | Design-only |
| Slither full High JSON export this session | Human-summary only; rely also on prior High remediation doc |
| Holder migration helper | Planned, **not built** |

---

## Final verdict

**READY FOR TESTNET DEPLOYMENT REVIEW**

Proceed to live Testnet V3 ecosystem deploy **only** after your explicit approval and the conditions above.

**STOP.** Awaiting your go-live instruction. No Mainnet. No `DRY_RUN=0` in this audit.

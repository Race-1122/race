# RACE — Existing Multisig Reuse Audit (READ-ONLY)

**Date:** 2026-12-03  
**Mode:** READ-ONLY — Solidity / scripts / governance **modify nahi** kiye. Koi deploy / execute / cancel nahi.  
**Sawal:** Kya pehle se deployed Multisig ko naye RACE stack ke saath safely reuse kiya ja sakta hai?

---

## Mandatory result table

| Requirement | Result |
|---|---|
| Existing Multisig contract name | **`RaceMultiSigV2`** |
| Existing deployed address | **`0x69e4635991aA37C9Aa819B4843361d8Ef4196B92`** (BSC Testnet, chainId **97**) |
| Number of signers | **5** (`SIGNER_COUNT = 5`) |
| Required approvals | **3** (`REQUIRED = 3`) |
| Timelock | **48 hours** (`TIMELOCK = 172800` seconds) |
| RaceCoinNext connected to existing Multisig | **YES (live)** — immutable `multisig` = V2 address |
| RaceInternalSwap connected to existing Multisig | **YES (live)** — immutable `multisig` = V2 |
| RaceSwapController connected to existing Multisig | **YES (live)** — immutable `multisig` = V2 |
| RaceIncomeVault connected to existing Multisig | **PARTIAL** — design Ownable2Step → Multisig; **on-chain owner abhi deployer** (`0x275790…361a`); Multisig accept **pending** (ops queue mein) |
| New Multisig contract created? | **NO** (is audit mein kuch create/deploy nahi) |
| New Multisig deployment required? | **NO** — existing V2 reuse interface + policy se compatible |

---

## 1. Kaunsa Multisig “existing working” hai?

### Primary (reuse target)

| Field | Value | Evidence |
|-------|-------|----------|
| Contract | `RaceMultiSigV2` | `contracts/src/RaceMultiSigV2.sol` |
| Address | `0x69e4635991aA37C9Aa819B4843361d8Ef4196B92` | `contracts/deployments/bscTestnet/full-ecosystem-latest.json` |
| Signers | 5 fixed EOA addresses | same manifest `multisigSigners[]` |
| Threshold | 3-of-5 | on-chain status + source `REQUIRED = 3` |
| Timelock | 48h | source `TIMELOCK = 48 hours`; status JSON `TIMELOCK: 172800` |
| Governance state | **22 ops (0–21), executedCount 0, do not cancel/execute** | `multisig-status-latest.json`, `multisig-v3-latest.json` → `liveV2Preserved` |

Yahi Multisig **live ecosystem** ko control karta hai:

| Live contract | Address | Multisig binding |
|---------------|---------|------------------|
| RaceCoinNext | `0x104C08d8A2D7dfd5cF054295addEeC4D6edAA1a5` | immutable = V2 |
| RaceInternalSwap | `0xeb6598e89F824cFF7fd71cf8F0F6A41bbf231f38` | immutable = V2 |
| RaceSwapController | `0xce99d7609CF8410a52bD54dD2d6c0c962B9170ce` | immutable = V2 |
| RaceIncomeVault | `0x39F1DDf9d1d3c390E3398CbDa98E3e32Ab1dDE13` | owner handoff **planned** via Multisig ops |

### Secondary (already deployed, lekin live stack ka admin nahi)

| Field | Value |
|-------|-------|
| Contract | `RaceMultiSigV3` |
| Address | `0x9015684e4ddE209e57AbC75d8147A813D770Cb4e` |
| Timelock | **0** |
| Role aaj | Probes / separate Testnet experiment; **Token/Controller/Internal abhi V3 se bound nahi** |

**Is policy ke under:** naya Multisig **mat banao / mat deploy karo**. Live + naye stack ke liye **V2 address reuse** karo. V3 ko replace/redeploy mat karo; pending V2 ops preserve raho.

---

## 2. Signer / threshold / authorization interface check

### Source (`RaceMultiSigV2.sol`)

| Check | Value | Pass? |
|-------|-------|-------|
| `SIGNER_COUNT` | 5 | YES |
| `REQUIRED` | 3 | YES |
| `TIMELOCK` | 48 hours | YES (policy: 3-of-5; delay operational) |
| `getSigners()` | `address[5]` | YES |
| Ordinary admin path | `submitTimelockedTransaction` → `confirmOperation` → `executeOperation` | YES |
| Emergency kinds | `submitEmergencyPause`, `submitEmergencyMint` | YES |

### RaceCoinNext constructor gate (compatibility)

`RaceCoin.sol` L206–219:

- Multisig pe **code** hona chahiye.
- **codehash** = `RaceMultiSigV2` **ya** `RaceMultiSigV3` runtime.
- `REQUIRED() == 3`, `SIGNER_COUNT() == 5`.

**V2 address is check se PASS hota hai** (live token already isi Multisig se construct hua).

### RaceInternalSwap / RaceSwapController

- Sirf `multisig` address store + `msg.sender == multisig`.
- **Bytecode hash force nahi** — V2 address **compatible**.

### RaceIncomeVault

- `Ownable2Step`: owner admin functions (`setSettlementSigner`, pause, …).
- Multisig governance: `transferOwnership(V2)` phir Multisig se `acceptOwnership()` — generic `submitTimelockedTransaction(vault, 0, acceptOwnership calldata)` se possible.
- **Interface incompatibility: nahi.**  
- **State gap:** manifest `incomeVaultOwner` = deployer; Multisig abhi owner nahi jab tak accept execute na ho (ops pending — **is audit ne execute nahi kiya**).

---

## 3. Connection status (live vs “new deploy” meaning)

| Component | Live Testnet (already) | Agar naya Coin/Internal/Controller deploy ho (future) |
|-----------|------------------------|------------------------------------------------------|
| RaceCoinNext | V2 pe bound; **badal nahi sakte** (immutable) | Constructor mein **same V2 address** pass karna hoga |
| RaceInternalSwap | V2 pe bound | Constructor `multisig_ = V2` |
| RaceSwapController | V2 pe bound | Constructor `multisig_ = V2` |
| RaceIncomeVault | Owner handoff pending | `transferOwnership(V2)` + V2 `acceptOwnership` |

**Important:** Purane live RaceCoinNext ka `multisig` V2 se V3 (ya kisi naye Multisig) pe **migrate nahi** ho sakta bina **naya token deploy** ke. Policy “reuse existing Multisig / no new Multisig” ke saath **live stack pe rehna = V2 hi sahi**.

---

## 4. Incompatibilities (exact) — replacement auto-create nahi

| Item | Compatible with V2? | Notes |
|------|---------------------|-------|
| RaceCoinNext codehash gate | **YES** | V2 runtime accepted |
| 3-of-5 threshold | **YES** | |
| Admin `onlyMultisig` on Controller/Internal/Token | **YES** | `msg.sender == multisig` |
| IncomeVault Ownable2Step | **YES** | via timelocked call |
| Legacy `RaceMultiSig.sol` (old, no V2 codehash) | **NO for new RaceCoinNext** | Live address yeh nahi hai |
| Zero-timelock expectation | **Policy mismatch, code break nahi** | V2 = 48h delay; har Multisig admin change ~48h wait |
| Reusing V3 instead of V2 for “same” live token | **IMPOSSIBLE without new token** | Token immutable `multisig` |

**Koi aisi hard interface break nahi** jiski wajah se abhi naya Multisig banana **zaroori** ho.

**Operational caveat (report, fix auto nahi):**  
48h timelock ki wajah se wiring (`setTradeGateway`, `setExecutor`, `acceptOwnership`, …) turant nahi chalegi — yahi wajah pehle V3 experiment hua tha. User ab explicitly **existing Multisig reuse + no new Multisig** maang rahe hain → **48h accept karna hoga**, ya alag explicit approval se V3 path (jo is mandate ke khilaaf hoga jab tak user V3 ko “the existing” declare na kare).

---

## 5. Preserve rules (is audit ne follow kiye)

| Rule | Status |
|------|--------|
| Signers preserve | YES — no rotation |
| Pending ops 0–21 | YES — no execute / cancel |
| Deployed V2 address | YES — untouched |
| New Multisig create/deploy | **NO** |
| Solidity / scripts change | **NO** |

---

## 6. Final verdict (reuse safely?)

# YES — SAFE TO REUSE EXISTING `RaceMultiSigV2` (`0x69e463…6B92`)

**Conditions / clear facts:**

1. Yeh Multisig already Coin / Internal / Controller ka admin hai.  
2. RaceCoinNext constructor + 3-of-5 interface V2 se match.  
3. IncomeVault ke liye bhi V2 sahi owner ban sakta hai (Ownable2Step); abhi accept **pending** — execute tabhi jab aap explicitly allow karo.  
4. **Naya Multisig deploy zaroori nahi.**  
5. Trade-off: **48h timelock** har normal Multisig call pe.  
6. Separately deployed `RaceMultiSigV3` ko is mandate ke under **dobara deploy / fork mat karo**; live reuse target **V2** hai.

**STOP.** Explicit approval ke bina koi code change, Multisig deploy, ya pending op execute/cancel nahi hoga.

---

## Inspected evidence

| Path | Use |
|------|-----|
| `contracts/src/RaceMultiSigV2.sol` | REQUIRED / SIGNER_COUNT / TIMELOCK / submit-confirm-execute |
| `contracts/src/RaceMultiSigV3.sol` | Secondary deployed Multisig (not live admin) |
| `contracts/src/RaceCoin.sol` | Multisig codehash + threshold gates |
| `contracts/src/RaceInternalSwap.sol` | immutable `multisig` |
| `contracts/src/RaceSwapController.sol` | immutable `multisig` |
| `contracts/src/RaceIncomeVault.sol` | Ownable2Step owner model |
| `contracts/deployments/bscTestnet/full-ecosystem-latest.json` | Live addresses |
| `contracts/deployments/bscTestnet/multisig-status-latest.json` | Ops 0–21, 48h ETA |
| `contracts/deployments/bscTestnet/multisig-v3-latest.json` | V3 address + V2 preserved note |

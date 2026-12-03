# RACE — New Deployment Contract Inventory & Architecture Audit

**Date:** 2026-12-03  
**Mode:** READ-ONLY (Git + filesystem + manifests). No code changes, no deploy, no txs.  
**Git note:** Dec 2–3 production Solidity work is largely **untracked** (`??`) or **modified tracked** files — there are **no commits** in `2026-12-02`–`2026-12-03` that add these `.sol` files. Inventory therefore uses **`git status` + filesystem CreationTime/LastWriteTime** plus deployment manifests.

---

## 1. Executive Summary

| Category | Count |
|----------|-------|
| **New untracked production `.sol` (Dec 2–3 era)** | **8** core + **5** test mocks (+ 1 backup copy) |
| **Tracked legacy `.sol` modified Dec 2–3** | **4** (`RaceCoin.sol`, `RaceIncomeVault.sol`, `IPancakeRouter.sol`, `MockPancakeRouter.sol`) |
| **Already deployed on BSC Testnet 97 (do not redeploy blindly)** | MultisigV2 stack + MultisigV3 + probes |
| **Planned NEW V3 ecosystem deploy (not executed)** | RaceCoinNext + InternalSwap + Controller + IncomeVault + MockUSDT; **reuse** MultisigV3 |

**Actual production deployment surface for the “new RACE” path (V3 go-live plan):**  
**Reuse 1** (`RaceMultiSigV3`) + **Deploy 4** (`RaceCoinNext`, `RaceInternalSwap`, `RaceSwapController`, `RaceIncomeVault`) + Testnet MockUSDT.

**Not** production gateways for the approved path: `RaceUSDTGateway`, `RaceSwapGatewayDirect` (explicitly “never production tradeGateway”).

---

## 2. Complete Solidity File List (Dec 2–3 window)

### 2.1 Newly created (untracked) — filesystem CreationTime

| Filename | Created | Contract / contents | Role |
|----------|---------|---------------------|------|
| [`contracts/src/RaceInternalSwap.sol`](../contracts/src/RaceInternalSwap.sol) | **2026-12-02** 08:20 | `RaceInternalSwap` | Internal vault BUY/SELL, reserves |
| [`contracts/src/RaceMultiSigV2.sol`](../contracts/src/RaceMultiSigV2.sol) | **2026-12-02** 19:32 | `RaceMultiSigV2` | 3-of-5 + **48h** timelock |
| [`contracts/src/mocks/RaceMultiSigV2Mocks.sol`](../contracts/src/mocks/RaceMultiSigV2Mocks.sol) | **2026-12-02** 19:32 | test doubles | Tests only |
| [`contracts/src/RaceUSDTGateway.sol`](../contracts/src/RaceUSDTGateway.sol) | **2026-12-02** 20:43 | `RaceUSDTGateway` | Alternate 1% gateway — **not** production path |
| [`contracts/src/mocks/RaceGatewayMocks.sol`](../contracts/src/mocks/RaceGatewayMocks.sol) | **2026-12-02** 20:43 | mocks | Tests |
| [`contracts/src/mocks/RaceCoinNextMocks.sol`](../contracts/src/mocks/RaceCoinNextMocks.sol) | **2026-12-02** 21:15 | mocks | Tests |
| [`contracts/src/RaceIncomeModule.sol`](../contracts/src/RaceIncomeModule.sol) | **2026-12-02** 23:31 | `RaceIncomeModule` | Income mint module toward token |
| [`contracts/src/RaceSwapGatewayDirect.sol`](../contracts/src/RaceSwapGatewayDirect.sol) | **2026-12-03** 00:10 | `RaceSwapGatewayDirect` | Direct distribute gateway — **not** production |
| [`contracts/src/mocks/RaceSwapGatewayDirectMocks.sol`](../contracts/src/mocks/RaceSwapGatewayDirectMocks.sol) | **2026-12-03** 00:10 | mocks | Tests |
| [`contracts/src/RaceSwapController.sol`](../contracts/src/RaceSwapController.sol) | **2026-12-03** 07:33 | `RaceSwapController` | Unified Internal + Pancake entry, SELL 2% |
| [`contracts/src/RaceMultiSigV3.sol`](../contracts/src/RaceMultiSigV3.sol) | **2026-12-03** 09:49 | `RaceMultiSigV3` | 3-of-5 + **TIMELOCK=0** |
| [`contracts/src/mocks/RaceMultiSigV3GovernanceProbe.sol`](../contracts/src/mocks/RaceMultiSigV3GovernanceProbe.sol) | **2026-12-03** 09:51 | probe | Testnet probe only |
| [`contracts/backup/RaceCoin.sol`](../contracts/backup/RaceCoin.sol) | **2026-12-02** | backup copy | **Not deployable product** |

### 2.2 Existing tracked files — only modified (not “new contracts”)

| Filename | Origin | Dec 2–3 change (evidence) |
|----------|--------|---------------------------|
| [`contracts/src/RaceCoin.sol`](../contracts/src/RaceCoin.sol) | since 2026-06 (`RaceCoinNext`) | Multisig codehash accepts **V2 or V3**; fee/gateway guards evolved |
| [`contracts/src/RaceIncomeVault.sol`](../contracts/src/RaceIncomeVault.sol) | since 2026-09 | Ownable2Step / depositLiquidity hardening |
| [`contracts/src/interfaces/IPancakeRouter.sol`](../contracts/src/interfaces/IPancakeRouter.sol) | legacy | Interface tweaks |
| [`contracts/src/mocks/MockPancakeRouter.sol`](../contracts/src/mocks/MockPancakeRouter.sol) | legacy | Mock tweaks |

### 2.3 Not new for this deployment

| File | Why excluded |
|------|----------------|
| [`contracts/src/racesoin.sol`](../contracts/src/racesoin.sol) | Old `RaceCoin` Ownable mint model; last write Nov 2026; **not** RaceCoinNext path |
| Legacy Engine/ICO/Treasury/etc. under `contracts/src/` | Outside Dec 2–3 new-swap inventory |

### Exact answers (Q1–Q5)

1. **NEW production `.sol` files (untracked core, excluding mocks/backup):** **8**  
   `RaceMultiSigV2`, `RaceMultiSigV3`, `RaceInternalSwap`, `RaceSwapController`, `RaceUSDTGateway`, `RaceSwapGatewayDirect`, `RaceIncomeModule`, (+ mocks separate).  
2. **Filenames / contract names:** table §2.1.  
3. **Created yesterday (2026-12-02):** InternalSwap, MultiSigV2, USDTGateway, IncomeModule, related mocks, backup RaceCoin.  
4. **Created today (2026-12-03):** SwapGatewayDirect (+mocks), SwapController, MultiSigV3, V3 GovernanceProbe.  
5. **Only modified (pre-existing):** RaceCoin.sol (`RaceCoinNext`), RaceIncomeVault.sol, IPancakeRouter.sol, MockPancakeRouter.sol.

---

## 3. Individual Contract Explanation

### RaceCoinNext — file `RaceCoin.sol`

- **What:** ERC20 RACE with locked supply (`MAX_SUPPLY` 150M, `INITIAL_MINT` 1M to Multisig), transfer fee (default 0, cap 400 bps), blacklist/freeze, pause / trading modes, anti-bot limits, **fail-closed** pair sell via `tradeGateway` (`_guardMarketTrade`).
- **Admin:** Almost all config `onlyMultisig` (`setFeeBps`, `setTradeGateway`, `setOfficialPair`, pause, etc.). Exceptions: `incomeMint` = `incomeModule`; `attributeSell` = gateway; `setTradingMode` = Multisig **or** `tradingController`.
- **Why separate:** Token rules must stay independent of AMM/router so fee bypass cannot live inside a swap helper.

### RaceInternalSwap

- **What:** Custodied internal market: `reserveRace` / `reserveUsdt`, `swapBuy`/`swapSell` (+ `For` executor path), `BUY_FEE_BPS=0`, `SELL_FEE_BPS=200`, bot/circuit helpers, `depositBoth`.
- **Admin:** `onlyMultisig` for executor/fees/pause/config; immutable `admin` for stuck-fund rescue only.
- **Why separate:** Isolates vault liquidity accounting from Pancake pair balances.

### RaceSwapController

- **What:** User entry: `buyInternal`/`sellInternal` (EIP-712 auth) + `buyPancake`/`sellPancake`; enforces SELL **2% USDT** on Pancake; `attributeSell` before pair hop; EMERGENCY / FULL_PAUSE.
- **Admin:** `onlyMultisig` (`setOfficialPair`, `setPancakeEnabled`, `fullPause`, fee recipient, …).
- **Why separate:** Single public façade; keeps Router interaction + auth out of the token.

### RaceMultiSigV2

- **What:** 5 signers, `REQUIRED=3`, `TIMELOCK=48 hours` on ordinary calls; immediate emergency pause/mint kinds.
- **Status:** **Already deployed** Testnet (`0x69e463…`); ops 0–21 pending — **preserve**.

### RaceMultiSigV3

- **What:** Same 3-of-5 surface; `TIMELOCK=0` → execute after 3 approvals immediately.
- **Status:** **Already deployed** Testnet (`0x9015684e…Cb4e`) — **reuse**, do not redeploy unless intentional.
- **Signers:** Constructor `address[5]`; Testnet env `TESTNET_MULTISIG_SIGNER_1..5` (same five addresses used for V2/V3 Testnet).

### RaceIncomeVault

- **What:** USDT-notional income ledger, EIP-712 credit/withdraw, team fee split, `depositLiquidity` push funding; `Ownable2Step`.
- **Why separate from Swap:** Different asset model (booked USDT income ≠ AMM reserves); signed settlement; user withdraw ≠ swap. Putting this inside Swap conflates custody domains and expands swap blast radius.
- **Status:** Source predated Dec 2; **instance** already on V2 Testnet stack; **new** instance planned for V3 stack.

### RaceUSDTGateway / RaceSwapGatewayDirect

- **What:** Alternate swap/fee products (1% fee wallet / distribution slices).
- **Deploy?** **No** for approved production gateway policy (`RaceSwapController ONLY`).

### RaceIncomeModule

- **What:** Helper for category income minting into RaceCoinNext.
- **Deploy?** Optional later; not required for core BUY/SELL Contoller stack.

### Mocks / Probe / backup

- Testnet/unit only — **not** product architecture.

---

## 4. Contract Dependency Diagram

```mermaid
flowchart TB
  subgraph gov [Governance]
    V3[RaceMultiSigV3 already live]
    V2legacy[RaceMultiSigV2 preserve ops 0-21]
  end

  subgraph planned [Planned NEW V3 stack]
    Token[RaceCoinNext]
    Internal[RaceInternalSwap]
    Ctl[RaceSwapController]
    Vault[RaceIncomeVault]
    Token -->|immutable multisig| V3
    Internal -->|immutable multisig admin| V3
    Ctl -->|immutable multisig| V3
    Vault -->|Ownable2Step owner| V3
    Ctl -->|executor swapBuyFor/SellFor| Internal
    Ctl -->|tradeGateway attributeSell| Token
    User((User)) --> Ctl
    Ctl --> Pancake[Pancake Router/Pair]
  end

  V2legacy -.->|do not cancel/execute| OldStack[Old RaceCoinNext+Controller+Internal]
```

**Who controls whom:** Multisig (V3 for new stack) is root of admin. Controller is the only intended `tradeGateway`. Token enforces pair sells. Internal holds vault reserves. Vault is separate Ownable under Multisig after accept.

---

## 5. Deployment Plan

### Already deployed (Testnet 97) — do **not** redeploy as “new product” without intent

| Contract | Address | Manifest |
|----------|---------|----------|
| RaceMultiSigV2 | `0x69e4635991aA37C9Aa819B4843361d8Ef4196B92` | `full-ecosystem-latest.json` |
| RaceCoinNext (V2-bound) | `0x104C08d8A2D7dfd5cF054295addEeC4D6edAA1a5` | same |
| RaceInternalSwap (V2) | `0xeb6598e89F824cFF7fd71cf8F0F6A41bbf231f38` | same |
| RaceSwapController (V2) | `0xce99d7609CF8410a52bD54dD2d6c0c962B9170ce` | same |
| RaceIncomeVault (V2 stack) | `0x39F1DDf9d1d3c390E3398CbDa98E3e32Ab1dDE13` | same |
| **RaceMultiSigV3** | `0x9015684e4ddE209e57AbC75d8147A813D770Cb4e` | `multisig-v3-latest.json` |
| V3 probes | recorder/pausable/mint/probe | same |

### Planned for NEW V3 ecosystem (script prepared, **not** live-deployed)

1. **Reuse** RaceMultiSigV3.  
2. **Deploy** RaceCoinNext(V3).  
3. **Deploy** MockUSDT (new).  
4. **Deploy** RaceInternalSwap(admin=V3, multisig=V3, …).  
5. **Deploy** RaceSwapController(V3, …).  
6. **Deploy** RaceIncomeVault → transferOwnership + V3 `acceptOwnership`.  
7. Pair create + V3 config (gateway/executor/feeExempt…).  

Script: `contracts/scripts/deploy-full-ecosystem-v3-testnet.js` (default DRY_RUN).

---

## 6. Redundant Contracts

| Item | Verdict |
|------|---------|
| RaceMultiSig **V2 + V3** | Intentional versions; **do not deploy both for one stack**. New stack → **V3 only**. Keep V2 for legacy ops. |
| RaceUSDTGateway + RaceSwapGatewayDirect + RaceSwapController | **Duplicates product surface**. Production = **Controller only**. |
| RaceInternalSwap + Controller | Complementary, not duplicate (vault vs router entry). |
| racesoin.sol vs RaceCoinNext | Legacy Ownable token — **redundant for new deploy**. |
| IncomeModule vs IncomeVault | Different jobs (RACE mint categories vs USDT income ledger). |
| V3GovernanceProbe | Test-only duplicate of “admin targets”. |

---

## 7. Recommended Final Architecture

### Can it work with only 3 contracts? (Token + Swap + Multisig)

**Not without losing required product/security boundaries:**

| Merge idea | Lost / risk |
|------------|-------------|
| Drop Vault | Lose signed USDT income ledger, team fee settlement, push-liquidity accounting — **required product layer for income** |
| Merge Token into Swap | Token fail-closed pair rules + Multisig mint caps mixed with Router/reentrancy surface — **high risk** |
| Merge Multisig into Token | Breaks reusable 3-of-5 root; rotation/emergency model tied to ERC20 — **anti-pattern** |

### Recommended

**Immediate go-live:** **EXISTING ARCHITECTURE SHOULD BE PRESERVED**  
= MultisigV3 + RaceCoinNext + RaceInternalSwap + RaceSwapController + RaceIncomeVault  
(5 bytecode units; Multisig already live).

**Optional later refactor (not ready today):** **4 CONTRACTS REQUIRED**  
= Multisig + Token + **RaceSwap** (merge InternalSwap+Controller) + IncomeVault — needs a dedicated rewrite PR, new tests, no silent merge.

**Not ready:** simplified **3-contract** (no Vault).

---

## 8. Security Findings

| Finding | Evidence | Severity |
|---------|----------|----------|
| Admin config on Token/Controller/Internal is Multisig-gated | `onlyMultisig` modifiers in `RaceCoin.sol`, `RaceSwapController.sol`, `RaceInternalSwap.sol` | OK |
| `setTradingMode` also callable by `tradingController` | `RaceCoin.sol` `setTradingMode` | OK if Controller Multisig-owned |
| `incomeMint` not Multisig — incomeModule | `RaceCoin.sol` `incomeMint` | OK if module Multisig-set |
| Direct Pair/Router SELL blocked when gateway set/unset | `_guardMarketTrade` | OK |
| BUY 0 / SELL 2 / transferFee default 0 / cap 4% | `BUY_FEE_BPS`, `SELL_FEE_BPS`, `transferFeeBps`, `MAX_TRANSFER_FEE_BPS` | OK |
| V2 48h vs V3 0 delay | `RaceMultiSigV2.TIMELOCK` vs `V3.TIMELOCK` | Use correct Multisig per stack |
| Deployer Vault owner until accept | Ownable2Step | Must complete handoff |
| InternalSwap `admin` must be V3 on new deploy | Prepared script sets both to V3 | OK if followed |
| Alternate gateways if mistakenly set as `tradeGateway` | USDTGateway/Direct exist in repo | Process risk — policy forbids |

---

## 9. Answers to numbered questions (short)

| # | Answer |
|---|--------|
| 1 | **8** new core untracked `.sol` (+ mocks/backup separate) |
| 2 | See §2.1 |
| 3 | InternalSwap, MultiSigV2, USDTGateway, IncomeModule, mocks, backup |
| 4 | SwapGatewayDirect, SwapController, MultiSigV3, V3 probe |
| 5 | RaceCoin.sol, RaceIncomeVault.sol, IPancakeRouter.sol, MockPancakeRouter.sol |
| 6 | Planned: CoinNext, Internal, Controller, Vault (+ MockUSDT); reuse V3 Multisig |
| 7 | Full V2 ecosystem + MultisigV3 + probes — preserve / reuse |
| 8 | Multisig roots admin; Controller = gateway/executor; Token enforces pair sells |
| 9 | 5 addresses in Multisig constructor; Testnet `TESTNET_MULTISIG_SIGNER_1..5` |
| 10 | **Most** admin yes `onlyMultisig`; exceptions: incomeModule mint, gateway `attributeSell`, Controller-as-tradingController mode |
| 11 | Yes: V2/V3 dual Multisig versions; two alternate gateways; legacy racesoin |
| 12 | Safely **4** only after merging Internal+Controller; **3** unsafe (drops Vault) |
| 13 | Merge risks: custody confusion, larger reentrancy surface, harder audits, fee/bypass bugs |

---

## 10. Final Verdict

# EXISTING ARCHITECTURE SHOULD BE PRESERVED

**Reason:** The audited new deployment path already separates Token, Internal vault, Controller façade, Multisig, and IncomeVault for clear security and fee/bypass reasons. A 3-contract collapse is **not** ready and would drop or dangerously merge the Vault / fail-closed token gateway model. A 4-contract target is a **future** merge of Internal+Controller only — not an overnight rename.

**STOP.** Awaiting your instructions. No deploy, no code changes, no V2 op execution performed in this audit.

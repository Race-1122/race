# RACE V3 — Complete Testnet Governance Migration Plan

**Status:** PREPARE ONLY — **not executed**  
**Date:** 2026-12-03  
**Chain scope:** BSC Testnet **97** only (no Mainnet)  
**STOP:** Await explicit approval before ecosystem deploy / ownership / liquidity moves

---

## 1. Architecture (V3 integration)

```mermaid
flowchart TB
  subgraph legacy [Legacy Testnet V2 stack PRESERVED]
    V2[RaceMultiSigV2 48h]
    Ops[Ops 0-21 pending]
    RaceV2[RaceCoinNext V2-bound]
    CtlV2[Controller V2]
    IntV2[InternalSwap V2]
    VaultV2[IncomeVault]
    V2 --> Ops
    RaceV2 --> V2
    CtlV2 --> V2
    IntV2 --> V2
  end

  subgraph next [New Testnet V3 stack PREPARED]
    V3[RaceMultiSigV3 TIMELOCK 0]
    RaceV3[RaceCoinNext NEW]
    CtlV3[Controller NEW]
    IntV3[InternalSwap NEW]
    VaultV3[IncomeVault NEW]
    PairV3[Pancake Pair NEW]
    ProbeDone[V3 already deployed]
    ProbeDone --> V3
    RaceV3 -->|immutable multisig| V3
    CtlV3 -->|immutable multisig| V3
    IntV3 -->|immutable multisig| V3
    VaultV3 -->|Ownable2Step owner| V3
    CtlV3 --> IntV3
    CtlV3 --> PairV3
    RaceV3 --> PairV3
  end
```

### Control model after new stack (future)

| Contract | Binding | Sensitive ops |
|----------|---------|----------------|
| RaceCoinNext (new) | `multisig` immutable = **V3** | fees, gateway, pair, bot, pause, mint paths |
| RaceSwapController (new) | `multisig` immutable = **V3** | pair, pancake flag, fee recipient, fullPause/unpause |
| RaceInternalSwap (new) | `multisig` immutable = **V3** | executor, fee recipient, reserves admin |
| RaceIncomeVault (new) | Ownable2Step → **V3** | pause/settlement admin after accept |
| RaceMultiSigV3 | Already live `0x9015684e…Cb4e` | 3-of-5, **TIMELOCK=0** → execute immediately |

Dependent contracts (**Controller / Internal / Vault**) have **no** internal 48h delay — delay lived only in Multisig V2. With V3, governance latency is **approval count only**.

### Critical code prerequisite (prepared)

`RaceCoinNext` constructor previously required **only** `RaceMultiSigV2` runtime codehash.  
**Prepared change:** accept **V2 or V3** codehash (tokenomics numbers unchanged).

---

## 2. Preserve legacy V2

| Item | Rule |
|------|------|
| Multisig V2 `0x69e463…6B92` | Keep |
| Ops **0–21** | **Do not cancel / do not execute** in this phase |
| Legacy RaceCoinNext / Controller / Internal / Vault / Pair | Leave as-is |
| `full-ecosystem-latest.json` | Remains V2 pointer; V3 stack uses `full-ecosystem-v3-*.json` |

---

## 3. New-stack deployment plan (Testnet only — not run yet)

**Gate:** `DRY_RUN=0` + `CONFIRM_V3_ECOSYSTEM_DEPLOY=YES` + `CONFIRM_TESTNET_DEPLOYMENT=YES`  
**Script:** [`contracts/scripts/deploy-full-ecosystem-v3-testnet.js`](../contracts/scripts/deploy-full-ecosystem-v3-testnet.js)  
**Default today:** `DRY_RUN=1` (plan file only).

### Order

1. Reuse existing **RaceMultiSigV3** (no second Multisig unless rotation required).
2. Deploy **RaceCoinNext(V3)** → 1M mint to V3; assert MAX=150M.
3. Deploy **MockERC20 USDT** (new mock preferred — avoid sharing V2 mock balances accidentally).
4. Deploy **RaceInternalSwap**(admin=deployer, multisig=V3, race, usdt, price).
5. Deploy **RaceSwapController**(V3, race, usdt, internal, Pancake router, feeRecipient, authSigner).
6. Deploy **RaceIncomeVault**(owner=deployer, …).
7. `createPair(race, usdt)` on Pancake Testnet factory.
8. V3 immediate config ([`queue-multisig-v3-ecosystem-config.js`](../contracts/scripts/queue-multisig-v3-ecosystem-config.js)):
   - `setQuoteToken`, `setFeeExempt(controller/internal)`, `setTradeGateway`, `setTradingController`
   - `internal.setExecutor`, `setFeeRecipient`
   - `setOfficialPair` (token + controller), `setPancakeEnabled(true)`, pair feeExempt
   - Vault `transferOwnership(V3)` + V3 `acceptOwnership`
9. Seed **new** Internal reserves (`depositBoth`) and **new** Pancake LP — **do not drain V2 LP**.
10. Run integration matrix (BUY 0% / SELL 2%, bypass, bot, emergency).

### Tokenomics (must hold)

| Rule | Value |
|------|-------|
| MAX_SUPPLY | 150,000,000 |
| INITIAL_MINT | 1,000,000 to Multisig |
| BUY | 0% |
| SELL | 2% USDT (200 bps) |
| transferFeeBps | default 0; cap 400 bps (4%) |
| Internal vs Pancake liquidity | Separate pools / accounting |

---

## 4. Token holder + liquidity migration plan

### Reality check

Legacy Testnet RACE is a **different contract address** than the new RaceCoinNext. Balances do **not** auto-move.

### Recommended Testnet holder path

1. **Snapshot** legacy token balances + InternalVault user positions + LP token balances (off-chain CSV + block number).
2. **Announce** dual-stack window: V2 stack frozen for UX; V3 stack is the active Testnet product.
3. **Optional faucet/migration helper** (Testnet only): signed claim or Multisig-funded transfer of **new** RACE 1:1 for snapshotted holders — **requires separate approval** (new script not deployed here).
4. **Do not** bridge Mainnet; **do not** move Mainnet liquidity.
5. Legacy Pancake LP: leave in place or document “deprecated pair”; new pair gets **fresh** Testnet liquidity only.
6. Frontend/env: point Testnet UI to `full-ecosystem-v3-latest.json` addresses only after go-live approval.

### Liquidity separation

| Pool | Source |
|------|--------|
| InternalVault V3 | New USDT mint + V3 Multisig RACE transfer → `depositBoth` |
| Pancake LP V3 | New `addLiquidity` on new pair |
| V2 Internal / V2 Pair | Untouched |

---

## 5. Rollback & emergency recovery

| Scenario | Action |
|----------|--------|
| V3 ecosystem deploy incomplete / bad config | Abandon new addresses; keep using V2 stack; do not overwrite V2 manifests |
| Bad gateway/fee on V3 stack | V3 3-of-5 immediate `setTradeGateway` / `setFeeBps(0)` / `fullPause` |
| Signer key compromise | V3 `submitSignerRotation` (immediate after 3) |
| Need to halt new stack | V3 → Controller `fullPause` or Emergency pause path |
| Need to halt legacy V2 stack | Existing V2 emergency pause (immediate) / timelocked unpause still 48h on V2 |
| Rollback product UX | Point env back to V2 `full-ecosystem-latest.json` |

**No** automatic cancel of V2 ops 0–21 as part of rollback.

---

## 6. Testnet integration test plan (post-approval)

1. Deploy dry-run → live deploy with gates.  
2. Assert `race.multisig()==V3`, `TIMELOCK==0`, supply checks.  
3. Immediate 3-of-5 wiring (no `time.increase`).  
4. Internal BUY fee 0% + SELL fee exactly 2% USDT (balance math + txs).  
5. Pancake BUY/SELL same fee policy; LP separate from Internal reserves.  
6. Direct pair transfer blocked when gateway set.  
7. transferFee OFF then ON (≤4%).  
8. Bot / cooldown / circuit.  
9. EMERGENCY + FULL_PAUSE + recover.  
10. Vault owner == V3; unauthorized mint/governance fail.  
11. Confirm V2 ops still pending unchanged.

---

## 7. Exact files / functions requiring changes

| File | Function / area | Change type | Status |
|------|-----------------|-------------|--------|
| [`contracts/src/RaceCoin.sol`](../contracts/src/RaceCoin.sol) | `constructor` multisig codehash | Accept V2 **or** V3 | **Prepared** |
| [`contracts/src/RaceMultiSigV3.sol`](../contracts/src/RaceMultiSigV3.sol) | whole | Already deployed Testnet | Live |
| [`contracts/src/RaceSwapController.sol`](../contracts/src/RaceSwapController.sol) | constructor `multisig_` | Pass V3 address (no code change required) | Ready |
| [`contracts/src/RaceInternalSwap.sol`](../contracts/src/RaceInternalSwap.sol) | constructor `multisig_` | Pass V3 | Ready |
| [`contracts/src/RaceIncomeVault.sol`](../contracts/src/RaceIncomeVault.sol) | `transferOwnership` / `acceptOwnership` | V3 accepts | Ready |
| [`contracts/scripts/deploy-full-ecosystem-v3-testnet.js`](../contracts/scripts/deploy-full-ecosystem-v3-testnet.js) | new | Dry-run default | **Prepared** |
| [`contracts/scripts/queue-multisig-v3-ecosystem-config.js`](../contracts/scripts/queue-multisig-v3-ecosystem-config.js) | new | Gated immediate config | **Prepared** |
| [`contracts/test/RaceCoinNextV3Multisig.test.js`](../contracts/test/RaceCoinNextV3Multisig.test.js) | new | Local V3 binding + immediate fee | **Prepared** |
| V2 deploy/queue scripts | comments | Keep V2 48h semantics | Leave V2 behavior |
| Frontend / Laravel `.env` Testnet keys | addresses | Point to V3 stack **after** go-live | Not now |

### Hidden 48h audit (dependent contracts)

| Location | Finding |
|----------|---------|
| RaceCoin / Controller / Internal / Vault | **No** 48h sleep — only `onlyMultisig` |
| RaceMultiSigV2 | Still 48h (legacy) |
| RaceMultiSigV3 | TIMELOCK=0 |
| Old scripts (`queue-multisig-testnet-config.js`, wait/eta pipelines) | Still document V2 48h — **do not use for V3 stack** |

---

## 8. Local verification before approval

```bash
cd contracts
npx hardhat test test/RaceCoinNextV3Multisig.test.js test/RaceMultiSigV3.test.js
DRY_RUN=1 npx hardhat run --network bscTestnet scripts/deploy-full-ecosystem-v3-testnet.js
```

---

## 9. STOP

- No new ecosystem deploy executed in this phase (dry-run / prepare only).  
- No ownership transfer of live contracts.  
- No liquidity moved.  
- No Mainnet txs.  
- V2 ops 0–21 preserved.  

**Awaiting your review and explicit go-live command** to set `DRY_RUN=0` + `CONFIRM_V3_ECOSYSTEM_DEPLOY=YES`.

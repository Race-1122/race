# RACE — Automatic USDT Distribution — Final Security Audit

**Date:** 2026-12-03  
**Scope:** BUY-side USDT distribution on `RaceSwapController` + prepaid credit on `RaceInternalSwap`  
**Deploy:** **NOT DEPLOYED**  
**V2 Multisig ops 0–21:** **untouched**

---

## 1. Executive summary

Automatic BUY USDT distribution is implemented in **RaceSwapController**, with InternalSwap reserve-safe prepaid BUY. Default is **disabled** (safe legacy). Percentages are **not hardcoded** — Multisig must configure exact 10000 bps. RACE out uses **liquidity/netSwap USDT only**. Full Hardhat suite: **384 PASS**. No Testnet/Mainnet broadcast performed.

| Area | Verdict |
|------|---------|
| Implementation complete (contracts) | **PASS** |
| Tests | **PASS** (384) |
| Admin UI / DB workflow | **PASS** (proposal + calldata; not on-chain writer) |
| Live chain activation | **NOT DEPLOYED** |
| Slither | **NOT TESTED** |
| V2 ops preserved | **PASS** |

---

## 2. Architecture diagram

```
User BUY
   │
   ▼
RaceSwapController ──(Multisig V3 config)── distributionEnabled + bps/wallets
   │
   ├─ distribute cats 1–5 ──► Treasury / Trading / Referral / Expense / Validator
   │
   └─ CAT_LIQUIDITY (netSwapUsdt)
         ├─ buyInternal ──► RaceInternalSwap.swapBuyPrepaidFor
         │                    (reserveUsdt += net; RACE out from net)
         └─ buyPancake  ──► Pancake Router (swap only; not LP add)
```

---

## 3. Contract-by-contract changes

### RaceSwapController

- Added categories, `distributionEnabled`, `_distributionBps`, `_distributionWallets`.
- Multisig: `setDistributionConfig`, `setDistributionWallet`, `setDistributionEnabled`.
- Views: `getDistributionConfig`, `getDistributionWallets`, `previewBuyDistribution`.
- `quoteInternalBuy` uses net swap USDT when enabled.
- `buyInternal` / `buyPancake` atomic split; SELL untouched.

### RaceInternalSwap

- `swapBuyPrepaidFor(user, usdtCredited, minRaceOut)` — executor only; requires `balance >= reserveUsdt + usdtCredited`; credits reserve; BUY fee 0; transfers RACE.

### RaceCoinNext / RaceIncomeVault / Multisig

- **Unchanged** in this feature (tokenomics locked). Controller still Multisig-gated.

---

## 4. USDT flow diagram

```
grossUsdt (user)
   │
   ├── amounts[1..5] → safeTransfer(wallets)
   └── amounts[0] = netSwapUsdt
          │
          ├─ Internal: Controller → InternalSwap balance + reserveUsdt++
          └─ Pancake: Controller → Router swap → RACE to user
```

---

## 5. Distribution calculation examples

Approved deposit cycle (not live until Multisig sets it): bps = `[5500,2000,1000,0,1000,500]`, gross = 1000 USDT.

| Category | BPS | USDT |
|----------|----:|-----:|
| Liquidity | 5500 | 550 |
| Treasury | 2000 | 200 |
| BTC, Crypto & Forex | 1000 | 100 |
| Referral (reserved) | 0 | 0 |
| Personal expenses | 1000 | 100 |
| Validators | 500 | 50 |
| **Total** | **10000** | **1000** |

At price 1:1, Internal RACE out = **550** (liquidity slice only, not full 1000).

---

## 6. Admin dashboard workflow

1. Open `/admin/distribution-settings` → Orchid screen.
2. Enter BPS (sum 10000) + wallets (liq = 0x0).
3. Save proposal → DB stores calldata (`RaceDistributionCalldata`).
4. Signers submit/confirm/execute on **Multisig V3** targeting Controller.
5. Refresh / read `getDistributionConfig` on-chain (source of truth).

Website **cannot** enable distribution without Multisig.

---

## 7. Multisig security

- Config functions `onlyMultisig`.
- Tests use **RaceMultiSigV3** (3-of-5, TIMELOCK=0).
- Liquidity wallet locked to `address(0)`.
- Duplicate / zero wallets rejected.
- Enable requires liquidity bps > 0 and valid sum.
- No unrestricted owner.
- Deployer cannot bypass Multisig after construct.

---

## 8. Reserve accounting verification

| Check | Verdict |
|-------|---------|
| Prepaid path requires `usdtBal >= reserveUsdt + credit` | **PASS** (code + test) |
| `reserveUsdt` increments by net only | **PASS** |
| Actual vault USDT rises by net | **PASS** |
| No double credit of same USDT | **PASS** (single prepaid credit) |

---

## 9. Threat model

| Threat | Mitigation |
|--------|------------|
| Admin sets hostile % via website | Website has no on-chain power |
| Liquidity redirected to EOA | `wallets[0]` forced zero; code routes liq |
| Partial distribution | Atomic tx; any transfer fail reverts |
| Distribute on SELL | Not called on sell paths |
| Insolvent vault (RACE from full gross) | Quote from netSwap only |
| Pair sell fee bypass | Unchanged token gateway guards |
| FoT USDT underpay | Internal pull path still exact; prepaid checks balance cover |

---

## 10. Reentrancy review

- Controller + InternalSwap: `nonReentrant` on BUY/SELL/prepaid.
- Effects: reserves updated before RACE transfer in prepaid path.
- External calls: SafeERC20 + router after split.

**Verdict:** **PASS** (pattern review + existing guards).

---

## 11. Access-control review

| Actor | Power |
|-------|-------|
| Multisig | Distribution config/enable, all prior admin |
| Executor (Controller) | `swapBuyPrepaidFor` |
| Website admin | DB proposal only |
| User | BUY/SELL entrypoints |

**Verdict:** **PASS**

---

## 12. Failure and rollback

- Any category transfer / prepaid / router failure → full revert.
- After revert, Controller should hold 0 leftover USDT (tested on pancake slippage).
- Disable distribution via Multisig to restore legacy BUY.

---

## 13. Test results

See `docs/RACE_DISTRIBUTION_TEST_REPORT.md` — **384 PASS** full suite.

---

## 14. Static analysis

**Slither:** **NOT TESTED** (tooling not confirmed in this environment).

---

## 15. Known limitations

1. Live Testnet Controller at `0xce99…` is **old bytecode** until redeployed with this source.
2. Example BPS in admin form are **UI defaults only**, not on-chain until Multisig executes.
3. Failed ERC20 sink (reverting token receiver) not fully simulated with standard MockERC20 EOAs — **PARTIAL**.
4. Pancake “liquidity” slice goes to **Router swap**, not `addLiquidity` — by design (separate from InternalSwap LP).
5. Member Swap.jsx preview UI not deeply rewired to `previewBuyDistribution` in this pass — backend/Orchid + contracts done; frontend quote UX follow-up recommended before enablement.

---

## 16. Remaining deployment requirements

1. Explicit approval to deploy new Controller/InternalSwap bytecode (or full V3 stack) on Testnet 97.
2. Multisig-approved **exact** BPS + wallets (do not invent).
3. Wire `setExecutor`, feeExempt, gateway as before.
4. Run on-chain smoke BUY after enable.
5. Do **not** execute/cancel V2 ops 0–21.

DRY_RUN artifact: `contracts/deployments/bscTestnet/buy-distribution-dry-run-plan-latest.json`

---

## 17. Final readiness verdict

# PARTIAL — CODE + TESTS READY; NOT DEPLOYED

| Gate | Verdict |
|------|---------|
| Smart contract implementation | **PASS** |
| Hardhat tests | **PASS** |
| Admin Multisig workflow UI | **PASS** |
| Economic percentages approved | **NOT** (intentionally unconfigured) |
| Testnet feature live | **NOT DEPLOYED** |
| Mainnet | **NOT DEPLOYED** |

**STOP.** Await explicit approval before any broadcast, redeploy, or Multisig config enablement.

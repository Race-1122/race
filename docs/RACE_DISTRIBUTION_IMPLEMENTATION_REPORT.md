# RACE — Automatic BUY USDT Distribution — Implementation Report

**Date:** 2026-12-03  
**Deploy:** **NOT DONE** (DRY_RUN plan only). V2 ops 0–21 untouched.

---

## 1. Selected RACE payout formula (economic model)

When `distributionEnabled == false` (default):

- Legacy behavior: **100%** of user USDT goes into the swap path.
- Internal: `swapBuyFor` pulls full gross from user.
- Pancake: Router swaps full gross.

When `distributionEnabled == true`:

| Symbol | Meaning |
|--------|---------|
| `grossUsdt` | User payment |
| `amounts[i]` | `floor(gross * bps[i] / 10000)`; remainder dust → **last category with bps > 0** (no silent arbitrary wallet) |
| `netSwapUsdt` | `amounts[CAT_LIQUIDITY]` |

### Approved deposit distribution cycle (Multisig config; not hardcoded)

| Category | BPS | % |
|----------|-----|---|
| Liquidity | 5500 | 55% |
| Treasury | 2000 | 20% |
| BTC, Crypto & Forex | 1000 | 10% |
| Referral (reserved) | 0 | 0% |
| Personal expenses | 1000 | 10% |
| Validators | 500 | 5% |

Sum = 10000. On-chain only after Multisig `setDistributionConfig` + `setDistributionEnabled(true)`.
| `RACE out` | Quoted **only from `netSwapUsdt`** |

**Consequences:**

- User does **not** receive RACE as if full gross stayed in the vault.
- UI must show `previewBuyDistribution` / `quoteInternalBuy` (already net-aware) before confirm.
- Liquidity category is **not** a redirectable EOA: `wallets[0]` must be `address(0)`.
  - Internal BUY → USDT credit to `RaceInternalSwap.reserveUsdt` via `swapBuyPrepaidFor`.
  - Pancake BUY → same liquidity slice sent to Pancake Router (not Pancake LP add; not InternalSwap).
- Categories 1–5 transfer USDT to Multisig-configured wallets in the **same tx**.
- SELL path unchanged (2% USDT fee). No double distribution.

**Percentages:** left **unconfigured** until Multisig sets them. Enabling without valid config reverts.

---

## 2. Files created

| Path | Role |
|------|------|
| `contracts/test/RaceBuyDistribution.test.js` | Hardhat coverage for distribution |
| `contracts/scripts/dry-run-buy-distribution-plan.js` | DRY_RUN plan writer |
| `contracts/deployments/bscTestnet/buy-distribution-dry-run-plan-latest.json` | Plan artifact |
| `app/Support/RaceDistributionCalldata.php` | Multisig calldata helper |
| `app/Models/RaceBuyDistributionProposal.php` | DB proposal model |
| `database/migrations/2026_12_03_104700_create_race_buy_distribution_proposals_table.php` | Proposals table |
| `app/Orchid/Screens/Data/AdminBuyDistributionScreen.php` | Admin UI screen |
| `resources/views/orchid/buy-distribution-settings.blade.php` | Admin view |
| `docs/RACE_DISTRIBUTION_IMPLEMENTATION_REPORT.md` | This file |
| `docs/RACE_DISTRIBUTION_TEST_REPORT.md` | Test report |
| `docs/RACE_AUTOMATIC_USDT_DISTRIBUTION_FINAL_AUDIT.md` | Final audit |

## 3. Files modified

| Path | Change |
|------|--------|
| `contracts/src/RaceInternalSwap.sol` | Added `swapBuyPrepaidFor` |
| `contracts/src/RaceSwapController.sol` | Distribution config + BUY split for internal/pancake |
| `routes/platform.php` | Admin distribution routes |
| `routes/web.php` | `/admin/distribution-settings` redirect |
| `app/Orchid/PlatformProvider.php` | Menu entry |

## 4. Contracts changed

- **RaceSwapController** — distribution state, Multisig setters, `buyInternal`/`buyPancake` split, events, previews.
- **RaceInternalSwap** — `swapBuyPrepaidFor` for prepaid USDT + reserve credit + RACE out.

**Not used as production gateway:** `RaceUSDTGateway`, `RaceSwapGatewayDirect`.

## 5. Frontend / backend

- Orchid page: `platform.admin.distribution-settings` (+ alias `platform.data.buy-distribution`).
- Public path redirect: `/admin/distribution-settings`.
- Admin saves **DB proposals + calldata only**; cannot write on-chain config.
- Migration for `race_buy_distribution_proposals` (display/workflow).

## 6. BUY transaction flow (enabled)

```
User → buyInternal/buyPancake
  → pull gross USDT to Controller
  → _distributeBuyUsdt (pay cats 1–5)
  → netSwapUsdt = liquidity slice
  → Internal: transfer USDT to vault + swapBuyPrepaidFor
     OR Pancake: router.swapExactTokensForTokens(netSwapUsdt)
  → emit BuyUsdtDistributed + Bought*
```

## 7. Multisig workflow

1. Admin prepares BPS + wallets (sum 10000, wallet[0]=0).
2. Calldata: `setDistributionConfig` then `setDistributionEnabled(true)`.
3. Target = RaceSwapController; submit via existing **RaceMultiSigV3** (`TIMELOCK=0`).
4. 3-of-5 confirm → execute.
5. Read back `getDistributionConfig()`.

**Reuse V3 Multisig** — no new Multisig deploy in this work. Live V2 ops preserved.

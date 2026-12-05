# RACE Income Method — Coin Only (No USDT)

**Date:** 2026-12-03  
**Rule:** Member income **sirf RACE** mein milegi. USDT income payout **nahi**.

## Canonical contract

| Use | Contract |
|-----|----------|
| **YES — production income** | `RaceIncomeModule` → mints real RACE on withdraw |
| **NO — not for member income** | `RaceIncomeVault` (USDT ledger) |

## Flow

1. Multisig: `setIncomeModule(module)` on RaceCoin  
2. Multisig: `setPoster(backend, true)` on Module  
3. Backend: `creditIncome(...)` **or** stake unlock release (below) — virtual RACE  
4. User: `withdraw(amount, kind)` — **RACE mint** to wallet  

Kinds (1–6): Staking, Referral, ROI, Leadership, Royalty, TeamRewards  

Caps: income bucket ~118.4M RACE + MAX_SUPPLY 150M (enforced in RaceCoin).

## Stake / lock unlock release (RACE)

Jab user ka **lock time complete** ho:

- On-chain locked/staked RACE jo release hui  
- **Plus** internal component stake RACE jo release hui  

Backend / indexer check karke poster call kare:

`creditStakeUnlockRelease(user, onChainAmount, internalComponentAmount, stakeId, releaseIndex, eventId)`

- Dono amounts **RACE** (18 decimals); ek 0 ho sakta hai, total > 0  
- Claimable mein add (mint **nahi**)  
- Har `stakeId + releaseIndex` ek baar hi  
- User baad mein `withdraw` → utne RACE wallet mein  

Event: `StakeUnlockReleased` (on-chain + internal breakdown audit ke liye).

## Mainnet-prep ops (Multisig only on Module)

- `setPosters` — batch poster allowlist  
- `reduceClaimable` — galat unclaimed credit hatao (wallet RACE nahi chheen sakte)  
- `rescueERC20` — galat bheje hue tokens  
- `batchCreditIncome` — multi-user same-day credit  
- `isWired` / `getIncomeStatus` — RaceCoin pe module set hai ya nahi  

Detail: `docs/RACE_INCOME_MAINNET_READY.md` (deploy later — no auto go-live).

## Not used for this method

- `RaceIncomeVault.depositLiquidity` / `creditIncome` / `withdraw` (USDT)  
- Any “net USDT after admin/team fee” payout for member income  

Swap BUY still uses USDT (trading). That is **not** income.

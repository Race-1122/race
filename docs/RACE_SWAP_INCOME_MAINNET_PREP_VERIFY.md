# RACE — Swap + Internal + Income Mainnet Prep Verify

**Date:** 2026-12-03  
**Deploy:** **NOT DONE** (verify + harden only)

## Scope

| Contract | Role |
|----------|------|
| `RaceSwapController` | User entry, auth, distribution, pause, future Pancake |
| `RaceInternalSwap` | Vault liquidity, price, BUY 0% / SELL 2% |
| `RaceIncomeModule` | **Production income — RACE only** (credit → mint) |
| `RaceIncomeVault` | USDT vault — **NOT** used for member income (product = coin only) |

## Gaps found & fixed this pass

| Gap | Fix |
|-----|-----|
| Controller SELL quote ignored sell-burn | `quoteInternalSell` + `sellInternal` now use `sellBurnPreview` when Internal is burn market |
| IncomeVault no public EIP-712 domain | Added chain-aware `DOMAIN_SEPARATOR()` |
| IncomeVault no fee preview for UI/backend | Added `previewWithdrawalFees` |
| IncomeVault no stuck non-USDT rescue | Added `rescueERC20` (blocks `incomeToken`) |
| IncomeModule withdraw always minted `KIND_OTHER` | `withdraw(amount, kind)` — kind 1..6 required |
| InternalSwap no single ops status read | Added `getLiquidityStatus()` |

## Locked business (must not change at deploy)

- BUY fee 0% · SELL 2% USDT  
- BUY distribution **55 / 20 / 10 / 10 / 5** (no Referral)  
- Sell-burn default 1% / 4 Cr cap (Multisig market register)  
- Pancake default **OFF**  
- Tokenomics locked (150M / etc.) — untouched  

## Pre-mainnet checklist (manual after GO)

1. Deploy RaceCoin(multisigV3=`0xd656…`)  
2. Deploy RaceInternalSwap(admin=owner, multisig=V3, race, USDT, price)  
3. Deploy RaceSwapController(V3, race, USDT, internal, router, feeRecipient, authSigner)  
4. Multisig: Internal `setExecutor(controller)`  
5. Multisig: RaceCoin `setTradeGateway(controller)`, `setSellBurnMarket(internal,true)`  
6. Owner: `addLiquidity` · Multisig: `setPriceUsdtPerRace`  
7. Deploy **RaceIncomeModule** + Multisig RaceCoin `setIncomeModule` + `setPoster`  
8. Do **not** deploy RaceIncomeVault for member income (RACE-only rule)  
9. Multisig: distribution wallets + `setDistributionEnabled(true)` when ready  

## Verdict

**CODE READY for Mainnet prep** — critical missing functions added; suites green on this pass.

## Income Module + Vault hardening (follow-up)

| Gap | Fix |
|-----|-----|
| Module: no batch credit / poster batch / wiring check | `batchCreditIncome`, `setPosters`, `isWired`, unlock used views |
| Module: no Multisig unclaimed correction / stuck rescue | `reduceClaimable` (unclaimed only), `rescueERC20` |
| Vault: unused pending stuck forever | `withdrawPendingLiquidity` (owner/Multisig) |
| Vault: no solvency / excess dust path | `getVaultStatus`, `totalOutstanding`, `rescueExcessIncomeToken` |

See `docs/RACE_INCOME_MAINNET_READY.md`. **Deploy later — not authorized by this doc.**  
**Do not deploy until explicit GO.**

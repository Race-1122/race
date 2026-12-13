# RACE V3 — BSC Mainnet Deploy Report

**Date:** 2026-12-03  
**Chain:** BSC Mainnet (56)  
**Status:** Contracts **deployed**. Multisig **wiring pending** (3-of-5).

## Addresses

| Contract | Address |
|----------|---------|
| RaceMultiSigV3 (reuse) | `0xd656Aba082159dC68E15F6Dabc07A8184edc4A39` |
| RaceCoin | `0xd1ae6d32e57edc607dAE2C330952069c419bAe5E` |
| RaceInternalSwap | `0x56Abe9ba291DD2E433D5514032C935071B0dA818` |
| RaceSwapController | `0x1cc4657c30D6ADCe1e0E9F73EC4C72e54578b57e` |
| RaceIncomeModule | `0x0bF6b1710B44422BAa098618e8258Cf094Bf8e5e` (settleTo; previous `0x45bd…` superseded) |

USDT: `0x55d398326f99059fF775485246999027B3197955`  
Router: `0x10ED43C718714eb63d5aA57B78B54704E256024E`  
Fee / auth signer: `0x568B11c83A104c81c70cde58cCdbF4aa9c97b225`  
Internal price: **0.05 USDT / RACE**  
RaceIncomeVault: **not deployed** (RACE-only income)

Artifact: `contracts/deployments/mainnet/v3-ecosystem-latest.json`

## Next (Multisig 3-of-5)

1. RaceCoin: `setIncomeModule`, `setTradeGateway(controller)`, `setTradingController`, `setSellBurnMarket(internal,true)`, `setFeeExempt` controller+internal  
2. InternalSwap: `setExecutor(controller)`, `setFeeRecipient`  
3. IncomeModule: `setPoster(backend, true)`  
4. Admin: `addLiquidity` when ready  
5. BscScan verify (optional)

Until wiring: swaps / income mint **not** production-ready.

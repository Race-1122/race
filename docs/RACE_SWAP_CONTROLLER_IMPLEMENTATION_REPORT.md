# RaceSwapController + Emergency Protected Trading — Implementation Report

**Date:** 2026-12-03  
**Deploy:** Not performed. No production transactions.

## Files modified

| File | Change |
|---|---|
| `contracts/src/RaceCoin.sol` | `tradingMode` NORMAL/EMERGENCY/FULL_PAUSE; pair block in EMERGENCY; `tradingController`; `setTradingMode` |
| `contracts/src/RaceInternalSwap.sol` | BUY 0% / SELL 2% locked; `executor`; `swapBuyFor`/`swapSellFor`; executor may pause |
| `contracts/src/RaceSwapGatewayDirect.sol` | Reject buy/sell unless token `MODE_NORMAL` |
| `config/blockchain.php` | `swap_controller`, `internal_swap`, `swap_auth_private_key` |
| `app/Services/Blockchain/SwapTradeAuthService.php` | **New** EIP-712 auth issuer |
| `app/Services/Blockchain/BlockchainContractPayload.php` | Expose controller addresses |
| `app/Http/Controllers/SwapController.php` | `authorizeTrade`; mode + controller props |
| `routes/web.php` | `swap.authorize_trade` |
| `resources/js/lib/web3RaceSwapController.js` | **New** controller calldata helpers |
| `resources/js/Pages/Swap.jsx` | Mode label, Internal/Pancake route, controller path |

## New contracts

| Contract | Path |
|---|---|
| `RaceSwapController` | `contracts/src/RaceSwapController.sol` |
| Tests | `contracts/test/RaceSwapController.test.js` |
| Signer script | `contracts/scripts/sign-swap-auth.js` |

**Not modified:** `RaceMultiSigV2.sol` (reuse `submitEmergencyPause` → controller.`pause()`). No Proxy/UUPS. Tokenomics constants unchanged.

## Key functions

**Token:** `setTradingController`, `setTradingMode`, `pause`→FULL_PAUSE, EMERGENCY pair revert `"RACE: emergency external"`.

**Controller:** `pause` (EMERGENCY), `unpause` (NORMAL), `fullPause`, `buyInternal`/`sellInternal` (EIP-712), `buyPancake`/`sellPancake` (0%/2%), `setAuthSigner`, `setFeeRecipient`, `setOfficialPair`.

**InternalSwap:** `SELL_FEE_BPS=200`, `BUY_FEE_BPS=0`, `setExecutor`, `swapBuyFor`/`swapSellFor`.

## Mode behaviour

| Mode | How | Effect |
|---|---|---|
| NORMAL | Default / `controller.unpause` (48h) | Pancake + Internal |
| EMERGENCY | V2 `submitEmergencyPause(controller)` → `pause()` | Pair trades revert; pancake flag off; Internal + EIP-712 OK; **token `paused=false`** |
| FULL_PAUSE | Timelocked `controller.fullPause()` | Token FULL_PAUSE + internal pause + pancake off |

## Fee policy

- BUY: **0%** (Internal + Pancake controller paths).
- SELL: **2% USDT of gross** (Internal vault + Pancake controller).
- Direct Pair in EMERGENCY: **blocked** at token. In NORMAL, open-pair still bypasses gateway fee unless users use the controller (documented residual risk until product disables open pair).

## Deployment requirements (not executed)

1. Deploy `RaceInternalSwap` (or reuse) with Multisig + price.
2. Deploy `RaceSwapController(multisig, race, usdt, internal, router, feeRecipient, authSigner)`.
3. Multisig (48h): `race.setTradingController(controller)`, `setTradeGateway(controller)`, `internal.setExecutor(controller)`, `setFeeExempt(internal)`, controller `setOfficialPair`, fund vault reserves.
4. Env: `RACE_SWAP_CONTROLLER`, `RACE_INTERNAL_SWAP`, `RACE_SWAP_AUTH_PRIVATE_KEY` (matches `authSigner`).
5. Frontend build after Swap.jsx change.

## Migration

- **Existing RaceCoinNext on-chain without `tradingMode`:** must **redeploy token** (or new token) to get EMERGENCY pair blocking. Storage layout added fields after `paused` — incompatible with already-deployed RaceCoinNext if any.
- Legacy personal_sign login unchanged.
- `RaceSwapGatewayDirect` remains for six-wallet experiments; unified fee path is **Controller**.

## Test results

```
npx hardhat compile          → success
npx hardhat test (full)      → 337 passing, 0 failing
RaceSwapController suite     → 5/5 passing
```

Verified in tests: Normal Internal 0%/2%; Normal Pancake 0%/2%; EMERGENCY direct pair fail; unauthorized/replay/expiry auth fail; authorized Internal in EMERGENCY; FULL_PAUSE stops swaps; Internal independent of Pancake LP.

## Remaining security risks

1. NORMAL open-pair Pancake Router still bypasses 2% if users avoid Controller.
2. Auth signer hot-key compromise → forged Internal auths until Multisig rotates `authSigner` (48h).
3. InternalSwap anti-bot can soft-fail (`return 0`); Controller now requires `usdtOut/raceOut > 0`.
4. No mainnet fork / Slither in this run.
5. UI still has legacy direct-router fallback when controller unset.
6. PHP `tradingMode` eth_call depends on RPC; defaults to 0 if RPC fails.

## Does existing token need redeploy?

**Yes**, for EMERGENCY pair-level blocking and `tradingController` / `tradingMode` — these are new RaceCoinNext state and logic. Fresh deploy + Multisig wiring required before claiming live Emergency Protected Trading.

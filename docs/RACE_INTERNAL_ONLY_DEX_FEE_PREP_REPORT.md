# RACE — Internal Swap Active + Pancake Future-Ready (USDT Fee)

**Date:** 2026-12-03  
**Deploy / txs:** **NOT DEPLOYED** · no funds moved · V2 ops untouched

---

## Status labels

| Item | Status |
|------|--------|
| Internal-only operating mode (`pancakeEnabled=false` default) | **IMPLEMENTED** + **TESTED** |
| Future Pancake SELL USDT fee (configurable bps + recipient) | **IMPLEMENTED** + **TESTED** |
| Multisig-only DEX knobs | **IMPLEMENTED** + **TESTED** |
| Direct pair/router SELL bypass blocked via token gateway | **IMPLEMENTED** + **TESTED** (when `tradeGateway` set) |
| Live Testnet / Mainnet activation | **NOT DEPLOYED** |
| Pancake liquidity / DEX go-live | **NOT IMPLEMENTED** as activation (intentionally disabled) |

---

## Files changed

| File | Change |
|------|--------|
| `contracts/src/RaceSwapController.sol` | Default Pancake off; `pancakeSellFeeBps` + `setPancakeSellFeeBps`; `unpause` no longer auto-enables Pancake; `sellPancake` uses mutable USDT fee from actual proceeds |
| `contracts/test/RaceSwapController.test.js` | Default-off assert; enable Pancake only where needed |
| `contracts/test/RaceBuyDistribution.test.js` | Enable Pancake before pancake distribution tests |
| `contracts/test/RaceInternalOnlyDexFeePrep.test.js` | **New** scope tests |
| `app/Support/RaceDexFeeCalldata.php` | **New** Multisig calldata helper (display/proposals only) |
| `docs/RACE_INTERNAL_ONLY_DEX_FEE_PREP_REPORT.md` | This report |

**Not changed:** RaceCoin tokenomics, InternalSwap SELL fee (locked 2%), RaceIncomeVault, Multisig contracts, V2 ops.

---

## Current active route

- **Active:** `buyInternal()` / `sellInternal()` → `RaceInternalSwap`
- **Inactive:** `buyPancake()` / `sellPancake()` until Multisig `setPancakeEnabled(true)`
- Default: `pancakeEnabled = false`

## Current PancakeSwap status

**DISABLED** by default. Fee/recipient/bps can be configured without enabling trading.

## Future USDT fee mechanism

When Multisig later enables Pancake:

1. User calls `sellPancake` (Controller gateway).
2. Router returns **actual USDT** to Controller (`usdtGross`).
3. `feeUsdt = usdtGross * pancakeSellFeeBps / 10000` (default 200 = 2%, cap **1000** = 10%).
4. Fee → `feeRecipient` via `safeTransfer`; net → user.
5. Failed fee transfer → **whole tx reverts**.
6. Pancake **BUY** remains `BUY_FEE_BPS = 0` (no USDT skim on buy input).

**Not** collected via ERC-20 transfer hooks / RACE amount estimates.

### Multisig configuration functions

| Function | Purpose |
|----------|---------|
| `setPancakeSellFeeBps(uint256)` | DEX USDT SELL fee % (bps), ≤ `MAX_PANCAKE_SELL_FEE_BPS` |
| `setFeeRecipient(address)` | USDT fee wallet (non-zero, not controller) |
| `setPancakeEnabled(bool)` | Explicit DEX on/off (enable requires pair + fee recipient) |
| `setOfficialPair` / `setRouter` | Existing pair/router wiring |

Website: `RaceDexFeeCalldata` prepares calldata only — **no** on-chain admin bypass.

InternalSwap `SELL_FEE_BPS` / `setSwapFeeBps` / vault `feeRecipient` remain **independent**.

---

## Tests

```
391 passing (full Hardhat suite)
```

Scope coverage:

1. Internal BUY/SELL — **PASS**  
2. Internal reserves — **PASS**  
3. Pancake disabled by default — **PASS**  
4. DEX settings Multisig-only — **PASS**  
5. Future DEX fee in USDT — **PASS** (when enabled in test)  
6. Fee only to configured recipient — **PASS**  
7. Failed / impossible DEX sell reverts — **PASS**  
8. Direct pair/router bypass prevented with gateway — **PASS**  
9. Internal unaffected by DEX fee knobs — **PASS**  
10. `unpause` does not auto-enable Pancake — **PASS**

---

## Security limitations

1. **Ordinary ERC-20 hooks cannot take USDT from Pancake pair trades** — fee is enforced only on Controller `sellPancake` path. Direct pair/router SELL is blocked by RaceCoin `_guardMarketTrade` when `officialPair` + `tradeGateway` are set; if gateway unset, sells fail-closed (`gateway unset`) for non-Multisig.
2. If Multisig never sets `tradeGateway`, architecture does not silently allow free pair sells — it reverts (fail-closed).
3. Pancake BUY has **no** USDT fee by design (`BUY_FEE_BPS=0`).
4. Live Testnet Controller bytecode **does not** include these changes until redeploy (**NOT DEPLOYED**).

---

## Deployment status

**NOT DEPLOYED.** No Testnet/Mainnet broadcast. No liquidity moves. No Multisig op execute/cancel.

**STOP** after implementation + verification.

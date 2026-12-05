# Multisig — Trade Gateway Configuration Sequence

**Purpose:** Fail-closed fee policy (BUY 0% / SELL 2% USDT via Controller).  
**Never** set `RaceSwapGatewayDirect` or `RaceUSDTGateway` as production `tradeGateway`.

---

## On-chain fail-closed rules (RaceCoinNext)

After `officialPair` is set:

| Condition | User SELL to pair / Router |
|-----------|----------------------------|
| `tradeGateway == 0` | Reverts `RACE: gateway unset` |
| `tradeGateway` set, caller ≠ gateway / Multisig | Reverts `RACE: use gateway` |
| Caller = gateway with matching `attributeSell` | Allowed (Controller applies 2% USDT) |
| Caller = Multisig | Allowed (LP / treasury; no attribution) |

Unset gateway **cannot** silently enable fee bypass.

---

## Multisig versions

| Version | Delay after 3-of-5 | Live Testnet stack |
|---------|-------------------|--------------------|
| **RaceMultiSigV2** | 48 hours | **Yes** (`0x69e463…`) — ops 0–21 still wait ETA |
| **RaceMultiSigV3** | **0** (immediate after 3 approvals) | **Not deployed** — see [`RACE_MULTISIG_V3_ZERO_TIMELOCK.md`](RACE_MULTISIG_V3_ZERO_TIMELOCK.md) |

Threshold is always **3-of-5**. Do not cancel or rewrite live V2 ops without explicit approval.

## Recommended Multisig order (3-of-5; V2 = +48h eta, V3 = immediate)

1. Deploy `RaceInternalSwap` + `RaceSwapController` (Testnet 97 first).
2. Multisig: `setQuoteToken(USDT)` if not set.
3. Multisig: `setOfficialPair(pair, factory)` — sells now blocked until gateway set.
4. Multisig: `setFeeExempt(controller, true)` — exact RACE pull on sell hop.
5. Multisig: `setTradeGateway(controller)` — **only** RaceSwapController address.
6. Multisig: `setTradingController(controller)`.
7. Multisig on Controller: `setOfficialPair`, `setPancakeEnabled(true)`, auth signer, fee recipient.
8. Multisig on InternalSwap: `setExecutor(controller)`, fund reserves, `syncReservesFromBalances`.
9. Verify read-only:
   - `tradeGateway() == controller`
   - Direct `transfer(pair, amt)` from user → `RACE: use gateway`
   - Controller `sellPancake` → 2% USDT to feeRecipient

## Wrong gateway

If an incorrect gateway is set, Multisig must submit a new `setTradeGateway(correctController)` (overwrites). Do not leave Direct/USDT gateway as production gateway.

## Mainnet

No Mainnet Multisig wiring in this session. Execute only after Testnet evidence + explicit approval.

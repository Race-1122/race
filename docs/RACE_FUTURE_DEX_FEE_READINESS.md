# RACE — Future DEX Fee Receiving Capability (RaceCoinNext)

**Date:** 2026-12-03  
**Scope:** `contracts/src/RaceCoin.sol` only (+ tests / mock / this report)  
**Deploy:** **NOT DEPLOYED** · No Gateway created · InternalSwap **unchanged**

---

## Architecture today vs future

| Today | Future |
|-------|--------|
| Token stores DEX fee **config** + can **hold/withdraw USDT** | Separate DEX Gateway calculates USDT fees and transfers them to RaceCoinNext |
| `dexFeeEnabled = false` by default | Multisig enables when Gateway is live |
| No Router / swap / Gateway logic in token | Gateway uses `dexFeeGateway` + `acknowledgeDexFeeDeposit` |

**InternalSwap** remains completely independent (BUY 0% / SELL 2% locked).

---

## Reused vs new

### Reused (no duplicate storage)

| Name | Role |
|------|------|
| `buyFeeBps` / `sellFeeBps` | Future Pancake/DEX buy & sell fee bps (existing slots; conceptual aliases for `pancakeBuyFeeBps` / `pancakeSellFeeBps`) |
| `setFutureFeeConfig(buy,sell)` | Multisig sets bps; cap `MAX_FEE_BPS` (1000 = 10%) |
| `quoteToken` | Configured USDT/quote address for custody & withdrawals |
| `MAX_FEE_BPS` | Maximum allowed DEX fee config (10%) |
| `SafeERC20` | Used for USDT withdrawals |

### New state

| Variable | Default | Meaning |
|----------|---------|---------|
| `dexFeeEnabled` | `false` | Config-active flag for future Gateway consumers |
| `dexFeeRecipient` | `0` | Treasury that Multisig withdrawals may send to |
| `dexFeeGateway` | `0` | Optional future authorized Gateway address slot |

### New Multisig / Gateway functions

| Function | Permission | Behavior |
|----------|------------|----------|
| `setDexFeeConfig(enabled, recipient, gateway)` | Multisig only | Single-call DEX receiving config; enable requires `quoteToken` + non-zero recipient; gateway must be a contract or zero |
| `withdrawDexFeeUsdt(amount)` | Multisig only | Transfers **only** `quoteToken` (USDT) to `dexFeeRecipient`; never RACE |
| `acknowledgeDexFeeDeposit(amount)` | `dexFeeGateway` only | Event record after Gateway has already transferred USDT (no pull) |

Events: `DexFeeConfigUpdated`, `DexFeeUsdtDeposited`, `DexFeeUsdtWithdrawn`, plus existing `FutureFeeConfigUpdated`.  
Custom errors: `RaceBadDexFee`, `RaceNotDexGateway`.

---

## Multisig permissions

- Only the immutable `multisig` (`onlyMultisig`) may call `setFutureFeeConfig`, `setDexFeeConfig`, `setQuoteToken`, and `withdrawDexFeeUsdt`.
- Deployer / backend / EOAs have **no** fee-changing authority.
- Unauthorized callers cannot withdraw contract-held USDT.

---

## USDT receiving mechanism

1. Anyone (including a future Gateway) may ERC-20-transfer USDT/`quoteToken` to RaceCoinNext; balance remains on the token contract.
2. Token does **not** auto-calculate DEX fees and does **not** call Pancake Router.
3. Future Gateway should transfer USDT, then optionally call `acknowledgeDexFeeDeposit` for an on-chain deposit event.
4. Accumulated USDT stays until Multisig withdraws.

---

## USDT withdrawal security

1. `withdrawDexFeeUsdt` is Multisig-only + `nonReentrant`.
2. Destination is hard-bound to `dexFeeRecipient` (cannot pick an arbitrary address).
3. Asset is hard-bound to `quoteToken` (cannot withdraw RACE or unrelated tokens via this path).
4. Amount must be > 0; ERC20 transfer reverts if balance is insufficient.
5. Requires `quoteToken` and `dexFeeRecipient` already configured.
6. Uses OpenZeppelin `SafeERC20.safeTransfer`.

---

## Future Gateway integration requirements

1. Deploy a **separate** DEX Gateway (out of scope today — not created in this change).
2. Multisig sequence:
   - `setQuoteToken(USDT)`
   - `setFutureFeeConfig(buyFeeBps, sellFeeBps)` (defaults 0; sell may be set e.g. 200)
   - `setDexFeeConfig(true, treasury, gateway)` (or set gateway later)
3. Gateway computes fee from **actual USDT proceeds**, transfers USDT to RaceCoinNext, optionally `acknowledgeDexFeeDeposit(amount)`.
4. Multisig periodically `withdrawDexFeeUsdt(amount)` to treasury.
5. InternalSwap fees / reserves / pricing remain untouched; DEX fee knobs must never feed InternalSwap.

---

## Strict non-goals (confirmed)

- No `RaceDEXGateway` / production Gateway created (test stub only)
- No Pancake Router calls inside RaceCoinNext
- No automatic DEX fee deduction on transfers today
- No InternalSwap / supply / wallet-transfer-fee / blacklist changes
- **NOT DEPLOYED**

---

## Files modified / added

| File | Change |
|------|--------|
| `contracts/src/RaceCoin.sol` | DEX fee readiness config + USDT hold/ack/withdraw |
| `contracts/src/mocks/DexFeeGatewayStub.sol` | Test-only Gateway stub |
| `contracts/test/RaceCoinNextDexFeeReadiness.test.js` | Readiness tests |
| `contracts/hardhat.config.js` | `allowUnlimitedContractSize` for local Hardhat; RaceCoin.sol optimizer `runs: 1` override (EIP-170) |
| `docs/RACE_FUTURE_DEX_FEE_READINESS.md` | This report |

**Not modified:** `RaceInternalSwap.sol`

**Bytecode:** RaceCoinNext deployed size **24394** bytes (EIP-170 limit 24576).

---

## Tests executed and results

```
npx hardhat test test/RaceCoinNextDexFeeReadiness.test.js  →  5 passing
npx hardhat test                                           →  396 passing (33s)
```

| # | Check | Result |
|---|-------|--------|
| 1 | DEX fee defaults disabled | **PASS** |
| 2 | Only Multisig updates DEX fee settings | **PASS** |
| 3 | Unauthorized cannot modify fees | **PASS** |
| 4 | Invalid fee % rejected | **PASS** |
| 5 | Token can hold USDT via ERC20 transfer | **PASS** |
| 6 | Only Multisig withdraws USDT | **PASS** |
| 7 | Withdraw cannot exceed balance | **PASS** |
| 8 | Existing token functionality unchanged | **PASS** (suite) |
| 9 | InternalSwap 2% SELL fee unchanged | **PASS** |
| 10 | Full Hardhat suite | **PASS** (396) |

---

## Deployment

**NOT DEPLOYED.** No Testnet/Mainnet broadcast. No Multisig ops. No Gateway deploy.

# RaceMultiSigV3 — Zero Timelock Policy

**Status:** Source + unit tests only. **Not deployed.**  
**Chain policy:** Do not deploy until explicit approval. Live Testnet stack stays on V2.

## Impact on existing queued Testnet operations

Live Multisig `0x69e4635991aA37C9Aa819B4843361d8Ef4196B92` is **RaceMultiSigV2** bytecode with `TIMELOCK = 48 hours`.

| Item | Effect |
|------|--------|
| Ops **0–21** | **Unchanged** — still pending, still `eta ≈ 2026-12-05` |
| Approvals | Still valid (3/5) |
| Auto-cancel / auto-execute | **None** (this change does not touch them) |
| V3 source | Does **not** apply to the live Multisig or those ops |
| Adopting V3 with a token | Requires **new** Multisig deploy + new RaceCoinNext (token binds `multisig` at construct) — **not done here** |

## Policy (V3)

1. Threshold remains **3-of-5** (`REQUIRED = 3`, `SIGNER_COUNT = 5`). Cannot be changed.
2. After three unique signer approvals, governance ops are **immediately executable** (`TIMELOCK = 0`).
3. Applies to fee, gateway, vault, bot, pause/unpause (via Multisig call path), signer rotation, and other config calls.
4. Emergency pause / emergency mint remain immediate after 3 approvals (same as V2).
5. ACL preserved: `onlySigner`, no owner, no delegatecall.
6. Duplicate approvals rejected; executed ops cannot be replayed.
7. Events: `Submission`, `Confirmation`, `Revocation`, `Execution`, `TimelockStarted` / `TimelockCleared`, emergency events.

## Exact files / functions

| File | Change |
|------|--------|
| [`contracts/src/RaceMultiSigV3.sol`](../contracts/src/RaceMultiSigV3.sol) | **New** contract: `TIMELOCK = 0`; `confirmOperation` sets `eta = block.timestamp`; `executeOperation` still requires 3 approvals + eta reached |
| [`contracts/test/RaceMultiSigV3.test.js`](../contracts/test/RaceMultiSigV3.test.js) | **New** unit tests (immediate exec, &lt;3 approvals, unauthorized, replay) |
| [`contracts/src/RaceMultiSigV2.sol`](../contracts/src/RaceMultiSigV2.sol) | **Unchanged** (live Testnet + V2 tests) |
| [`docs/RACE_GATEWAY_MULTISIG_SEQUENCE.md`](RACE_GATEWAY_MULTISIG_SEQUENCE.md) | V2 vs V3 note |
| [`docs/RACE_TESTNET_TIMELOCK_WAIT_STATUS.md`](RACE_TESTNET_TIMELOCK_WAIT_STATUS.md) | Live ops still wait; V3 not deployed |
| [`contracts/src/RaceSwapController.sol`](../contracts/src/RaceSwapController.sol) | Natspec: Multisig path (not hardcoded 48h requirement) |
| Deploy/queue script headers | Comment that current stack remains V2 |

### V3 functions (same surface as V2)

`submitTimelockedTransaction`, `submitSignerRotation`, `submitEmergencyPause`, `submitEmergencyMint`, `confirmOperation`, `revokeConfirmation`, `executeOperation`, views (`threshold`, `timelock`, `getSigners`, `getOperation`, …).

ABI name `submitTimelockedTransaction` kept for compatibility; delay is zero.

## Verification

```bash
cd contracts
npx hardhat test test/RaceMultiSigV3.test.js
npx hardhat test test/RaceMultiSigV2.test.js
```

## STOP

No Testnet/Mainnet deploy of V3 until explicit approval. Tokenomics unchanged. 3-of-5 preserved.

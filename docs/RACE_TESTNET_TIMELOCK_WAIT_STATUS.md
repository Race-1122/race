# RACE Testnet — Multisig Timelock Wait Status

**Updated:** 2026-12-03T04:15Z  
**Chain:** 97 only (no Mainnet / no redeploy)

## Verdict (now)

**WAITING ON TIMELOCK** — calldata decode **OK**; **0 executable yet**. Live fee/swap evidence not claimed until post-ETA execute.

## Pre-execution verification

| Check | Result |
|-------|--------|
| Chain ID | **97** |
| Ops | **0–21** (22 total) |
| All pending / not executed | **YES** |
| Approvals | **3/5** on every op |
| Calldata decode | **DECODE_OK** (0 issues) |
| Any executable now | **NO** |
| Max ETA | **2026-12-05T04:12:08Z** |
| secsLeft (approx) | **~172610** (~47.9h) |

Evidence: `contracts/deployments/bscTestnet/multisig-decode-latest.json`

## Intended settings (decoded)

| Setting | Value |
|---------|--------|
| tradeGateway / tradingController / executor | `RaceSwapController` `0xce99d760…170ce` |
| Internal feeRecipient | `0xa2FAeec08C63C713558f4ca4b111A5840A66dc15` |
| BUY fee | **0%** (locked) |
| SELL fee | **2% USDT** (200 bps) |
| transferFeeBps sequence | **0 → 100 (test) → 0 restore** |
| Pair | `0xF910F6Af5f242E1857B6Fbd7435392E047924b13` |
| Vault acceptOwnership | Multisig `0x69e463…6B92` |
| Pause sequence | EMERGENCY (immediate) → unpause(19) → fullPause(18) → unpause(21) |

## Execute waves (after ETA only)

1. **A** ids 0–6 — gateway / feeExempt / executor  
2. **B** ids 7–12, 17 — seed, pair, pancake, vault accept  
3. **C** — live Internal + Pancake BUY/SELL (fee OFF); no Multisig exec  
4. **D** ids 13–16 — transfer fee ON + antibot/cooldown/circuit  
5. **E** — EMERGENCY + fullPause/unpause (STOP on fail)  
6. **F** id 20 — fee restore 0  

Scripts: `_decode-multisig-ops.js`, `execute-multisig-ordered.js`, `run-after-timelock-pipeline.js`  
On fail: write `multisig-execute-FAIL.json` and **STOP** (no silent skip).

## Monitoring

Background waiter polls chain 97 until `TIMELOCK_READY`, then pipeline runs and writes the final evidence report. **Mainnet = wait for your approval.**

## RaceMultiSigV3 (zero timelock) — not applied to this stack

Source + unit tests exist for **RaceMultiSigV3** (`TIMELOCK = 0`). That change does **not** alter this live V2 Multisig or ops 0–21. See [`RACE_MULTISIG_V3_ZERO_TIMELOCK.md`](RACE_MULTISIG_V3_ZERO_TIMELOCK.md). **No V3 deploy until explicit approval.**

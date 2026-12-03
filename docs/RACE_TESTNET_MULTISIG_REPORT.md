# RACE Testnet — Multisig Report

## Design (source-verified)

| Property | Value |
|----------|-------|
| Contract | `RaceMultiSigV2` |
| Threshold | **3-of-5** (`REQUIRED = 3`, `SIGNER_COUNT = 5`) |
| Timelock | **48 hours** immutable |
| Immediate ops | `submitEmergencyPause`, `submitEmergencyMint` only |

## This session

| Item | Status |
|------|--------|
| Five new signer addresses generated | **YES** (public list in addresses doc) |
| Multisig contract deployed on 97 | **NO** (funding block) |
| 1-of-5 / 2-of-5 live fail tests | **NO** |
| 3-of-5 live success tests | **NO** |
| Timelock bypass attempts on-chain | **NO** |
| Config queue script | Ready: `scripts/queue-multisig-testnet-config.js` |

## Planned Multisig sequence (after deploy)

See `docs/RACE_GATEWAY_MULTISIG_SEQUENCE.md` plus IncomeVault Ownable2Step accept.

**Private keys are not included in this report.**

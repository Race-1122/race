# RaceMultiSigV3 — BSC Testnet Deployment Report

**Date:** 2026-12-03  
**Chain ID:** **97** only  
**Verdict:** **V3 DEPLOYED + ON-CHAIN TESTS PASSED (14/14)**  
**Mainnet:** none  
**STOP:** awaiting your review / migration approval (no ownership transfer done)

---

## Pre-deploy verification

| Check | Result |
|-------|--------|
| Five unique signer addresses | Verified vs `TESTNET_MULTISIG_SIGNER_1..5` + matching keys |
| `REQUIRED` | **3** (on-chain after deploy) |
| `TIMELOCK` | **0** (on-chain after deploy) |
| Live V2 ops 0–21 | **Preserved** — `operationCount=22`, `executed=0` before and after; not cancelled/executed |
| Mainnet / production | Not touched |

### Signers (V3)

1. `0x256cc972D63C6f1CF249a28750fcf8d0873A8377`  
2. `0x77333c375C6D4Db811E73B0473b07F057bc70F9D`  
3. `0xDfcB7d191E18cA07F55aed9413eE00F699e9e233`  
4. `0x02FFaC33DFD9617aB639E5f02F1B844DA9D63b5b`  
5. `0xa37439d3DFF05fb7fe5120aFb7A9db7161ca22F6`  

---

## How V3 would control Token / Controller / InternalSwap / IncomeVault

**Today (after this deploy): it does not.**

| Contract | Live Testnet authority | V3 role now |
|----------|------------------------|-------------|
| RaceCoinNext `0x104C08…A1a5` | Immutable `multisig` = **V2** `0x69e463…` | None |
| RaceSwapController `0xce99d760…` | `onlyMultisig` = **V2** | None |
| RaceInternalSwap `0xeb6598…` | `onlyMultisig` = **V2** | None |
| RaceIncomeVault `0x39F1DD…` | Ownable2Step pending/owner path still V2 plan | None |

**Future migration (requires separate approval):** deploy new stack with `multisig = V3` at construct (token) / constructor args (controller, internal), then Ownable2Step vault → V3 `acceptOwnership`. Replacing V2 governance on the **existing** token is not possible without a new RaceCoinNext because `multisig` is immutable.

Disposable probes used only to prove V3 can drive fee/gateway/vault-style + emergency calls:

| Probe | Address |
|-------|---------|
| GovernanceProbe | `0x938408e7431a295eA662B8852d7bBB3e44De0F07` |
| Recorder | `0xD7b33A66F3265D05b5f591b95f409CEa07308432` |
| Pausable | `0x7C099975e9b715190cc4BE282b0702265F5295F8` |
| MintMock | `0x749481127277F68F310064337B6E473591837C0D` |

---

## Deployment

| Field | Value |
|-------|--------|
| **RaceMultiSigV3** | `0x9015684e4ddE209e57AbC75d8147A813D770Cb4e` |
| **Deploy tx** | `0xedf60eabbb3f9219d67491119cbfc6b1540803b39fb491fe7739e8a566d1d158` |
| Deploy block | 146255973 |
| Deployer | `0x275790B84dF9027C57c08249ac3d677b9B3d361a` |
| Manifest | `contracts/deployments/bscTestnet/multisig-v3-latest.json` |

---

## On-chain test results (14 pass / 0 fail)

Evidence: `contracts/deployments/bscTestnet/multisig-v3-onchain-tests-latest.json`

| Test | Result | Key tx / note |
|------|--------|----------------|
| REQUIRED=3 | PASS | read |
| TIMELOCK=0 | PASS | read |
| V2 unchanged (still 48h, 22 ops) | PASS | V2 `0x69e463…` |
| 1 approval cannot execute | PASS | revert `need 3` |
| 2 approvals cannot execute | PASS | revert `need 3` |
| Unauthorized execute | PASS | revert `not signer` |
| 3 approvals → **immediate** exec | PASS | exec `0xa3e518c3…0fd23f` |
| Replay execute | PASS | revert `executed` (first `0x5f0fb4e5…09bb`) |
| Duplicate confirm | PASS | revert `confirmed` |
| Fee governance (probe) | PASS | `0x5bba09ab…0535a` → feeBps=100 |
| Gateway governance (probe) | PASS | `0x1eeadad5…ed891` |
| Vault accept (probe) | PASS | `0xec0380ae…657b1` → owner=V3 |
| Emergency pause immediate | PASS | `0xe1970951…68915` |
| Live token still V2 multisig | PASS | token.multisig = V2 |

Full submit/confirm/execute hashes: see JSON `txs[]` in the evidence file.

---

## Explicit non-actions (as authorized)

- No cancel / execute of V2 ops 0–21  
- No ownership transfer of live Token / Controller / InternalSwap / IncomeVault to V3  
- No Mainnet deploy or Mainnet tx  
- No production `.env` changes  

---

## STOP

V3 Testnet contract is live and proven for zero-timelock 3-of-5 governance on disposable targets.  
**Awaiting your review** before any migration plan that would make V3 the authority for production Testnet stack contracts.

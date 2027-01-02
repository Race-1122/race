# RaceMultiSigV3 — BSC Mainnet Deployment

**Date:** 2026-12-03  
**Chain:** BSC Mainnet (**56**)  
**Scope:** Multisig V3 **only** (Token / Controller / InternalSwap / Vault **not** deployed)

## On-chain result

| Item | Value |
|------|--------|
| RaceMultiSigV3 | `0xd656Aba082159dC68E15F6Dabc07A8184edc4A39` |
| Deploy tx | `0xbd1f40c9f66de19215c17c682ff2299b9f59dcf1ba35b082e4a26bcf5df0cbbd` |
| Block | `137148248` |
| Deployer | `0x4b6E78fe59dfFbC08a2b91048D2532eCFeF74aF6` |
| REQUIRED | **3** |
| TIMELOCK | **0** (approve → immediate execute) |
| BscScan | https://bscscan.com/address/0xd656Aba082159dC68E15F6Dabc07A8184edc4A39 |

## Signers (from `.env` MULTISIG_SIGNERS)

1. `0xCc2B87f8E8AABc295e1119E186c3021bA6F32339`  
2. `0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24`  
3. `0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150`  
4. `0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA`  
5. `0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9`  

## Pre-deploy checks

- Source: `RaceMultiSigV3` — 3-of-5, TIMELOCK=0, no owner, no delegatecall  
- Hardhat tests: `RaceMultiSigV3` + `RaceCoinNextV3Multisig` → **16 passing**  
- Artifact: `contracts/deployments/bsc/multisig-v3-latest.json`

## Not deployed yet

RaceCoinNext, RaceInternalSwap, RaceSwapController, RaceIncomeVault — **separate** approval + deploy when ready.

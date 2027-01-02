# User Multisig V3 — Pending Deploy

**Date:** 2026-12-03  
**Chain:** BSC Testnet (97)  
**Status:** **BLOCKED — deployer tBNB too low**

## Confirmed Multisig signers (3-of-5)

1. `0x71DDFC006c21756DF7b07fB4357f6F6B33CE11f9`  
2. `0xE9db9ea0fC494fB1Fc743DAfD5a0a436cA19EECA`  
3. `0xDE64cA155dEb48B459360FB8E3c4e7167Bfeb150`  
4. `0x8B2Ac41931d4869E7a53144BaF5C1fa052E8Df24`  
5. `0xCc2B87f8E8AABc295e1119E186c3021bA6F32339`  

Extra (not Multisig signer): `0x3F82B1CaCC6Fa52eE9F28A8964a78786d9ed50D8`

## Target contract

- `RaceMultiSigV3` — `REQUIRED=3`, `TIMELOCK=0` (approve → immediate execute)

## Attempt

| Item | Value |
|------|--------|
| Deployer | `0x275790B84dF9027C57c08249ac3d677b9B3d361a` |
| Balance | **0.00059538 tBNB** |
| Required (safe) | **≥ 0.01 tBNB** (deploy gas ~0.007+) |
| Result | **STOP — no deploy broadcast** |

## Next step

1. Send Testnet tBNB to deployer `0x275790B84dF9027C57c08249ac3d677b9B3d361a`.  
2. Reply with funding tx hash (optional).  
3. Re-run:  
   `CONFIRM_USER_MULTISIG_V3_DEPLOY=YES CONFIRM_TESTNET_DEPLOYMENT=YES DEPLOY_ENV=testnet npx hardhat run scripts/deploy-multisig-v3-user-signers-testnet.js --network bscTestnet`

Script: `contracts/scripts/deploy-multisig-v3-user-signers-testnet.js`  
Env addresses updated in `contracts/.env.testnet` (addresses only; no user private keys).

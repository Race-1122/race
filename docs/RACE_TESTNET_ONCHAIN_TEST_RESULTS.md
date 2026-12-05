# RACE Testnet — On-Chain Test Results

**Date:** 2026-12-03  
**Chain:** BSC Testnet 97  

## Summary

**No on-chain scenario transactions were executed.** Deployer tBNB balance is `0`. Deploy script correctly aborted after verifying chain ID 97.

| Suite section | On-chain status | Notes |
|---------------|-----------------|-------|
| A. Token | **NOT RUN** | Needs deploy + Multisig RACE distribution (48h timelock for Multisig transfers) |
| B. Internal Swap | **NOT RUN** | Needs deploy + Multisig `setExecutor` / `setSystemUser` (48h) + reserves |
| C. Pancake route | **NOT RUN** | Needs pair + gateway Multisig config (48h) |
| D. Multisig | **NOT RUN** | Needs funded signers + deployed Multisig |
| E. Bot protection | **NOT RUN** | Hardhat coverage exists; live chain pending |
| F. Emergency | **NOT RUN** | Immediate pause path exists in code; live pending |
| G. Income Vault | **NOT RUN** | Deploy pending |
| H. Security/failure | **NOT RUN** | Live pending |

## Hardhat (local) substitute evidence

Full suite: **350 passing** (not a substitute for chain-97 txs).

## Funding tx hashes

None — faucet claim not completed.

## Next operator action

1. Fund `0x275790B84dF9027C57c08249ac3d677b9B3d361a` with tBNB (Telegram/Discord faucet recommended; official web faucet requires 0.002 **Mainnet** BNB in same address — agent will not perform Mainnet funding).
2. Optionally fund Multisig signers for gas.
3. Re-run `npx hardhat run scripts/deploy-full-ecosystem-testnet.js --network bscTestnet`
4. Run `scripts/queue-multisig-testnet-config.js`, wait until `eta`, then `executeOperation`.
5. Re-run live on-chain matrix and update this file with real tx hashes.

# RACE Testnet — Final Deployment Addresses

**Chain ID:** 97 (BNB Smart Chain Testnet)  
**RPC:** `https://bsc-testnet.bnbchain.org`  
**Deployed:** 2026-12-03  

## Wallets

| Role | Address |
|------|---------|
| Deployer | `0x275790B84dF9027C57c08249ac3d677b9B3d361a` |
| Multisig | `0x69e4635991aA37C9Aa819B4843361d8Ef4196B92` |

## Contracts

| Contract | Address | Deploy tx |
|----------|---------|-----------|
| RaceMultiSigV2 | `0x69e4635991aA37C9Aa819B4843361d8Ef4196B92` | `0xa278ee2a0236d3801830bf0bff2912f63be83e5c7b6475f1e6c52643c038c593` |
| RaceCoinNext | `0x104C08d8A2D7dfd5cF054295addEeC4D6edAA1a5` | `0x72ac50ca129646ab8a75a8295a83ecf9434032b5afcc2d8b66f1023a01299aef` |
| MockERC20 USDT | `0xdDFc43DA62959cBE13A9f9301188bD520cC06138` | `0x4f1edb36f09bac0a6250660ebcccb3613b0337e4d1228c32e6c4c36596ea5460` |
| RaceInternalSwap | `0xeb6598e89F824cFF7fd71cf8F0F6A41bbf231f38` | `0x350d747b3bd82d33301b7fe577122202b12cabc252deeae420a1de3bb692af53` |
| RaceSwapController | `0xce99d7609CF8410a52bD54dD2d6c0c962B9170ce` | `0x2d064d58b83f8c3d97eed802b5ef627450505b6608269a565e623d72663253c8` |
| RaceIncomeVault | `0x39F1DDf9d1d3c390E3398CbDa98E3e32Ab1dDE13` | `0x39d4e9d8a188fee41e8233084b7b0e84aef33ae4451796a49d9706ac1afd1275` |

## Token checks (on-chain)

- totalSupply = **1,000,000** RACE  
- MAX_SUPPLY = **150,000,000** RACE  
- Initial mint held by Multisig  

## Pancake pair (Testnet)

| Item | Value |
|------|-------|
| Pair | `0xF910F6Af5f242E1857B6Fbd7435392E047924b13` |
| createPair tx | `0xc5be987d92e97208ddefd5a0147da8c92796b21a24fc4b8cf76b2822012e7c85` |

## Multisig config queue

3-of-5 confirmed on ops **0–20** (config + liquidity/Pancake/fee/bot/vault/pause).  
**Earliest execute window:** ~`2026-12-05T04:01:13Z` (ops 0–6)  
**Latest postconfig ETA:** ~`2026-12-05T04:11:09Z` (op 20)  

Evidence: `contracts/deployments/bscTestnet/multisig-queue-latest.json`, `multisig-postconfig-queue-latest.json`, `multisig-status-latest.json`.

Until execute: live BUY/SELL / fee / Pancake paths **pending timelock** (by design).

## Immediate matrix (pre-timelock)

`onchain-matrix-latest.json`: **16 pass / 0 fail** (reads + IncomeVault deposit); swap fee live paths blocked on timelock.

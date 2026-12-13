# RACE Testnet — Liquidity Report

## Architecture

| Pool | Role | Mixing rule |
|------|------|-------------|
| RaceInternalSwap reserves | Internal BUY/SELL at fixed price | **Never** shares Pancake LP |
| Pancake Pair (RACE/USDT) | AMM via Controller | Separate LP |

## Live balances

| Asset | Location | Before | After | Tx |
|-------|----------|--------|-------|----|
| — | — | **N/A** | **N/A** | No deploy |

## Configuration pending after funding

1. Multisig seed RACE (from Multisig balance) + mint Mock USDT → `depositBoth` on InternalSwap.  
2. Create Pancake testnet pair (or use factory via router) and fund LP.  
3. Multisig `setOfficialPair` on token + Controller; enable pancake.  

Router placeholder in env: `0xD99D1c33F9fC3444f8101754aBC46c52416550D1` (Pancake testnet — validate live before LP).

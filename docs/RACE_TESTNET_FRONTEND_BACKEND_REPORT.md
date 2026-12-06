# RACE Testnet — Frontend / Backend Report

## Status

**NOT EXECUTED** against a live Testnet Controller this session (no deploy / no funded env wiring into Laravel).

## Source readiness (repo)

| Component | Observation |
|-----------|-------------|
| `Swap.jsx` | Controller-oriented flow; RPC fail-closed patterns present from prior hardening |
| `web3PancakeSwap.js` | Direct router helpers disabled (throw) |
| `SwapTradeAuthService.php` | EIP-712 + `authEpoch`; PHPUnit 4/4 |
| Production `.env` | **Not modified** |
| Testnet Laravel env | **Not created** this session |

## Required after chain-97 deploy

1. Dedicated `.env.testing` / testnet Laravel vars: `RACE_SWAP_CONTROLLER`, `RACE_TOKEN_CONTRACT`, auth key (server-only), RPC 97.  
2. UI label **TESTNET MODE**.  
3. Manual wallet E2E: connect → switch to 97 → Internal BUY/SELL → fee display → history → RPC fail message.  
4. Confirm no production endpoint / production wallet usage.

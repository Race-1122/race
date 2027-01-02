# RACE Testnet — Security Report

**Date:** 2026-12-03  
**Scope:** Pre-deploy / blocked-deploy security posture for Testnet 97  
**Not an independent security audit.**

## Automated results

| Tool | Result |
|------|--------|
| Hardhat full suite | **350 passing** |
| PHPUnit `SwapTradeAuth` | **4/4 OK** |
| Slither (filter mocks/test/deps) | **0 Critical, 0 High**, 243 total (Medium 53 / Low 135 / Info 55) |
| Live chain-97 exploit/fuzz | **NOT RUN** (no deployment) |

## Production gateway policy

- **Allowed production gateway:** `RaceSwapController` only  
- **Forbidden as tradeGateway:** `RaceSwapGatewayDirect`, `RaceUSDTGateway`  
- Fail-closed: `officialPair` set + unset gateway → `RACE: gateway unset`

## Tokenomics lock (source)

- MAX_SUPPLY 150M, initial mint 1M to Multisig, ICO 600k constant, expense 30M, Multisig 3-of-5 — **unchanged**  
- No Proxy/UUPS on swap stack

## Residual risks (pre-live)

1. **tBNB funding blocked** — no live deployment evidence.  
2. **48h Multisig timelock** — same-session full gateway/executor wiring impossible; plan for staged execute after eta.  
3. Live Pancake Testnet pair liquidity may be thin / router quirks — must validate after pair creation.  
4. Frontend/backend Testnet env cutover not executed this session.  
5. Slither Medium residual classes remain (timestamp, incorrect-equality style, etc.).

## Mainnet

No Mainnet actions. Do not treat this report as Mainnet readiness.

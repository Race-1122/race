# RACE — Complete Automated Testnet Deployment & Security Testing Report

**Date:** 2026-12-03  
**Scope:** Security hardening for testnet readiness + automated verification  
**Mainnet:** **NOT used. NO production transactions.**

---

## Executive verdict

| Gate | Status |
|------|--------|
| Solidity compile | **PASS** |
| Hardhat full suite | **347 passing** (executed) |
| Controller + bot protection tests | **PASS** (executed) |
| PHPUnit SwapTradeAuth RPC fail-closed | **4/4 PASS** (executed) |
| Frontend direct-router helpers disabled | **DONE** |
| Temporary bot restrict ≤ 24h + circuit breaker | **IMPLEMENTED + tested** |
| Live BSC Testnet (chain 97) deploy | **NOT EXECUTED** — blocked (see §3) |
| Mainnet readiness | **NOT READY** |

**Final acceptance for “testnet system successful”:** **PARTIAL** — local automation green; **on-chain chain-97 deployment evidence missing** because credentials/environment are mainnet-oriented and testnet RPC connect timed out.

---

## 1. Contracts deployed (live testnet)

| Contract | Live address | Evidence |
|----------|--------------|----------|
| RaceMultiSigV2 (fresh swap stack) | — | **Not deployed this run** |
| RaceCoinNext (fresh swap stack) | — | **Not deployed this run** |
| RaceInternalSwap | — | **Not deployed this run** |
| RaceSwapController | — | **Not deployed this run** |

**Historical** `contracts/deployments/bscTestnet/deployment.json` (2026-09-13) exists for an older core stack (`raceCoin` `0xbCAE…`, Multisig `0x6E04…`, chainId 97). That deployment **does not** include RaceSwapController / current bot-protection bytecode. **Do not treat it as this run’s deploy evidence.**

### Why live deploy was refused / failed

Inspected `contracts/.env` **key names only** (values not logged):

| Setting | Observed | Effect |
|---------|----------|--------|
| `DEPLOY_ENV` | `mainnet` | Testnet script refuses |
| `EXPECTED_CHAIN_ID` | `56` | Testnet script refuses |
| `CONFIRM_MAINNET_DEPLOYMENT` | `YES` | Testnet script refuses |
| `CONFIRM_TESTNET_DEPLOYMENT` | unset | Required `YES` |
| `TESTNET_DEPLOYER_PRIVATE_KEY` | unset | Prefer dedicated testnet key |
| `BSC_TESTNET_RPC` | unset | No dedicated testnet RPC in file |
| `DEPLOYER_PRIVATE_KEY` | present (66 chars) | Treated as **production-risk**; not used for testnet per safety rules |

Attempted `npx hardhat run scripts/deploy-swap-stack-testnet.js --network bscTestnet` → **Connect Timeout Error** (RPC unreachable / not configured for testnet).

**Safety rule applied:** Do **not** mutate production `.env`, do **not** reuse mainnet confirmation flags, do **not** deploy with production key to chain 97 without an explicit testnet-only credential pack.

### Commands to complete live testnet deploy (operator)

Use a **separate** testnet env file (do not edit production `.env`):

```bash
cd contracts
# Prepare contracts/.env.testnet (example keys — fill with TESTNET-only secrets):
# DEPLOY_ENV=testnet
# EXPECTED_CHAIN_ID=97
# CONFIRM_TESTNET_DEPLOYMENT=YES
# CONFIRM_MAINNET_DEPLOYMENT=NO
# BSC_TESTNET_RPC=https://bsc-testnet-rpc.publicnode.com
# TESTNET_DEPLOYER_PRIVATE_KEY=0x...   # dedicated testnet key with tBNB
# TESTNET_MULTISIG_SIGNER_1..5=0x...
# TESTNET_USDT_ADDRESS=0x...           # or omit to deploy MockERC20
# TESTNET_PANCAKE_ROUTER=0xD99D1c33F9fC3444f8101754aBC46c52416550D1
# TESTNET_FEE_RECIPIENT=0x...
# TESTNET_SWAP_AUTH_SIGNER=0x...

# PowerShell:
Get-Content .env.testnet | ForEach-Object {
  if ($_ -match '^\s*#' -or $_ -notmatch '=') { return }
  $k,$v = $_.Split('=',2); Set-Item -Path "Env:$k" -Value $v
}
npx hardhat run scripts/deploy-swap-stack-testnet.js --network bscTestnet
```

Script path: `contracts/scripts/deploy-swap-stack-testnet.js`  
Output target: `contracts/deployments/bscTestnet/swap-stack-deployment.json`

Post-deploy Multisig (3-of-5 + 48h except emergency):

1. `setTradingController(controller)`
2. `setTradeGateway(controller)` — **never** GatewayDirect
3. `internal.setExecutor(controller)`
4. Fund Internal vault + `syncReservesFromBalances`
5. Leave Controller `officialPair` unset until Pancake listing readiness (Internal-only)

---

## 2–4. Deployment tx hashes / chain ID / Multisig

| Item | Result |
|------|--------|
| Deployment tx hashes (this run) | **N/A — no live deploy** |
| Chain ID verified on live RPC | **Not verified** (timeout) |
| Hardhat local chain tests | Executed (in-process) |
| Multisig model under test | RaceMultiSigV2 **3-of-5**, `TIMELOCK = 48 hours` |

---

## 5–9. Internal vault / fee / admin balance — local execution evidence

Hardhat `RaceSwapController` tests (executed):

| Check | Result | Evidence |
|-------|--------|----------|
| Internal BUY 0% | **PASS** | User RACE += full quote |
| Internal SELL 2% USDT | **PASS** | User USDT += 98%; fee preview 2% |
| Pancake BUY 0% / SELL 2% to feeRecipient | **PASS** | feeWallet += 2; user += 98 |
| Direct Pair SELL | **PASS** | `RACE: use gateway` |
| Direct Router SELL | **PASS** | `RACE: use gateway` |
| Admin fee wallet | **PASS** | `feeWallet` receives USDT fee |

**Live testnet Admin wallet balance deltas:** **Not measured** (no deploy).

---

## 10–11. Emergency / FULL_PAUSE

| Mode | Result (Hardhat, executed) |
|------|----------------------------|
| EMERGENCY via Multisig `submitEmergencyPause(controller)` | Pair blocked; pancake off; token `paused()==false`; authorized internal OK |
| FULL_PAUSE via Multisig `fullPause()` | Mode 2; token paused; internal + pancake revert |

---

## 12. Automatic bot protection results

Implemented in:

- `contracts/src/RaceInternalSwap.sol` — `tradeRestrictUntil`, `MAX_TEMP_RESTRICT_SECONDS=24h`, circuit breaker, Multisig `releaseTempRestriction` / `clearCircuitBreaker`
- `contracts/src/RaceCoin.sol` — same pattern for pair trades; **no automatic balance freeze**

| Test | Result |
|------|--------|
| Repeated swaps → temp restrict, balances unchanged | **PASS** |
| No permanent `isAutoLocked` from auto path | **PASS** |
| Innocent wallet still trades (isolation) | **PASS** |
| Restriction expires | **PASS** |
| Circuit trips + Multisig recovery | **PASS** |
| Permanent blacklist Multisig-only | **PASS** |

Design note (verified): temp-restrict state is committed on **successful** trades (cooldown / window exhaustion). A reverted outer Controller call cannot roll back a prior successful penalty. Failed attempts alone cannot grief-lock third parties.

---

## 13. EIP-712 security results

| Case | Result |
|------|--------|
| Replay | **PASS** `RSC: nonce` |
| Expired | **PASS** `RSC: deadline` |
| Wrong verifyingContract / rogue signer | **PASS** `RSC: bad auth` |
| Signer rotation + `authEpoch` | **PASS** old fails, new works |

---

## 14. Backend / frontend results

| Check | Result |
|-------|--------|
| RPC fail → not NORMAL | **PASS** PHPUnit `SwapTradeAuthServiceTest` |
| `Swap.jsx` Controller-only / mode unavailable fail-closed | **PASS** (code inspection; prior hardening) |
| Legacy `buyRaceWithUsdt` / `sellRaceForUsdt` | **Disabled** — throw explicit errors in `web3PancakeSwap.js` |
| Signer key in frontend | **Not present** (server-side `SwapTradeAuthService`) |
| Live website E2E on testnet | **SKIPPED** — no live Controller address |

Frontend unit/e2e suite: **not run** (no dedicated npm frontend test command executed this session).

---

## 15. Slither findings (post-change)

| Metric | Previous report | This run |
|--------|----------------:|---------:|
| Total | 239 | **268** |
| Critical | 0 | **0** |
| High | 8 | **8** |
| Medium | 53 | **60** |
| Low | 127 | **139** |
| Informational | 51 | **61** |

Delta (+29) expected from new temp-restrict / circuit helpers (`incorrect-equality`, naming, etc.).

**High findings:** same classes as before (`reentrancy-balance` on Controller/Gateway with `nonReentrant`; `arbitrary-send-erc20` on IncomeVault pool pull). **No new Critical.** Re-triage unchanged: High remain **false-positive / trust-config**, not proven unprivileged drains.

Mythril / solhint: **unavailable** on PATH.

---

## 16–17. Failed / skipped tests

| Item | Status | Reason |
|------|--------|--------|
| Live chain-97 deploy | **FAILED / BLOCKED** | Mainnet-oriented env; no testnet RPC; connect timeout; safety refuse production key reuse |
| Live Internal BUY/SELL on 97 | **SKIPPED** | Depends on deploy |
| Live website wallet E2E | **SKIPPED** | No testnet Controller wiring |
| Hardhat suite | **0 failed** | 347 passed |
| PHPUnit swap auth | **0 failed** | 4 passed |

---

## 18. Remaining vulnerabilities / risks

1. **No live testnet Controller deployment evidence** this run.  
2. **`tradeGateway` unset** on any live token → Pair SELL fee bypass (config High).  
3. **IncomeVault Ownable** admin surface (Medium trust).  
4. **Slither High FP class** still present (document, don’t ignore forever).  
5. Token cannot skim USDT on raw AMM sells — gateway enforcement remains mandatory.  
6. Production `.env` still mainnet-flagged — keep **strict separation** for testnet ops.

---

## 19. Mainnet migration requirements

- Separate testnet validation on chain **97** with recorded addresses + tx hashes.  
- Compatible RaceCoinNext bytecode with gateway + temp-restrict.  
- Multisig set `tradeGateway = RaceSwapController` only.  
- Auth signer custody + rotation drill.  
- Explicit **new** Mainnet approval (never implied by green Hardhat).

---

## 20. Final deployment readiness

| Question | Answer |
|----------|--------|
| Local security automation ready? | **YES** |
| Testnet on-chain acceptance criteria fully met? | **NO** (deploy missing) |
| Mainnet READY? | **NO** |

### Code changed this session (for testnet readiness)

| File | Change |
|------|--------|
| `contracts/src/RaceInternalSwap.sol` | Temp restrict ≤24h, circuit breaker, Multisig release |
| `contracts/src/RaceCoin.sol` | Temp restrict, cooldown, circuit on pair trades |
| `contracts/test/RaceSwapController.test.js` | Bot/circuit/expiry coverage |
| `contracts/test/RaceBotProtection.test.js` | **New** |
| `contracts/test/RaceCoinNextAntiBot.test.js` | Expect `temp restricted` where applicable |
| `contracts/scripts/deploy-swap-stack-testnet.js` | **New** chain-97-only deploy script |
| `resources/js/lib/web3PancakeSwap.js` | Direct router helpers hard-disabled |

---

## STOP

Awaiting explicit approval for:

1. Providing a **testnet-only** credential pack and completing chain-97 deploy, **or**  
2. Any further code work, **or**  
3. Mainnet (separate approval — currently **forbidden**).

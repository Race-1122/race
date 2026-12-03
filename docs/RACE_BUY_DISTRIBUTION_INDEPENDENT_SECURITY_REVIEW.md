# RACE BUY Distribution — Independent Security Review (READ-ONLY)

**Date:** 2026-12-03  
**Mode:** No code changes · No deploy · No txs  
**Evidence:** Source review + Hardhat `384 passing` + on-chain bytecode compare (BSC Testnet 97)

---

## Check matrix

| # | Check | Verdict | Evidence |
|---|-------|---------|----------|
| 1 | `buyInternal` + `buyPancake` distribute USDT correctly | **PASS** (local) | Controller L329–397; tests distribute internal + pancake |
| 2 | Exactly 100% incoming USDT accounted | **PASS** (local) | `_splitPreview` remainder → last positive bps; test sum==gross |
| 3 | `reserveUsdt` rises only by liquidity allocation | **PASS** (local) | prepaid credit = `netSwapUsdt` only; test `reserveUsdtBefore + net` |
| 4 | RACE out from `netSwapUsdt` | **PASS** (local) | `swapBuyPrepaidFor` / pancake router use liquidity slice; `quoteInternalBuy` net-aware |
| 5 | No double count / double spend / reentrancy | **PASS** (local, review) | Single `_distributeBuyUsdt` per BUY; `nonReentrant` both contracts; prepaid balance gate |
| 6 | Multisig-only; website/backend cannot bypass | **PASS** | On-chain `onlyMultisig`; admin saves DB/calldata only |
| 7 | Disabled = previous BUY behavior | **PASS** | Default `false`; path `swapBuyFor` / full pancake amount; test legacy BUY |
| 8 | Failed recipient transfer reverts whole BUY | **PASS** (code) / **PARTIAL** (test) | `safeTransfer` reverts; dedicated malicious-ERC20-sink test not present; pancake fail reverts tested |
| 9 | SELL + 2% unchanged | **PASS** | `sellInternal`/`sellPancake` no distribute; `SELL_FEE_BPS=200`; sell test |
| 10 | Run all 384+ tests | **PASS** | **384 passing** (2026-12-03, ~24s) |

---

## Deployed vs local bytecode (separate)

| Item | Result |
|------|--------|
| Live Controller | `0xce99d7609CF8410a52bD54dD2d6c0c962B9170ce` (Testnet 97) |
| On-chain code size | **11744** bytes |
| Local compiled `RaceSwapController` | **15855** bytes; ABI includes `setDistributionEnabled` |
| Exact bytecode match | **false** |
| Conclusion | Live stack **does not** contain this distribution feature yet |

| Item | Verdict |
|------|---------|
| Local implementation review | **PASS** (with notes below) |
| Feature live on Testnet Controller | **FAIL** / not present |
| Feature live on Mainnet | **NOT VERIFIED** / not claimed |

---

## Per-check notes

### 1–4 Accounting
Enabled BUY: pull gross → pay cats 1–5 → liquidity left as `netSwapUsdt` → Internal prepaid credit **or** Pancake router input. RACE quoted from that slice only. Disabled path unchanged.

### 5 Reentrancy / double spend
No second distribute on SELL. Prepaid requires `balance >= reserveUsdt + credit` before `reserveUsdt += credit`. Controller + vault `nonReentrant`.

**Residual (documented):** If a fee-on-transfer USDT were used, pull of `usdtAmount` then split of nominal `usdtAmount` would underfund and **revert** (safe fail-closed), not silently mis-account. Project Testnet mock / intended USDT assumed non-FoT. Exact-received accounting on Controller pull is **not** implemented like InternalSwap `_pull` delta — acceptable fail-closed for standard USDT; note for exotic tokens.

### 6 Website bypass
`AdminBuyDistributionScreen` / `RaceDistributionCalldata` only persist proposals + calldata. No private-key broadcast of `setDistribution*`.

### 8 Failed recipient
OpenZeppelin `safeTransfer` reverts on failure → atomic BUY. Hardhat did **not** deploy a reverting ERC20 receiver sink; coverage is code-level + router/slippage revert tests → **PARTIAL** on test depth, **PASS** on mechanism.

### 10 Tests
```
384 passing (24s)
```
Includes 13 `RaceBuyDistribution` tests.

---

## Known limitations (not Mainnet blockers alone, but honesty)

1. Distribution **not on live Testnet Controller** until redeploy of new bytecode.  
2. Percentages still require explicit Multisig approval (intentionally unconfigured).  
3. Slither **NOT VERIFIED** in this pass.  
4. Independent third-party audit **not** performed — cannot claim Mainnet ready.

---

## Final statement

**Safe for Testnet deployment review?**  
**YES — with conditions:** local code + tests support a Testnet **redeploy/review** of the new Controller/InternalSwap bytecode; do **not** treat the currently deployed `0xce99…` Controller as already patched. After redeploy, Multisig must set BPS/wallets and enable. Preserve V2 ops 0–21.

**Mainnet readiness?**  
**NO — NOT CLAIMED.** Requires separate deployment approval, production USDT verification, operational Multisig runbook, and preferably independent external audit evidence.

### Aggregate verdict

| Scope | Verdict |
|-------|---------|
| Local security of feature | **PASS** (check 8 test depth PARTIAL) |
| Currently deployed Testnet feature | **NOT PRESENT** (bytecode mismatch) |
| Ready for Testnet deployment **review** | **YES** |
| Mainnet ready | **NO** |

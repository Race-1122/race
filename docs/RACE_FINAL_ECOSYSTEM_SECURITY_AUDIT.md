# RACE Ecosystem — Final Security Audit (Read-Only)

**Date:** 2026-12-03  
**Mode:** Source audit only — **no Solidity edits, no deploy, no on-chain txs**  
**Verdict:** **CONDITIONAL READY for Testnet** (Critical code bugs: **0**)

---

## 1. Complete architecture (simple)

```
User / Website
    │  EIP-712 auth (Internal BUY/SELL)
    ▼
RaceSwapController   ← sirf intended production trade gateway
    │
    ├─ buyInternal / sellInternal ──► RaceInternalSwap (vault reserves)
    └─ buyPancake / sellPancake   ──► Pancake Router (default OFF)

RaceCoinNext  ← RACE token (supply locks, transfer fee, Pair sell guard, future DEX fee config)
RaceMultiSigV3 ← 3-of-5, TIMELOCK=0 (reuse; do not redeploy)
RaceIncomeVault ← USDT income credit/withdraw (alag layer; RACE mint nahi)
```

- **Active route aaj:** Internal Swap (`pancakeEnabled = false`).
- **Future DEX fee:** Token par config + USDT hold/withdraw — Gateway abhi nahi.
- **InternalSwap fees** Controllers/token future DEX knobs se **alag** rehte hain.

---

## 2. RaceInternalSwap — BUY / SELL / Liquidity (Hindi)

### BUY flow

1. User USDT approve karta hai; website EIP-712 signature leti hai.
2. `RaceSwapController.buyInternal` deadline, amount, auth verify karta hai (`_consumeAuthIfRequired`).
3. Distribution OFF: Controller `swapBuyFor(user, usdt, minOut)` call karta hai.  
   Distribution ON: Controllers USDT pull → categories pay → bachi USDT vault ko → `swapBuyPrepaidFor`.
4. InternalSwap USDT pull/credit karta hai; `reserveUsdt` badhta hai; `reserveRace` se RACE user ko.
5. **BUY fee = 0%** (`BUY_FEE_BPS = 0`, `quoteBuyRaceOut` mein `feeUsdt = 0`).
6. Agar `raceOut > reserveRace` → **`RaceInternalSwap: insolvent`** (revert). Slippage fail → `slippage`.

### SELL flow

1. User RACE deta hai; Controller `sellInternal` + EIP-712.
2. `swapSellFor` RACE pull karta hai (balance-delta / FoT-aware).
3. `grossUsdt = race × price`; **fee = 2% of gross USDT** (`SELL_FEE_BPS = 200`); net = gross − fee.
4. Net USDT user ko; fee:
   - `feeRecipient != 0` → USDT fee wallet.
   - **`feeRecipient == 0`** → fee **vault `reserveUsdt` mein wapas** (`_payFee`).
5. USDT kam → `insolvent`.

### Liquidity

| Function | Kaun | Matlab |
|----------|------|--------|
| `deposit` / `depositBoth` | Anyone | RACE/USDT → **reserves** badhao |
| `reserveRace` / `reserveUsdt` | State | Swap ke liye protected inventory |
| `withdraw` | **Multisig only** | Reserves se nikaalna (purpose string) |
| `syncReservesFromBalances` | Multisig | Reserves = actual ERC20 balances (recovery) |
| `rescueStuck` | **Admin only** | Sirf **surplus** (balance − reserve) ya foreign token — **reserves nahi** |

### Access control (verified)

| Path | Rule |
|------|------|
| `swapBuy` / `swapSell` | `isSystemUser` (+ block/temp/circuit) |
| `swapBuyFor` / `swapSellFor` / prepaid | **`executor` only** (Controller) |
| Reserves withdraw / price / fee recipient / executor | **Multisig** |
| `rescueStuck` | Admin; surplus only |
| Controller Internal | EIP-712 mandatory — bypass nahi |

**RACE wallet transfer fee + USDT swap fee:** docs/code ke mutabiq Multisig must `setFeeExempt(InternalSwap)` aur `setFeeExempt(Controller)` — warna FoT/attribution mismatch se **revert** (fail-closed), silent double-fee drain design nahi.

---

## 3. Contract-by-contract results

### RaceCoinNext (`RaceCoin.sol`)

| Check | Result |
|-------|--------|
| MAX 150M / initial 1M / expenseFee default 0 / max 4% | **OK** |
| Future DEX: `buyFeeBps`/`sellFeeBps`, `dexFeeEnabled=false`, cap 1000 bps | **OK** — transfer par deduct **nahi** |
| Multisig-only fee/DEX config + `withdrawDexFeeUsdt` → quote + recipient | **OK** |
| Official Pair SELL fail-closed (`gateway unset` / `use gateway`) | **OK** |
| InternalSwap 2% pe effect | **Nahi** — alag knobs |

### RaceInternalSwap

| Check | Result |
|-------|--------|
| BUY 0% / SELL 2% locked (`setSwapFeeBps` only 200) | **OK** |
| Reserve accounting + prepaid under-collateral guard | **OK** |
| Reentrancy on swap/deposit/withdraw/rescue | **OK** |
| Executor pause | **Medium** (DoS) |

### RaceSwapController

| Check | Result |
|-------|--------|
| `pancakeEnabled` default false | **OK** |
| Internal EIP-712 nonce/deadline/epoch | **OK** |
| Pancake SELL fee USDT gross se; Internal se independent | **OK** |
| Pancake paths bina EIP-712 | **Low** (jab enable ho) |

### RaceMultiSigV3

| Check | Result |
|-------|--------|
| REQUIRED=3, SIGNER_COUNT=5, TIMELOCK=0 | **OK** (design) |
| Replay / failed call rollback / nonReentrant | **OK** |
| 3 signers instant power | **Medium governance** |

### RaceIncomeVault

| Check | Result |
|-------|--------|
| Signer + deadline + replay maps | **OK** |
| `depositLiquidity` pool-only | **OK** |
| Ownable2Step → owner must be V3 | **Ops dependency** |

---

## 4. Findings (severity)

### Critical

**None confirmed** in current source review.

### High

**None confirmed** as remote unauthorized fund theft with correct Multisig wiring.

### Medium

| ID | File:Function | Problem | Danger | Fix | Blocker? |
|----|---------------|---------|--------|-----|----------|
| M1 | `RaceCoin.sol` `_guardMarketTrade` | Sirf `officialPair` gated | Unofficial pair pe gateway fee miss | Liquidity sirf official pair; monitor | No (ops) |
| M2 | `RaceInternalSwap.sol` `pause`/`unpause` | Executor bhi pause | Compromised Controller → trade DoS | Pause Multisig-only consider (baad mein) | No |
| M3 | `RaceMultiSigV3.sol` `TIMELOCK` | 0 delay | 3 colluders turant call | Signer process / dual control | Accepted design |
| M4 | `RaceCoin.sol` `setQuoteToken` | `!= address(this)` check nahi | Misconfig → `withdrawDexFeeUsdt` galat asset | Deploy pe USDT only; code harden later | Ops yes |

### Low / Info

| ID | File:Function | Note |
|----|---------------|------|
| L1 | Controller `buyPancake`/`sellPancake` | Pancake ON hone par public (no EIP-712) |
| L2 | Deploy wiring | `feeExempt` + `tradeGateway` + `executor` mandatory |
| L3 | IncomeVault domain/signer | Owner=V3; protect settlementSigner |
| I1 | DEX fee slots | Internal SELL 2% silently change **nahi** karte |

---

## 5. Missing checks / deployment dependencies

1. Reuse **existing** `RaceMultiSigV3` — naya Multisig mat banao.  
2. Legacy **V2** stack / ops confuse mat karo.  
3. `RaceSwapController` = only production `tradeGateway`.  
4. `RaceUSDTGateway` / `RaceSwapGatewayDirect` **deploy mat karo** is stack ke liye.  
5. Fresh RaceCoinNext bytecode (DEX fee readiness) pehle se live purane token se alag ho sakta hai — inventory verify karo.  
6. Script: `contracts/scripts/deploy-full-ecosystem-v3-testnet.js` default **DRY_RUN**.

---

## 6. Tests (evidence)

```text
Command:  cd contracts && npx hardhat test
Result:   396 passing (26s)
Failed:   0
Skipped:  0 (not reported)
Exit:     0
```

Coverage includes Internal BUY/SELL, 2% fee, distribution, Multisig V3, IncomeVault security, Pair gateway fail-closed, DEX fee readiness, Controller pancake default-off.

**Is audit ke dauran koi code change nahi kiya.**

---

## 7. READY / NOT READY

| Target | Status |
|--------|--------|
| **Testnet** | **CONDITIONAL READY** — Critical=0; pehle ops checklist complete |
| **Mainnet** | **NOT READY** jab tak Medium ops + signer process + full wiring dry-run verified na ho |

### Exact blockers before Testnet broadcast

1. Multisig V3 address confirm + reuse (no new Multisig).  
2. `setFeeExempt(Controller)` + `setFeeExempt(InternalSwap)`.  
3. `setExecutor(Controller)` on InternalSwap.  
4. `setTradeGateway(Controller)` + `setQuoteToken(real USDT)` + `setOfficialPair`.  
5. `pancakeEnabled` false at go-live.  
6. IncomeVault `transferOwnership(V3)` + V3 `acceptOwnership`.  
7. `authSigner` production key (not random deployer forever).  
8. Internal reserves seed; Pancake LP alag (optional later).  
9. Confirm `quoteToken` **never** RaceCoin itself.  
10. `DRY_RUN=0` + explicit confirm env only after checklist sign-off.

### Solidity change required before Testnet?

**No Critical/High code fix mandatory** for conditional testnet — agar checklist follow ho.  
Optional harden (recommended before Mainnet): `setQuoteToken` reject `address(this)`; optionally Multisig-only pause.

---

## 8. Final deployment sequence (checklist)

1. Reuse RaceMultiSigV3  
2. Deploy RaceCoinNext(V3)  
3. Deploy/reuse testnet USDT  
4. Deploy RaceInternalSwap(admin, V3, race, usdt, price)  
5. Deploy RaceSwapController(V3, race, usdt, internal, router, feeRecipient, authSigner)  
6. Deploy RaceIncomeVault → ownership to V3  
7. V3 config: quote, pair, feeExempt, tradeGateway, tradingController, executor, feeRecipient (Internal), system users as needed  
8. Keep `pancakeEnabled=false`, `dexFeeEnabled=false`  
9. Seed Internal vault  
10. Smoke: BUY 0%, SELL 2%, Pair direct sell revert, unauthorized withdraw revert  

---

## Files reviewed

- `contracts/src/RaceCoin.sol`
- `contracts/src/RaceInternalSwap.sol`
- `contracts/src/RaceSwapController.sol`
- `contracts/src/RaceMultiSigV3.sol`
- `contracts/src/RaceIncomeVault.sol`
- Deploy script: `contracts/scripts/deploy-full-ecosystem-v3-testnet.js`
- Tests: full Hardhat suite

**STOP:** No deploy performed in this audit.

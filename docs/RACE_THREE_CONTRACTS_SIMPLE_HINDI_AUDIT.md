# RACE — Teen Main Contracts: Simple Hindi Audit

**Date:** 2026-12-03  
**Mode:** READ-ONLY — sirf Solidity padha; koi contract change / deploy / transaction nahi.  
**Scope:** `RaceCoinNext`, `RaceInternalSwap`, `RaceSwapController`

---

## 1. Introduction

**RACE system** ek blockchain token + trading system hai:

- **RACE** = company ka token (jaise digital coin).
- Users **USDT** dekar RACE kharid sakte hain (**BUY**), aur RACE bechkar USDT wapas le sakte hain (**SELL**).
- Fees, security, aur mint rules alag-alag layers par control hote hain.

### Yeh teen contracts alag kyun hain?

| Contract | Simple role |
|----------|-------------|
| **RaceCoinNext** | Token khud — kitna mint ho sakta hai, transfer rules, Pair pe direct SELL block |
| **RaceInternalSwap** | Andar ka vault — fixed price pe RACE ↔ USDT, reserves rakhta hai |
| **RaceSwapController** | User ka main door — Internal vault ya PancakeSwap dono yahan se |

Agar sab ek hi contract mein hota, to:

- Token ke mint/blacklist rules swap ke Router code ke saath mil jaate,
- Fee bypass aur reentrancy ka risk badhta,
- Audit mushkil hota.

Isliye **alag-alag zimmedari** rakhi gayi hai.

---

## 2. Contract-wise Explanation

### 2.1 RaceCoinNext (`RaceCoin.sol`)

| Topic | Explanation |
|-------|-------------|
| **Contract name** | `RaceCoinNext` (symbol `RACE`) |
| **Solidity file path** | `contracts/src/RaceCoin.sol` |
| **Main purpose** | RACE token banana/chalana: max supply, mint buckets, wallet transfer fee, blacklist/freeze, pause modes, official Pancake pair pe BUY/SELL guard |
| **Important functions** | `incomeMint`, `emergencyMint`, `setFeeBps`, `setTradeGateway`, `attributeSell`, `setOfficialPair`, `setTradingMode`, `addBlackList`, `freeze`/`unfreeze`, `_update` (transfer hook), `_guardMarketTrade` |
| **Who can call** | Bahut saari admin: sirf **`multisig`**. Mint income: **`incomeModule`**. Sell attribution: **`tradeGateway`**. Trading mode: **`multisig` ya `tradingController`**. Normal transfer: koi bhi holder |
| **What data/assets** | RACE balances (ERC20), freeze amounts, fee/config addresses, anti-bot counters — **USDT nahi rakhta** |
| **Communicates with** | Multisig (immutable), IncomeModule, TradeGateway (Controller), Official Pair, Quote token |
| **Security checks** | Multisig bytecode (V2/V3), `MAX_SUPPLY`, blacklist, freeze, fail-closed pair SELL, circuit breaker, ReentrancyGuard on mint/rescue |

#### Important functions (simple Hindi)

- **`incomeMint`** — IncomeModule user ko RACE mint karta hai (staking/referral wagaira). Record ID dobara use nahi ho sakti.
- **`emergencyMint`** — Sirf Multisig; pehle se set `adminWallet` ko expense bucket se mint.
- **`setFeeBps`** — Wallet-to-wallet transfer commission (default 0, max 4%).
- **`setTradeGateway`** — Kaunsa contract Pair pe SELL karne se pehle `attributeSell` karega.
- **`attributeSell`** — Gateway batata hai: “yeh SELL is user ka hai, itni RACE”.
- **`_guardMarketTrade`** — Official Pair pe transfer aaye to BUY/SELL rules + fee-bypass rokna.
- **`setTradingMode`** — `NORMAL` / `EMERGENCY` / `FULL_PAUSE`.

---

### 2.2 RaceInternalSwap

| Topic | Explanation |
|-------|-------------|
| **Contract name** | `RaceInternalSwap` |
| **Solidity file path** | `contracts/src/RaceInternalSwap.sol` |
| **Main purpose** | System vault: fixed `priceUsdtPerRace` pe BUY/SELL; RACE + USDT **reserves** |
| **Important functions** | `deposit` / `depositBoth`, `swapBuy` / `swapBuyFor`, `swapSell` / `swapSellFor`, `quoteBuyRaceOut`, `quoteSellUsdtOut`, `withdraw`, `setExecutor`, `pause`/`unpause`, `rescueStuck` |
| **Who can call** | Direct `swapBuy`/`swapSell`: **system users**. `*For`: sirf **`executor`** (Controller). Reserves withdraw: **Multisig**. Stuck release: **`admin`**. Pause: Multisig **ya** executor |
| **What data/assets** | `reserveRace`, `reserveUsdt`, price, feeRecipient, bot locks |
| **Communicates with** | Race token, USDT token, Multisig, admin, executor (Controller) |
| **Security checks** | ReentrancyGuard, pause/circuit, anti-bot, insolvency checks, SELL fee locked 2% |

#### Important functions (simple Hindi)

- **`quoteBuyRaceOut`** — Kitni RACE milegi; **fee hamesha 0**.
- **`quoteSellUsdtOut`** — Kitna USDT; **2% fee USDT se**.
- **`swapBuyFor`** — Controller user se USDT khinchta hai, vault se RACE bhejta hai.
- **`swapSellFor`** — Controller user se RACE khinchta hai, net USDT bhejta hai, fee alag.
- **`setExecutor`** — Multisig batata hai Controller address.
- **`deposit` / `depositBoth`** — Koi bhi vault mein liquidity daal sakta hai.
- **`withdraw`** — Sirf Multisig reserves nikaal sakta hai (purpose string zaroori).

---

### 2.3 RaceSwapController

| Topic | Explanation |
|-------|-------------|
| **Contract name** | `RaceSwapController` |
| **Solidity file path** | `contracts/src/RaceSwapController.sol` |
| **Main purpose** | User-facing entry: Internal vault + PancakeSwap; Pancake SELL pe 2% USDT fee; EIP-712 auth Internal path pe |
| **Important functions** | `buyInternal`, `sellInternal`, `buyPancake`, `sellPancake`, `pause`, `unpause`, `fullPause`, `setOfficialPair`, `setAuthSigner`, `attributeSell` (via token) |
| **Who can call** | BUY/SELL: koi user (Internal pe valid signature). Admin: **sirf Multisig** |
| **What data/assets** | Temporary USDT/RACE during Pancake sell; feeRecipient, authSigner, officialPair flag — long-term vault nahi |
| **Communicates with** | RaceCoinNext, RaceInternalSwap, Pancake Router, Multisig, feeRecipient, authSigner |
| **Security checks** | ReentrancyGuard, mode checks, EIP-712 nonce/epoch, pair must match token’s officialPair |

#### Important functions (simple Hindi)

- **`buyInternal` / `sellInternal`** — Website signature (`authSigner`) ke baad vault swap.
- **`buyPancake` / `sellPancake`** — Pancake Router se market swap; SELL pe Controller fee kaat’ta hai.
- **`pause`** — Token ko **EMERGENCY** (Pair band); Pancake flag off; vault Internal alag chal sakta hai.
- **`fullPause`** — Token **FULL_PAUSE** + Internal vault pause + Pancake off.
- **`sellFeePreview`** — 2% fee kitna hoga, dikhata hai.

---

## 3. How All Three Work Together

```text
                    ┌─────────────────────┐
                    │   User (Wallet)     │
                    └──────────┬──────────┘
                               │ buyInternal / sellInternal
                               │ buyPancake  / sellPancake
                               ▼
                    ┌─────────────────────┐
                    │ RaceSwapController  │  ← main door + Pancake fee
                    └─────┬─────────┬─────┘
                          │         │
           swapBuyFor /   │         │ Router swap + attributeSell
           swapSellFor    │         │
                          ▼         ▼
              ┌─────────────────┐   ┌──────────────────┐
              │ RaceInternalSwap│   │ PancakeSwap Pair │
              │ (vault reserves)│   │ + Router         │
              └────────┬────────┘   └────────┬─────────┘
                       │ RACE/USDT           │ RACE transfer
                       ▼                     ▼
              ┌────────────────────────────────────────┐
              │           RaceCoinNext (RACE)          │
              │  transfers + fail-closed Pair SELL     │
              └────────────────────────────────────────┘
```

**Har step ki zimmedari**

1. **User** — Controller function call + token approve.
2. **Controller** — Auth / mode / Router / fee (Pancake SELL).
3. **InternalSwap** — Fixed-price vault accounting.
4. **Pancake** — Market price liquidity (alag pool).
5. **RaceCoinNext** — Asli RACE move; Pair SELL bina gateway ke reject.

---

## 4. BUY Process — Step by Step

### 4.A Internal BUY (recommended system path)

1. **Request receive:** `RaceSwapController.buyInternal(...)`  
   File: `RaceSwapController.sol` ~lines 225–241
2. Checks: amount > 0, deadline, not FULL_PAUSE, **EIP-712 signature** (`_consumeAuthIfRequired`).
3. Call: `internalSwap.swapBuyFor(msg.sender, usdtAmount, minRaceOut)`  
   File: `RaceInternalSwap.sol` ~275–284 → `_swapBuy` ~312–341
4. **USDT kahan jata hai?** User → **RaceInternalSwap** (`safeTransferFrom` USDT).
5. **RACE kahan se?** Vault ke **`reserveRace`** se (pehle deposit hona chahiye). Naya mint nahi.
6. **RACE transfer:** `IERC20(raceToken).safeTransfer(user, raceOut)` InternalSwap ke andar.
7. **BUY fee 0%?** Haan — `BUY_FEE_BPS = 0`; `quoteBuyRaceOut` mein `feeUsdt = 0`.  
   Controller mein bhi `BUY_FEE_BPS = 0`; Internal buy pe koi alag fee nahi.
8. **Reject ho sakta hai jab:** bad auth/nonce, FULL_PAUSE, vault paused/circuit, blocked user, max buy, slippage, kam `reserveRace`, USDT FoT mismatch.

### 4.B Pancake BUY

1. **`buyPancake`** (~262–278).
2. Controller user se USDT leta hai → Router `swapExactTokensForTokens` → **RACE seedha user wallet** mein.
3. **BUY fee Controllerside:** code mein **koi USDT fee nahi** kaati.
4. Note: Pair se RACE aane par Token `_guardMarketTrade` anti-bot (agar on ho) apply ho sakta hai.

---

## 5. SELL Process — Step by Step

### 5.A Internal SELL

1. **Request:** `RaceSwapController.sellInternal(...)` ~243–260
2. Auth + not FULL_PAUSE.
3. `internalSwap.swapSellFor(user, raceAmount, minUsdtOut)` → `_swapSell` ~343–369
4. **RACE kahan?** User → InternalSwap vault; `reserveRace` badhta hai.
5. **2% fee:** `feeUsdt = (grossUsdt * 200) / 10000` via `feeOnUsdt` / `SELL_FEE_BPS = 200`
6. **Fee kisko?** Agar `feeRecipient != 0` → USDT feeRecipient; warna fee wapas `reserveUsdt` mein (`_payFee`).
7. **Net USDT** user ko `safeTransfer`.
8. **Token gateway?** Internal SELL Pair touch nahi karti — `attributeSell` yahan zaroori nahi.

### 5.B Pancake SELL

1. **Request:** `sellPancake(...)` ~280–309
2. Controller user se RACE pull (`safeTransferFrom`) — isliye Token pe Controller ideally **`feeExempt`**.
3. **`race.attributeSell(msg.sender, received)`** — Token ko seller batata hai.
4. Router se RACE → USDT (**USDT Controller pe aata hai**).
5. Fee: `feeUsdt = usdtGross * 200 / 10000` → `feeRecipient`; baaki user.
6. Token `_guardMarketTrade`: `from == tradeGateway` + attribution match zaroori (~755–770).

### Gateway unset?

Agar `officialPair` set hai aur `tradeGateway == address(0)`:

- Non-Multisig Pair SELL → **`RACE: gateway unset`** (fail-closed).

### Direct Pancake Pair/Router SELL (Controller skip)?

- Agar gateway set hai aur user seedha Pair ko RACE bheje → **`RACE: use gateway`**.
- Multisig exception (LP/treasury).
- **Net:** Normal user Controller bypass karke free SELL **nahi** kar sakta (jab Pair + Gateway sahi configure hon).

---

## 6. Fee and Tokenomics Table

| Rule | Expected | Actual Code Value | Status | Evidence |
|------|----------|-------------------|--------|----------|
| Maximum RACE supply | 150M | `150_000_000 ether` | **PASS** | `RaceCoin.sol` L39 `MAX_SUPPLY` |
| Initial mint | 1M | `1_000_000 ether` → Multisig | **PASS** | L40, L221 |
| BUY fee | 0% | Internal `BUY_FEE_BPS = 0`; Controller `BUY_FEE_BPS = 0`; Pancake buy no fee cut | **PASS** | Internal L54; Controller L58; `buyPancake` |
| SELL fee | 2% USDT | `SELL_FEE_BPS = 200` (dono) | **PASS** | Internal L55; Controller L59; `_swapSell` / `sellPancake` |
| Wallet transfer fee default | 0% | `transferFeeBps` default unset = 0 | **PASS** | L67; `_walletTransferFee` returns 0 if 0 |
| Maximum transfer fee | 4% | `MAX_TRANSFER_FEE_BPS = 400` | **PASS** | L50; `setFeeBps` L302 |

**Extra note (code):** Token ke `buyFeeBps` / `sellFeeBps` sirf **future config** hain — Token khud unhe collect **nahi** karta (comments L30–32, `setFutureFeeConfig`). Asli trade fee Internal/Controller pe hai.

---

## 7. Contract Connection Table

| From Contract | To Contract | Function Called | Purpose |
|---------------|-------------|-----------------|---------|
| RaceSwapController | RaceInternalSwap | `swapBuyFor` / `swapSellFor` | Vault BUY/SELL |
| RaceSwapController | RaceInternalSwap | `quoteBuyRaceOut` / `quoteSellUsdtOut` | Quote / event fee |
| RaceSwapController | RaceInternalSwap | `pause` (via `fullPause`) | Vault band |
| RaceSwapController | RaceCoinNext | `attributeSell` | Pancake SELL attribution |
| RaceSwapController | RaceCoinNext | `setTradingMode` | Emergency / recover / full pause |
| RaceSwapController | Pancake Router | `swapExactTokensForTokens` | Market BUY/SELL |
| RaceInternalSwap | RaceCoinNext (ERC20) | `transfer` / `transferFrom` | RACE move |
| RaceInternalSwap | USDT (ERC20) | `transfer` / `transferFrom` | USDT move |
| Multisig (off these 3) | RaceCoinNext | `setTradeGateway`, `setOfficialPair`, `setFeeExempt`, … | Wiring |
| Multisig | RaceInternalSwap | `setExecutor`, `withdraw`, … | Wiring / reserves |

### Important addresses (simple meaning)

| Name | Meaning |
|------|---------|
| **`multisig`** | 3-of-5 governance wallet; fees, pair, pause, blacklist wagaira |
| **`tradeGateway`** | Token pe set; Pair SELL sirf iske through + attribution |
| **`tradingController`** | Token pe; Multisig ke saath `setTradingMode` call kar sakta hai (Controller ko set kiya jata hai) |
| **`executor`** | InternalSwap pe; sirf yeh `swapBuyFor`/`swapSellFor` chala sakta hai |
| **`authSigner`** | Off-chain signature deta hai Internal BUY/SELL ke liye |
| **`feeRecipient`** | SELL USDT fee ka wallet (Controller pe required; Internal pe optional) |
| **`admin` (Internal)** | Immutable; sirf **stuck** funds (reserves ke upar), reserves withdraw nahi |
| **`officialPair`** | Official RACE/USDT Pancake pair |

---

## 8. Security and Admin Permissions

### Multisig-only (examples)

**RaceCoinNext:** `setFeeBps`, `setTradeGateway`, `setOfficialPair`, blacklist/freeze, most config, `emergencyMint`, rescue.  
**InternalSwap:** `withdraw`, `setExecutor`, price, system users, most anti-bot config.  
**Controller:** `pause`/`unpause`/`fullPause`, `setOfficialPair`, `setFeeRecipient`, `setAuthSigner`, `rescueToken`.

### Deployer fees badal sakta hai?

- **Nahi** — fees Multisig functions se. Deployer ke paas Token/Controller pe permanent fee power **nahi** (immutable `multisig`).
- Internal `setSwapFeeBps` sirf value **200** accept karta hai (locked).
- **Exception:** Internal `admin` stuck rescue — agar deploy pe admin = deployer, stuck funds nikaal sakta hai (reserves nahi).

### Koi bhi trading pause kar sakta hai?

- **Nahi.** Controller pause/fullPause = Multisig.  
- Internal `pause`/`unpause` = Multisig **ya** executor (Controller). Public user nahi.

### Blacklist / freeze?

- Sirf Multisig: `addBlackList`, `freeze`, `unfreeze` (RaceCoinNext).

### Direct Pair/Router SELL bypass?

- Configured stack mein **block** (`RACE: use gateway` / `gateway unset`).  
- Wiring galat ho (gateway unset + pair set) to non-Multisig SELL fail; free bypass intentionally nahi.

### EMERGENCY vs FULL_PAUSE

| Mode | Token | Pancake (Controller) | Internal vault |
|------|-------|----------------------|----------------|
| **EMERGENCY** (`Controller.pause`) | Pair trades block | `pancakeEnabled=false` | Code ke hisaab se chal sakta hai (Pair touch nahi) |
| **FULL_PAUSE** (`fullPause`) | Saari transfers pause | off | Internal bhi `pause()` |

### Risky / special notes

1. Direct `swapBuy`/`swapSell` Internal pe — agar address `isSystemUser`, Controller EIP-712 skip ho sakta hai.  
2. `buyPancake` pe EIP-712 nahi (public path).  
3. Controller `unpause()` Internal vault ko auto-unpause **nahi** karta.  
4. Operational: Multisig ko `setTradeGateway(Controller)`, `setExecutor(Controller)`, `setFeeExempt(Controller)` set karna **zaroori**.

---

## 9. Real-Life Examples (illustrative only — live tx nahi)

### Example A — BUY 1,000 USDT (Internal)

Maan lo `priceUsdtPerRace = 1e18` (1 USDT = 1 RACE):

1. User `buyInternal(1000e18, minOut, …, signature)`.
2. Vault ko 1000 USDT milte hain.
3. `raceOut = 1000e18 / price = 1000 RACE`.
4. Fee USDT = **0**.
5. User ko **1000 RACE**; reserves: USDT +1000, RACE −1000.

### Example B — SELL jisme gross USDT = 1,000 (Internal ya Pancake fee math)

Gross USDT out = **1000 USDT**:

- Fee = `1000 * 200 / 10000` = **20 USDT** → fee wallet (ya Internal mein reserves agar recipient 0).
- User net = **980 USDT**.

Pancake path mein yeh calculation Controller `sellPancake` mein hoti hai; Internal path mein `_swapSell` + `_payFee`.

---

## 10. Problems and Missing Features

| # | Finding | File | Function / location | Hindi explanation | Severity |
|---|---------|------|---------------------|-------------------|----------|
| 1 | Direct Internal swap Controller bypass | `RaceInternalSwap.sol` | `swapBuy` / `swapSell` L264–298 | Agar Multisig kisi EOA ko `isSystemUser` de, woh bina EIP-712 vault use kar sakta hai | **Medium** (config risk) |
| 2 | `unpause` Internal restore nahi karta | `RaceSwapController.sol` | `unpause` L165–170 vs `fullPause` L173–181 | FULL_PAUSE ke baad vault alag se unpause karna padega | **Medium** (ops) |
| 3 | FeeExempt wiring code mein force nahi | `RaceSwapController.sol` | `sellPancake` L286–288 comment | Agar Controller feeExempt nahi, transfer fee SELL tod sakti hai | **High** (ops/config) |
| 4 | Gateway/executor wiring off-chain | RaceCoin `setTradeGateway`; Internal `setExecutor` | Multisig calls | Bhoolne se Pair SELL fail ya executor fail | **High** (ops) |
| 5 | Token `buyFeeBps`/`sellFeeBps` unused | `RaceCoin.sol` | `setFutureFeeConfig` L292–297 | Confusion: lagta hai Token fee leta hai, leta nahi | **Informational** |
| 6 | Immutable `admin` stuck rescue | `RaceInternalSwap.sol` | `rescueStuck` L571; constructor `admin` | Deployer-as-admin permanent stuck-power | **Medium** (design; V3 plan admin=Multisig se mit'ta hai) |
| 7 | Internal feeRecipient = 0 | `_payFee` L741–750 | Fee vault mein rehti hai — alag “fee wallet” nahi | **Informational** |
| 8 | `sellInternal` fee event pehle quote se | Controller L256–259 | FoT pe quoted fee vs actual thoda mismatch event mein | **Low** |
| 9 | Pancake BUY bina auth | `buyPancake` L262 | Public market — intentional, lekin bot surface alag | **Informational** |
| 10 | Anti-bot RaceCoin default off | `antiBotEnabled` default false | Pair pe limits tabhi jab Multisig enable kare | **Informational** |

**Critical fee-bypass (configured fail-closed path):** Code evidence se Pair SELL bypass **block** hai. Critical “free SELL” bug **is audit scope mein confirm nahi** hua — jab tak gateway unset + galat assumptions na hon.

---

## 11. Final Summary

1. **Har contract kya karta hai?**  
   - **RaceCoinNext** = RACE token + supply + transfer/pair guards.  
   - **RaceInternalSwap** = Fixed-price vault reserves + 0% buy / 2% sell.  
   - **RaceSwapController** = User door + Pancake + auth + Pancake 2% fee.

2. **Teen kyun zaroori?** Alag custody (token vs vault vs router entry), fail-closed Pair SELL, aur fee enforcement alag layer pe.

3. **Connection code ke hisaab se sahi?** Haan **design** sahi hai: Controller → Internal `*For` + Token `attributeSell`. Runtime pe Multisig wiring zaroori.

4. **BUY sahi?** Haan — Internal 0% fee; Pancake buy pe Controller fee nahi.

5. **SELL sahi?** Haan — Internal aur Pancake dono 2% USDT gross pe (constants + math).

6. **2% USDT SELL enforce?** Haan — `SELL_FEE_BPS = 200` Internal + Controller; Pair bypass Token guard se.

7. **Testnet deploy se pehle fix/verify?**  
   - Wiring checklist: gateway, executor, feeExempt, officialPair dono jagah, feeRecipient, authSigner.  
   - Confirm Internal `admin` = Multisig (na ki leftover deployer).  
   - Document `fullPause` recovery (Internal unpause).  
   - System-user list tight rakho.

8. **Unverified (is report ke bahar):** Live Testnet balances, actual Multisig signer keys, off-chain authSigner process, Pancake LP depth, RaceIncomeVault (is 3-contract scope mein nahi).

---

## Inspected source files

| File | Contract |
|------|----------|
| `contracts/src/RaceCoin.sol` | `RaceCoinNext` |
| `contracts/src/RaceInternalSwap.sol` | `RaceInternalSwap` |
| `contracts/src/RaceSwapController.sol` | `RaceSwapController` |

*(Interfaces used for understanding only: `IPancakeRouter` imports inside these files.)*

**STOP.** Solidity mein koi change / deploy / tx is audit mein nahi kiya gaya.

# RACE Swap Contract — Client Function Guide

**Contract:** `RaceSwapController`  
**Date:** 2026-12-03  
**Language:** Client / business Hindi + technical names  
**Purpose:** Ye document client ko samjhane ke liye hai — har function kya karta hai, kaun call karta hai, fee / burn / security kaise lagti hai.

---

## 1) Swap system ka simple picture

```
User (App / Wallet)
        │
        ▼
 RaceSwapController   ←── main entry (buy / sell / pause / config)
        │
        ├──► RaceInternalSwap   (aaj active vault — Internal BUY/SELL)
        │
        └──► Pancake Router     (future DEX — abhi default OFF)
                │
                └──► RaceCoin (RACE token)  ← sell-burn + trade gateway rules
```

| Route | Status aaj | Fee model |
|-------|------------|-----------|
| **Internal BUY** | Active | BUY fee **0%**. Optional BUY USDT distribution (Multisig on kare to) |
| **Internal SELL** | Active | SELL **2% USDT** (vault). Token sell-burn **1% RACE** (jab Multisig market register kare) |
| **Pancake BUY / SELL** | Default **OFF** | Multisig `setPancakeEnabled(true)` ke baad; SELL pe USDT fee + optional RACE sell-burn |

**Important:** Multisig = 3-of-5. Koi single admin fee / route / pause permanently hijack nahi kar sakta.

---

## 2) Fixed business rules (locked behaviour)

| Rule | Value |
|------|--------|
| BUY fee (swap side) | **0%** |
| Internal SELL fee | **2% USDT** |
| Default Pancake | **OFF** |
| Pancake SELL fee default | **2% USDT** (Multisig change kar sakta hai, max 10%) |
| Token sell-burn (RACE) | Default **1%**, lifetime cap **4 Crore RACE**, Multisig % / address change |
| BUY distribution (optional enable) | **Locked ratio only:** Liquidity 55% / Treasury 20% / BTC·Crypto·Forex 10% / Personal 10% / Validators 5% |

---

## 3) User-facing functions (App se call)

### 3.1 `buyInternal(...)`
**Kaam:** User USDT dekar Internal vault se RACE kharidta hai.

**Steps (simple):**
1. Deadline + amount check  
2. Backend **auth signature** verify (EIP-712)  
3. Agar distribution **OFF** → poora USDT vault mein → RACE user ko  
4. Agar distribution **ON** → USDT pehle 6 wallets mein split → sirf **Liquidity** hissa vault mein → us hisaab se RACE  

**Fee:** BUY **0%**.  
**Return:** `raceOut` (kitna RACE mila).

---

### 3.2 `sellInternal(...)`
**Kaam:** User RACE bechkar USDT leta hai (Internal vault).

**Steps:**
1. Auth signature  
2. Controller Internal vault ko `swapSellFor` call karta hai  
3. Vault RACE pull karta hai → (agar registered) token **sell-burn** → bachi RACE pe USDT quote → **2% USDT fee** → net USDT user ko  

**Fee:** 2% USDT + optional 1% RACE burn.  
**Return:** `usdtOut` (net USDT).

---

### 3.3 `buyPancake(...)`
**Kaam:** Future Pancake/DEX pe USDT → RACE.

**Kab chalta hai:** Sirf jab Multisig ne `pancakeEnabled = true` + official pair set kiya ho + token NORMAL mode.

**Steps:** USDT pull → optional BUY distribution → Router swap → RACE seedha user wallet.

---

### 3.4 `sellPancake(...)`
**Kaam:** Future Pancake/DEX pe RACE → USDT.

**Steps:**
1. User se RACE pull  
2. Token `takeSellBurn` (agar Controller sell-burn market registered)  
3. Net RACE Router se USDT mein swap  
4. Gross USDT se Pancake sell fee (default 2%) `feeRecipient` ko  
5. Net USDT user ko  

**Security:** Direct Pair/Router bypass token gateway se block hota hai — fee skip nahi.

---

## 4) Quote / preview (read-only — UI ke liye)

| Function | Client ko kya dikhata hai |
|----------|---------------------------|
| `quoteInternalBuy(usdtIn)` | Kitna RACE milega (distribution ON ho to Liquidity slice pe quote) |
| `quoteInternalSell(raceIn)` | Kitna USDT + kitna 2% fee |
| `sellFeePreview(usdtGross)` | Pancake SELL pe fee vs net |
| `previewBuyDistribution(grossUsdt)` | 6 buckets mein USDT kaise kate + swap ke liye net |
| `getDistributionConfig()` | Distribution ON/OFF + bps + wallets |
| `getDistributionWallets()` | Sirf 6 wallet addresses |
| `DOMAIN_SEPARATOR()` | Auth signature domain (backend EIP-712) |

---

## 5) Multisig-only control functions (3-of-5)

Ye functions **user call nahi** kar sakta. Sirf Multisig.

### 5.1 Safety / pause

| Function | Effect |
|----------|--------|
| `pause()` | Token **EMERGENCY** mode + Pancake force OFF. External pair trades band; Internal carefully continue policy token pe |
| `unpause()` | Token **NORMAL** mode. Pancake auto-ON **nahi** hota |
| `fullPause()` | Token **FULL_PAUSE** + Internal vault pause + Pancake OFF — almost sab band |

### 5.2 Fee / signer / router

| Function | Effect |
|----------|--------|
| `setFeeRecipient(address)` | Pancake SELL USDT fee kahan jaye |
| `setPancakeSellFeeBps(bps)` | Pancake SELL fee % (max 10%) |
| `setAuthSigner(address)` | Naya backend signer + `authEpoch++` (purani signatures invalid) |
| `setRouter(address)` | Pancake Router update; pair reset |
| `setOfficialPair(address)` | Official RACE/USDT pair verify karke set |
| `setPancakeEnabled(bool)` | DEX route ON/OFF (ON ke liye pair + fee recipient zaroori) |

### 5.3 BUY USDT distribution (ratio locked)

| Function | Effect |
|----------|--------|
| `setDistributionConfig(bps[5], wallets[5])` | **bps must be exactly** 55/20/10/10/5 — any other ratio reverts. Wallets set; Liquidity wallet = `address(0)` |
| `setDistributionWallet(category, wallet)` | Ek non-liquidity wallet change (1..4) |
| `setDistributionEnabled(bool)` | Distribution live ON/OFF |

**Locked categories (Referral hata diya):**
0. Liquidity — **55%**  
1. Treasury — **20%**  
2. BTC, Crypto & Forex — **10%**  
3. Personal expenses — **10%**  
4. Validators — **5%**  

### 5.4 Rescue

| Function | Effect |
|----------|--------|
| `rescueToken(token, to, amount)` | Stuck ERC-20 nikalna — `to` **sirf Multisig** address |

---

## 6) Auth (signature) — user swap pe kyun zaruri

Internal `buyInternal` / `sellInternal` har baar **65-byte EIP-712 signature** maangte hain.

Signature mein hota hai:
- user address  
- route (Internal=1 / Pancake=2)  
- side (BUY=1 / SELL=2)  
- amount, minOut, nonce, deadline, authEpoch  

**Fayda:** Replay attack, wrong amount, expired order, purana signer — sab reject.

Backend `authSigner` se sign karta hai. Multisig signer rotate kare to `authEpoch` badalta hai → purani signatures fail.

---

## 7) Sell-burn (RACE token) — swap se connection

Burn logic **RaceCoin** mein hai; Swap usko call karta hai.

| Path | Kab burn |
|------|----------|
| Internal SELL | Vault pull ke baad `takeSellBurn` — Multisig ne InternalSwap ko `setSellBurnMarket` diya ho |
| Pancake SELL | Controller pull ke baad `takeSellBurn` — Multisig ne Controller ko market diya ho |
| BUY | Burn **nahi** |
| Wallet-to-wallet transfer | Burn **nahi** |

Default: **1% RACE** → burn address (`dEaD` ya Multisig-set). Cap: **4 Crore** total. Uske baad burn auto-stop.

---

## 8) Internal vault (`RaceInternalSwap`) — Controller ke peeche

Controller Internal route pe ye vault use karta hai. Client ke liye short:

| Area | Behaviour |
|------|-----------|
| BUY | 0% fee, fixed price se RACE out |
| SELL | 2% USDT fee + optional token sell-burn |
| Who can trade | Multisig `systemUser` allow-list (bot / abuse control) |
| Anti-bot | Temp restrict, window limits, circuit breaker (balance freeze nahi) |
| Price | Multisig `setPriceUsdtPerRace` |

### Liquidity add / withdraw (security)

Liquidity **InternalSwap vault** mein hoti hai (Controller mein LP function nahi).

| Function | Kaun | Rule |
|----------|------|------|
| `addLiquidity(raceAmount, usdtAmount)` | **Deploy-owner `admin` only** | **Dono** amount zaroori; RACE/USDT alag-alag (unequal) OK; jitna marzi |
| `deposit` / `depositBoth` | Sirf **admin** (public band) | One-side top-up / legacy |
| `withdrawLiquidity(raceAmt, usdtAmt, to, purpose)` | **Sirf Multisig 3-of-5** | Ek ya dono side; `type(uint256).max` = us side ka full reserve |
| `withdraw(token, to, amount, purpose)` | **Sirf Multisig** | Single-token withdraw |

**Deploy note:** constructor mein `admin` = company deploy-owner address (deposit), `multisig` = 3-of-5 (withdraw). Deployer baad mein khud withdraw nahi kar sakta.

User ideally **Controller** se aaye (auth + distribution + pause policy ek jagah).

---

## 9) Client FAQ (short)

**Q: Abhi live trading kahan se?**  
A: Internal route (`buyInternal` / `sellInternal`). Pancake default band.

**Q: BUY pe company kitna cut leti hai?**  
A: Swap BUY fee 0%. Agar distribution ON ho, USDT buckets mein jata hai; Liquidity hissa se hi RACE milta hai.

**Q: SELL pe user ko kya dikhe?**  
A: RACE becha → (optional 1% RACE burn) → bachi RACE pe USDT → usme se 2% USDT fee → net USDT wallet mein.

**Q: Pancake kab?**  
A: Multisig pair set + `setPancakeEnabled(true)` ke baad. Tab bhi SELL fee + sell-burn rules apply.

**Q: Koi ek wallet fee badal sakta hai?**  
A: Nahi. Sirf 3-of-5 Multisig.

**Q: Emergency mein kya hota hai?**  
A: `pause` / `fullPause` se external/DEX + (full pe) Internal bhi control. Multisig `unpause` se recover; Pancake phir se alag enable.

---

## 10) Status snapshot (is document ke time)

| Item | Status |
|------|--------|
| RaceSwapController code | Ready (tested) |
| Internal BUY 0% / SELL 2% USDT | Ready |
| BUY distribution 6-way | Ready (Multisig enable) |
| Pancake route | Code ready, **default OFF** |
| Token sell-burn 1% / 4 Cr | Token + Internal + Pancake path wired |
| Mainnet full stack deploy | Multisig V3 done; token/swap deploy alag GO pe |

---

**Contract file:** `contracts/src/RaceSwapController.sol`  
**Related:** `contracts/src/RaceInternalSwap.sol`, `contracts/src/RaceCoin.sol`

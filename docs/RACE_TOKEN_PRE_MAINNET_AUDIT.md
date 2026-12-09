# RaceCoinNext — Pre-Mainnet Token Audit (No Deploy)

**Date:** 2026-12-03  
**File:** `contracts/src/RaceCoin.sol` (`RaceCoinNext`)  
**Mainnet Multisig (ready to bind):** `0xd656Aba082159dC68E15F6Dabc07A8184edc4A39`  
**This step:** audit + tests only — **token NOT deployed**

---

## Verdict

| Item | Status |
|------|--------|
| Critical bugs | **0 confirmed** |
| High bugs | **0 confirmed** |
| Medium (ops/design) | quoteToken can be set to self; unofficial pair ungated; Multisig power |
| Hardhat token suites | **44 passing** |
| Bytecode EIP-170 | **24394 ≤ 24576** OK |
| Mainnet deploy this turn | **NOT DONE** (await your go) |

**CONDITIONAL READY** for Mainnet token deploy **after** you approve, binding constructor to Mainnet Multisig V3 above.

---

## Tokenomics (locked — verified in source)

| Constant | Value |
|----------|-------|
| MAX_SUPPLY | 150,000,000 |
| INITIAL_MINT | 1,000,000 → Multisig at construct |
| EXPENSE_ALLOCATION | 30,000,000 (emergencyMint only) |
| ICO_ALLOCATION | 600,000 (reserved; no mint fn yet) |
| INCOME_ALLOCATION | remainder (~118.4M) via incomeModule only |
| transferFeeBps default | 0 (cap 400 = 4%) |
| Future DEX fee slots | buyFeeBps/sellFeeBps; dexFeeEnabled default **false** |

---

## Access / mint paths

| Path | Who | Multisig each time? |
|------|-----|---------------------|
| `incomeMint` | `incomeModule` only | **No** (setup once) |
| `emergencyMint` | Multisig | Yes (expense bucket) |
| Config (fees, pair, gateway, pause, blacklist…) | Multisig | Yes |
| `attributeSell` | `tradeGateway` only | No |
| `setTradingMode` | Multisig **or** tradingController | — |

Constructor accepts Multisig **V2 or V3** codehash + REQUIRED=3 + SIGNER_COUNT=5.

---

## Security checks covered by tests

- Fake multisig rejected  
- Supply / income / expense caps  
- Income module-only mint; unique recordId  
- Blacklist / freeze / pause; no user confiscation via rescue  
- Pair sell fail-closed without gateway  
- Attribution cannot be spoofed  
- Transfer fee 0→4%; pair hops not charged wallet fee  
- DEX fee Multisig-only; USDT withdraw to dexFeeRecipient only  
- V3 immediate 3-of-5 config  

---

## Residual risks (not blockers if Multisig disciplined)

1. `setQuoteToken` does not reject `address(this)` — never set quote to RACE itself.  
2. Only `officialPair` is gateway-gated — keep liquidity on official pair.  
3. Multisig can rescue non-RACE ERC20 / contract-held RACE via `rescueOwnTokens` — expected admin power.  
4. `multisig` immutable — wrong Multisig at deploy = redeploy token.

---

## Mainnet deploy checklist (next step — when you say GO)

1. Constructor arg: Multisig V3 `0xd656Aba082159dC68E15F6Dabc07A8184edc4A39`  
2. Verify on-chain: totalSupply=1e6, multisig=V3, MAX_SUPPLY=150e6  
3. Later (separate): setQuoteToken(USDT), feeExempt, tradeGateway, pair — via Multisig 3-of-5  
4. Do **not** enable wallet transfer fee / dexFee until intentional  
5. Deployer BNB check before broadcast  

---

## Working flow (summary)

See chat response (Hindi) for full user-facing flow.

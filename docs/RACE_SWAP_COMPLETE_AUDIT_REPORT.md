# RACE SWAP — COMPLETE READ-ONLY AUDIT REPORT

**Date:** 2026-12-03  
**Mode:** Read-only. No source changes. No deployment. No production transactions.  
**Baseline (this audit):** BSC, PancakeSwap V2, BUY fee 0%, SELL fee 2% USDT to a separate configured wallet, LP owned by Multisig, RaceMultiSigV2 3-of-5, 48-hour timelock on ordinary config, emergency pause via approved Multisig flow, no new RACE mint authority, open-pair design may remain.  
**Do not invent:** production addresses, token addresses, fee wallets, or percentages that are not in source.

---

## A. Project status

### A.1 Current intended Swap contract (architecture vs this baseline)

Two **different** Pancake gateways exist in this repo’s recent work. They implement **incompatible** fee models. This audit’s confirmed requirements match **only one** of them.

| Contract | On disk now | Matches this audit’s 0% buy / 2% USDT sell / LP-to-Multisig? | Role |
|---|---|---|---|
| `contracts/src/RaceSwapGatewayDirect.sol` | **Yes** | **No** | Latest non-upgradeable six-wallet gateway. Direct constructor deploy. No 2% constant. No `addLiquidity`. |
| `contracts/src/RaceSwapGateway.sol` | **Missing at report time** | **Yes (as inspected)** | Direct non-upgradeable 0% buy / fixed 2% USDT sell / `feeRecipient` / LP to Multisig. Fully read and unit-tested in this session, then absent from disk. **Not in `contracts/` git.** |
| `contracts/src/RaceUSDTGateway.sol` | Yes | No | Legacy optional gateway. Default `feeBps = 0`, `maxFeeBps = 0`. Configurable fee, not locked 2%. |
| `contracts/src/RaceInternalSwap.sol` | Yes | No | Internal vault AMM at a fixed price. Not Pancake. Default fee 0.30%. System users only. Disconnected from production UI. |

**Auditor conclusion:** For **this** requirement set, the matching implementation is `RaceSwapGateway.sol`. The file that is currently present and that recent architecture work treated as “the” swap contract is `RaceSwapGatewayDirect.sol`, which **contradicts** BUY 0% (once distribution is enabled) and **does not implement** SELL 2% or Multisig LP management.

Until product owners pick **one** model, the Swap stack is not deployable.

### A.2 Inventory snapshot (this session)

Inspected at the start of this audit (full source read):

- `RaceSwapGatewayDirect.sol` (360 lines) — still present.
- `RaceSwapGateway.sol` (269 lines) — present and read; **later `Test-Path` = False**. Not returned by `git ls-files`. Isolated Hardhat file `test/RaceSwapGateway.test.js` ran **17/17 pass**, then that test file was also gone.
- `RaceSwapGatewayMocks.sol` (`RaceSwapMockRouter`) — required by the 0%/2% tests; later missing (`ENOENT` on artifact during full suite).
- `RaceUSDTGateway.sol`, `RaceInternalSwap.sol`, `interfaces/IPancakeRouter.sol`, `RaceMultiSigV2.sol`, `RaceCoin.sol` (`RaceCoinNext`) — present.
- Frontend: `resources/js/Pages/Swap.jsx`, `resources/js/lib/web3PancakeSwap.js`, `app/Http/Controllers/SwapController.php`, `app/Services/Blockchain/SwapBuyMakeWholeService.php`.
- Deploy scripts under `contracts/scripts/` — **no** `RaceSwapGateway` / `RaceSwapGatewayDirect` deploy script.

Proxy / UUPS / `upgradeTo` / `delegatecall` upgrade code: **not present** in remaining Swap Solidity (`RaceSwapGatewayDirect.sol` grep: no matches).

### A.3 Active vs legacy vs disconnected

| Artifact | Status |
|---|---|
| `RaceSwapGatewayDirect` | Active in repo. Non-upgradeable. Six-wallet model. **Not** the 0%/2% spec. |
| `RaceSwapGateway` | Inspected; implemented 0%/2%/LP; **not currently on disk / not in git**. |
| `RaceUSDTGateway` | Legacy / unused by member Swap UI. |
| `RaceInternalSwap` | Disconnected internal vault. Do not treat as the public Swap. |
| Member Swap UI | Calls **Pancake Router directly**. Does not call any gateway. |
| Laravel `SwapBuyMakeWholeService` | After a direct Pancake buy, may mint RACE to rebate a **4% live-token transfer tax**. This is **not** the gateway. It is a mint path for the old live token, not for RaceCoinNext pair trades (pair transfers are exempt). |

### A.4 Actual implementation status vs baseline

RaceCoinNext does **not** collect `buyFeeBps` / `sellFeeBps` (comment + `_walletTransferFee` skips pair). Gateway must collect the 2% USDT sell fee. Direct Pancake trades **bypass** any gateway fee. That is the previously selected open-pair design.

---

## B. Feature completion table

Status values used only: IMPLEMENTED, PARTIALLY IMPLEMENTED, NOT IMPLEMENTED, NOT CONFIGURED, NOT VERIFIED.

Scored against **this audit’s confirmed requirements**, with evidence from **on-disk `RaceSwapGatewayDirect`** unless a row explicitly names `RaceSwapGateway`.

| Feature | Status | Evidence / file / function | Pending work |
|---|---|---|---|
| BUY | **IMPLEMENTED** (Direct) | `RaceSwapGatewayDirect.buy` L226–247. USDT in → optional six-wallet slice → Pancake `swapExactTokensForTokensSupportingFeeOnTransferTokens` → RACE to user. | Must not enable BUY distribution if BUY fee must stay 0%. Frontend still does not call this function. |
| SELL | **PARTIALLY IMPLEMENTED** | Direct `sell` L249–279: RACE in → `attributeSell` → swap USDT to gateway → six-wallet split → remainder to user. **No 2% constant.** | Implement or lock 2% USDT fee if this baseline stands. Change `minUsdtOut` to **net** after fee. |
| 0% BUY fee | **PARTIALLY IMPLEMENTED** | Direct default: `_buy.enabled = false` so `_split` returns `(0, amount)` L328–330. If Multisig enables BUY slice, BUY is **not** 0%. Tests even buy with 20% distribution. `RaceSwapGateway.buy` (inspected) always 0%. | Make 0% an invariant, or formally replace this requirement. |
| 2% SELL fee in USDT | **NOT IMPLEMENTED** on Direct | No `SELL_FEE_BPS`. Direct comment L25: “No extra 2% fee.” Test: “sends nothing extra as a hidden 2% fee.” `RaceSwapGateway` had `SELL_FEE_BPS = 200` L39 and `_sellFeeStatic` L259–261. | Restore/lock 2% of **gross USDT** to one fee wallet if this baseline stands. |
| Six-wallet distribution | **IMPLEMENTED** (code) / **NOT CONFIGURED** (wallets) | Direct `INIT_*_BPS` L42–47 = 5000/2000/800/700/1000/500. Wallets start at `address(0)`. Enable requires Multisig. **Conflicts with 2% single-wallet requirement.** | Do not invent wallet addresses. Product must choose six-wallet **or** 2% single wallet. |
| Multisig 3-of-5 | **IMPLEMENTED** (V2) / **PARTIALLY** (gateway) | `RaceMultiSigV2`: `REQUIRED = 3`, `SIGNER_COUNT = 5` L26–27. Gateway `onlyMultisig` L100–103. Direct constructor does **not** check V2 codehash (token does). | Deploy-time: pass the real V2 address. Tests cover stranger revert + 2-of-5 + 48h. |
| 48-hour timelock | **IMPLEMENTED** in V2, **not inside** gateway | `TIMELOCK = 48 hours` L28. `confirmOperation` sets `eta` after 3rd approval L253–257. `executeOperation` requires `block.timestamp >= op.eta` L280–281. Gateway only checks `msg.sender == multisig`. Direct call from a fake “multisig” EOA is blocked by `code.length` at construct; a 1-of-1 contract could still be passed at deploy. | Never set `multisig` to anything but deployed `RaceMultiSigV2`. |
| Liquidity management | **NOT IMPLEMENTED** on Direct | No `addLiquidity` / `removeLiquidity`. Category 0 only **transfers USDT to a wallet**. `RaceSwapGateway` had both functions (L183–240) sending LP `to = multisig`. | If LP-to-Multisig is required, Direct cannot ship as-is. If using `RaceSwapGateway`, fix Pancake partial-fill vs `attributeSell` (see findings). |
| LP ownership | **NOT IMPLEMENTED** on Direct | No LP mint path. Open pair: anyone can add LP via Pancake Router; those LP tokens are **not** forced to Multisig. | Official LP add must go through a Multisig-only function, or accept public LP. |
| Slippage protection | **PARTIALLY IMPLEMENTED** | Direct `minRaceOut` / `minUsdtOut` and router `amountOutMin`. **SELL `minUsdtOut` is gross**, then distribution is cut (L265–276). User can receive less than `minUsdtOut`. `RaceSwapGateway.sell` used `minUsdtNet` after 2%. | Treat user min as **net**. Add real Pancake fork tests (mocks use fixed 10:1). |
| Deadline validation | **IMPLEMENTED** | Direct L229, L253 `deadline >= block.timestamp`. Also passed through to router. Test: expired deadline reverts. | — |
| Emergency pause | **IMPLEMENTED** on Direct; **broken** on inspected `RaceSwapGateway` | Direct `pause()` L139 matches `RaceMultiSigV2` `PAUSE_SELECTOR` = `pause()` L30, `_executePause` L394. Test uses `submitEmergencyPause`. Inspected `RaceSwapGateway` only has `setPaused(bool)` L102 — **emergency pause would fail**. | If 0%/2% contract is restored, add `pause()`. |
| Rescue functions | **PARTIALLY IMPLEMENTED** | Direct `rescueToken` L281–285: any token, **any `to`**. Inspected `RaceSwapGateway` required `to == multisig` L245. Can move leftover RACE/USDT. Does not pull from user wallets. | Restrict `to` to Multisig. Do not rescue during an in-flight swap (`nonReentrant` already). |
| Frontend integration | **NOT IMPLEMENTED** (gateway) | `web3PancakeSwap.js` `swapExactTokens` sends to **router**, not gateway (L235–247). `Swap.jsx` L64–65: “On-chain swap via PancakeSwap Router”. | Wire UI to the chosen gateway, or document that UI **bypasses** gateway fees. |
| Deployment configuration | **NOT CONFIGURED** | No deploy script for either gateway. No production USDT/router/pair/fee-wallet in source (correct — not invented). Nested git: `contracts/` vs repo root. | After product choice: constructor args, `setOfficialPair`, token `setTradeGateway`, V2 signers. |

---

## C. Function-by-function audit — `RaceSwapGatewayDirect.sol`

Access control on admin functions is `onlyMultisig` (`msg.sender == immutable multisig`). Timelock is **not** enforced inside this contract; it is enforced only if the live `multisig` is `RaceMultiSigV2` and callers use `submitTimelockedTransaction` / `submitEmergencyPause`.

### constructor `(multisig_, race_, usdt_, router_)` — L110–121

| Item | Finding |
|---|---|
| Purpose | One-time bind. Immutable `multisig`, `race`, `usdt`. Mutable `router`. Copy INIT BPS. Distribution **disabled**. |
| Who | Deployer. |
| Access | N/A. |
| Funds / config | Sets immutables + initial BPS. |
| Reentrancy | N/A. |
| Validation | Non-zero, `code.length > 0`, `race != usdt`. Does **not** verify Pancake router/`factory()`, does **not** verify RaceMultiSigV2 codehash, does **not** verify RaceCoinNext. |
| Correct vs this baseline | Partial: no feeRecipient, no 2%, no LP. |
| Tested | Yes — deploy helper in `RaceSwapGatewayDirect.test.js`. |
| Pending / vuln | Wrong `multisig` at deploy is permanent. RACE/USDT cannot be changed later (safe). |

### `buyConfig` / `sellConfig` — L123–137

View only. Anyone. No funds. Tested. Correct.

### `pause` — L139–142

| Item | Finding |
|---|---|
| Purpose | Stop `buy`/`sell`. |
| Who | Multisig. Immediate via `submitEmergencyPause` (V2 L212–217, L389–397). Generic timelocked calldata **cannot** use `pause()` (V2 L183–186). |
| Reentrancy | Flag write only. |
| Tested | Yes — “pauses immediately through three Multisig approvals”. |
| Pending | `addLiquidity` N/A. Pause does not stop `rescueToken` / config. That is acceptable for emergency stop of trading. |

### `unpause` — L144–147

Multisig only. V2 treats this as ordinary calldata → **48h**. Tested (same pause test). Correct for this flow.

### `setBuyConfig` — L149–159

Sets six BUY wallets, six weights, enable flag, slice bps. `onlyMultisig`. Validates via `_validateSide` (BUY enabled ⇒ slice **&lt; 10000**). Changes config, not user funds directly. Tested (independent BUY/SELL, invalid totals, 100% BUY slice). **Conflicts with “BUY fee 0%”** if `enabled=true` and `distributionBps>0`.

### `setSellConfig` — L161–171

Same for SELL. 100% SELL slice **allowed**. Tested. **Not** a 2% fee. Enabling SELL distribution with weights 50/20/8/7/10/5 is a **different product**.

### `setBuyWallet` / `setSellWallet` — L173–185

One category address. `onlyMultisig`. Rejects zero and `address(this)`. **Does not** re-check duplicates against the other five wallets. If distribution is already enabled, Multisig can point two categories at the same address after 48h. Medium finding. `setBuyWallet` exercised in tests; `setSellWallet` not specifically asserted.

### `setOfficialPair` — L187–200

Validates: pair has code; `router.factory()`; `getPair(race,usdt)==pair`; token0/token1; `RaceCoinNext.officialPair()==pair`. Does **not** use the pair in `buy`/`sell` beyond the non-zero gate. Tested via deploy path. Router is trusted after this.

### `setRouter` — L202–207

Replaces router, **clears** `officialPair`. `onlyMultisig`. Does not verify `factory()`. After 48h a compromised 3-of-5 can point at a malicious router. Matches “router configuration” requirement; residual governance risk. Tested (clears pair).

### `setTradeLimits` — L209–224

Optional min/max; `0` = off. Bounds check only if both min and max non-zero. `onlyMultisig`. Tested. Not token-level anti-bot (that lives on RaceCoinNext).

### `buy` — L226–247

| Item | Finding |
|---|---|
| Who | User, `nonReentrant`, `whenNotPaused`. |
| Flow | Split USDT → `safeTransferFrom` full `usdtAmount` → `_pay` slice → `forceApprove` router for remainder → swap to **user** → require `race.balanceOf(user)` delta ≥ `minRaceOut`. |
| BUY fee 0%? | Only if distribution disabled or slice 0. |
| Failed swap | Reverts; distribution reverted (atomicity). Tested. |
| Router | Hardcoded 2-hop path USDT→RACE L355–358. No user-supplied path. |
| Pair stored | Not passed to router; relies on router + path. |
| Bot | Amount min/max only. Token anti-bot applies if enabled on pair receipts. |
| Tested | 20% six-wallet buy; failed router; reentrancy; deadline; pause. **Not** tested as 0% invariant. |
| Issues | If USDT is fee-on-transfer, split uses requested amount not received (BSC USDT typically not FoT). `forceApprove` leftover if swap used less — Pancake supporting-fee swap uses full `amountIn`. User `race` balance delta can include unrelated same-tx receipts (low practical risk). |

### `sell` — L249–279

| Item | Finding |
|---|---|
| Flow | Pull RACE (balance delta) → `attributeSell(msg.sender, received)` → approve router → swap USDT **to gateway** → require gross ≥ `minUsdtOut` → split → pay wallets → remainder to user. |
| 2% fee | **Not present.** |
| `attributeSell` | `RaceCoin.sol` L380–385: only `tradeGateway`. L637–641: gateway→pair sell must match attributed seller+amount, then **clears** slot. Same-tx; revert unwinds storage. Stranger `attributeSell` tested. Stale cross-user attribution after success is cleared. Two hops in one swap that transfer RACE twice would break exact-amount (Pancake V2 swap is one transfer of `amountIn`). |
| `minUsdtOut` | Applied to **gross**, not user net. |
| 100% slice | User can receive 0 USDT; allowed in code. |
| Reentrancy | `nonReentrant`. Test: router cannot open second buy. |
| Stuck funds | Failure reverts. Success should empty USDT except dust if `_pay` invariant holds (`paid == base` L352). |
| Tested | 100% slice, 20% slice, failed wallet, failed router, attribution stranger. |

### `rescueToken` — L281–285

Multisig, `nonReentrant`. Any ERC20 including RACE/USDT to **any** `to`. Can recover accidental sends; can also empty leftover balances to an EOA if 3-of-5 is compromised (after 48h). Tested as part of config test (to user). Recommend `to == multisig`.

### `_initialBps` — L287–294

Pure. 50/20/8/7/10/5. Sum 10000. Tested on deploy.

### `_validateSide` — L296–321

Slice ≤ 10000; BUY enabled ⇒ slice &lt; 10000; if disabled, **returns without checking wallets**. If enabled: no zero/self, bps sum 10000, pairwise unique wallets. Tested. Does not run on `setBuyWallet`.

### `_split` — L323–336

`floor(amount * distributionBps / 10000)`. BUY remainder must be &gt; 0. Rounding: remainder keeps dust of the slice. Correct integer math.

### `_pay` — L338–353

Per-category `floor(base * bps / 10000)`; **last category gets leftover dust**. `paid == base` required. Rounding does not leave USDT in the gateway **if** last wallet transfer succeeds. If last wallet is blocked, full tx reverts (tested with `RaceSwapRejectUsdt`). Zero-weight last category still receives dust.

### `_path` — L355–358

Fixed 2-token path. Prevents arbitrary multi-hop.

**Absent functions (required by this baseline, not in Direct):** `addLiquidity`, `removeLiquidity`, `setFeeRecipient`, `sellFeePreview`, `SELL_FEE_BPS`, `upgradeTo` (correctly absent).

**Mint:** no mint / `incomeMint` / `emergencyMint` in Direct. Swap does not add mint authority.

---

## D. BUY flow verification

**Specified:** User → USDT → Gateway → Pancake V2 → RACE → User, fee **exactly 0%**.

### Direct (on disk)

1. User `buy(usdtAmount, minRaceOut, deadline)`.
2. `_split`: if BUY disabled, `toSwap = usdtAmount` (0% gateway take). If enabled, USDT is paid to six wallets **before** swap.
3. Router swap remainder to `msg.sender`.
4. Slippage: `raceOut >= minRaceOut`. Deadline checked.
5. Failed swap reverts the whole tx (including any distribution).
6. No unauthorized wallet receives funds **unless** BUY distribution is enabled (then the six configured wallets do).

**Verdict:** BUY **path** works. BUY **fee is not an invariant of 0%**. Default is 0% only because distribution starts disabled.

### RaceSwapGateway (inspected, file later missing)

`buy` L123–143 pulled full USDT, approved full amount, swapped full amount to user. No fee transfer. Tests: “buys with 0% fee” asserted fee wallet unchanged. **Matches 0% BUY.**

### Frontend (live member app)

`buyRaceWithUsdt` → `swapExactTokens` → **Pancake Router**, recipient = user wallet. Gateway is not in the path. BUY fee 0% on the gateway is irrelevant for UI users. Open-pair buy: `pair → user` is a token-layer buy; RaceCoinNext does not charge transfer commission on pair (L620–622).

---

## E. SELL flow verification

**Specified:** User → RACE → Gateway → Pancake V2 → USDT → **Fee wallet (2% of gross)** + User (98%).

### Direct (on disk)

Does **not** deduct 2%. Fee is whatever `sell.distributionBps` Multisig sets (0–100%), paid to **six** wallets, not one fee wallet. `minUsdtOut` is gross. `attributeSell` integration is correct **if** token `tradeGateway` is this contract.

**Verdict vs baseline:** SELL swap mechanics **work**. 2% USDT fee **not implemented**.

### RaceSwapGateway (inspected)

`sell` L147–179: `feeUsdt = (usdtGross * 200) / 10000`; `usdtNet = usdtGross - feeUsdt`; `require(usdtNet >= minUsdtNet)`; transfer fee then user. Router min converted from net: L165. Tests: 2% of mock gross 100 USDT = 2 USDT to `feeRecipient`. **Matches 2% of gross USDT.**

Rounding: fee `floor(gross * 200 / 10000)`. Dust stays with user (standard). Overflow guard L260.

### Open-pair bypass (confirmed in token source)

`RaceCoin.sol` `_guardMarketTrade` L637: attribution is required only when `from == tradeGateway && to == pair`. A user who `transfer`s RACE **directly to the pair** (Pancake Router sell) is a sell **not** from the gateway. **No gateway 2% is charged.** Token comment and `RaceUSDTGateway` L23–24 already document this.

Frontend `sellRaceForUsdt` uses that bypass.

### Stale attribution

Single slot `_attributedSeller` / `_attributedSellAmount`. Overwritten each `attributeSell`. Cleared on matching gateway→pair transfer. Failed tx reverts. No persistent stale credit across transactions. **No issue found** for same-tx Pancake V2 single transfer.

---

## F. Six-wallet distribution

**On Direct only.** `RaceSwapGateway` had a **single** `feeRecipient`.

| Index | Category (code names) | Default bps in bytecode | Wallet at deploy |
|---|---|---|---|
| 0 | Liquidity | 5000 (50%) | **NOT CONFIGURED** (`address(0)`) |
| 1 | Treasury | 2000 (20%) | **NOT CONFIGURED** |
| 2 | Trading | 800 (8%) | **NOT CONFIGURED** |
| 3 | Referral | 700 (7%) | **NOT CONFIGURED** |
| 4 | Expense | 1000 (10%) | **NOT CONFIGURED** |
| 5 | Validator | 500 (5%) | **NOT CONFIGURED** |
| | **Total** | **10000** | Enable rejected until six distinct non-zero wallets |

Percentages **are** in source (`INIT_*_BPS`). Destinations are **not**. This report does **not** invent addresses.

Dust: last enabled category receives remainder. No leftover in gateway if `_pay` succeeds.

Change wallets: only Multisig. `setBuyWallet`/`setSellWallet` can create duplicates after enable (see finding). Cannot redirect without passing `onlyMultisig` (and V2 3-of-5 + 48h in intended ops).

**Vs this baseline:** six-wallet is **extra / conflicting**, not the approved 2% single fee wallet.

---

## G. Multisig and timelock (from `RaceMultiSigV2.sol`, not comments)

| Rule | Source | Result |
|---|---|---|
| 3-of-5 | `REQUIRED = 3`, `SIGNER_COUNT = 5` L26–27 | Enforced in `executeOperation` L278 |
| 48h | `TIMELOCK = 48 hours` L28; eta set at 3rd confirm L253–257 | Enforced L280–281 `RaceMultiSigV2: timelock` |
| Immediate | Only `KIND_EMERGENCY_PAUSE` and `KIND_EMERGENCY_MINT` L318–319 | Pause = `target.call(pause())` L394 |
| Restricted selectors | Timelocked calldata cannot be `pause()` or `emergencyMint` L183–186 | Prevents “pause with 48h” confusion; pause must use emergency path |
| No owner | No Ownable | Confirmed |
| No `delegatecall` | External `call` only L394, L434 | Confirmed |
| Replay | `op.executed` L277 | Confirmed |
| 1 or 2 signers | Direct tests: 2 approvals `need 3`; 3rd starts timelock | Confirmed in Direct tests |

Gateway **does not** know about 3-of-5. A stranger EOA calling `setBuyConfig` reverts `RSGD: not multisig`. If `multisig` were a hot wallet contract with code, that wallet could change config with **no** 48h. Constructor requires `multisig_.code.length > 0` but not V2 bytecode.

`unpause` is **not** emergency; 48h applies.

Inspected `RaceSwapGateway.setPaused(bool)` **cannot** be invoked by `submitEmergencyPause`.

---

## H. Liquidity audit

### Direct

| Function | Status |
|---|---|
| `addLiquidity` | **NOT IMPLEMENTED** |
| `removeLiquidity` | **NOT IMPLEMENTED** |
| LP to Multisig | **NOT IMPLEMENTED** |
| Category 0 “liquidity” | USDT transfer to a wallet. **Not** Pancake LP. |

Anyone can still add Pancake LP on the open pair. Those LP tokens are **not** escrowed in Multisig.

### RaceSwapGateway (inspected)

- `addLiquidity` L183–217: `onlyMultisig`, pulls from Multisig, `attributeSell(multisig, raceReceived)`, router `to = multisig`.
- `removeLiquidity` L220–240: LP pulled from Multisig, proceeds `to = multisig`. Stranger reverted in tests.
- Tests used a **mock** that transfers **full** `amountADesired` to the pair.

**Real Pancake V2 `addLiquidity` may transfer less than desired.** RaceCoinNext requires `value == _attributedSellAmount` (L638). A partial RACE transfer to the pair would revert `RACE: unattributed sell`. **This was not tested against a real router.** Classify as HIGH if that contract is used.

---

## I. Security findings

### CRITICAL

**C-1 Dual product / missing 0%/2% contract**  
`RaceSwapGatewayDirect` is the remaining deployable gateway and does **not** implement SELL 2% or BUY-fee invariant 0% or LP-to-Multisig. The contract that did (`RaceSwapGateway.sol`) was inspected in this session and is **not on disk and not in `contracts/` git**. Deploying Direct while claiming 0%/2% would be a false statement of the bytecode.

**C-2 Frontend fee bypass (by design, but fatal if gateway fees are mandatory)**  
`resources/js/lib/web3PancakeSwap.js` L197–254 and `Swap.jsx` L64–65 send swaps to Pancake Router. Users of the official UI **do not pay** gateway 2%. Open-pair token rules allow it (`RaceCoin.sol` L637–644). If the business rule is “sells pay 2% USDT”, the current app **does not enforce it**.

### HIGH

**H-1 Direct SELL slippage is gross, not net**  
`RaceSwapGatewayDirect.sell` L265–276. User `minUsdtOut` can be satisfied while user receives 0 after a 100% slice.

**H-2 Direct BUY 0% is not locked**  
`setBuyConfig` can enable a BUY slice (tested at 20%). Baseline “BUY fee: 0%” is then false.

**H-3 Emergency pause mismatch on inspected `RaceSwapGateway`**  
V2 calls `pause()`. That contract only had `setPaused(bool)`. Immediate emergency stop **would fail**. Direct is compatible.

**H-4 `addLiquidity` vs exact `attributeSell` amount (inspected `RaceSwapGateway`)**  
See §H. Real Pancake may under-transfer RACE relative to `raceReceived`. Mock tests hide this.

**H-5 Laravel buy make-whole mint (old live token path)**  
`SwapBuyMakeWholeService.php` L11–13, L75–76 mints RACE to rebate 4% transfer tax after a **direct** Pancake buy. Gateway contracts do not mint. This **is** a mint path in the web stack. RaceCoinNext pair buys are not taxed (L620–622), so make-whole should no-op if Next is live **and** frontend tax assumption is updated. Frontend still uses `RACE_TRANSFER_TAX_BPS = 400` (`web3PancakeSwap.js` L111).

### MEDIUM

**M-1 `setBuyWallet` / `setSellWallet` skip duplicate checks**  
L173–185 vs `_validateSide` L316–320.

**M-2 Direct `rescueToken` unrestricted `to`**  
L281–283. Inspected `RaceSwapGateway` required Multisig recipient.

**M-3 Direct does not bind RaceMultiSigV2 codehash**  
Any contract can be `multisig_`. Token constructor does check V2 runtime codehash; gateway does not.

**M-4 No execution-time pair/router consistency check**  
`buy`/`sell` only require `officialPair != 0`. Swap follows current `router`. After `setRouter`+`setOfficialPair`, a malicious router is a 3-of-5 + 48h risk (accepted governance), but there is no on-swap `getPair` re-check.

**M-5 Nested git / untracked Swap sources**  
`contracts/` is its own git worktree against repo files. Direct, V2, USDT gateway, IncomeModule are `??` untracked in `contracts/`. Inventory and deploy discipline are weak.

### LOW

**L-1 Direct constructor does not call `router.factory()`**  
Fails later at `setOfficialPair`.

**L-2 No gateway-level anti-bot**  
Token-level anti-bot exists (`RaceCoin.sol` `_enforceTrade`) and is **off** until Multisig enables it. Direct only has optional min/max notionals.

**L-3 FoT USDT**  
Split uses requested `usdtAmount`, not `balanceOf` delta. BSC USDT is generally not FoT.

**L-4 Last category absorbs dust even if its bps is 0**  
`_pay` L342–344.

### INFORMATIONAL

**I-1 Open pair**  
Direct Pancake trading remains possible. This **does** allow users to bypass Gateway fees. Documented in token + `RaceUSDTGateway`. Confirmed.

**I-2 No new mint on gateway bytecode**  
Direct / inspected RaceSwapGateway / RaceUSDTGateway do not mint.

**I-3 Mocks use a fixed 10 RACE per 1 USDT**  
Not a Uniswap v2 formula. Slippage/sandwich vs real reserves is **NOT VERIFIED** on fork.

**I-4 Slither not installed**  
`SLITHER_NOT_INSTALLED` in this environment.

**I-5 Proxy/UUPS**  
Not present on Direct. Do not treat config setters as code upgrades.

---

## J. Pending work checklist

### 1. Must fix before any deployment

1. **Choose one product:** (A) 0% buy / 2% USDT sell / single fee wallet / LP to Multisig, **or** (B) six-wallet Direct. Do not deploy both. Do not describe Direct as 2% sell.
2. If (A): restore `RaceSwapGateway.sol` into version control (it is not in `contracts/` git and is missing on disk at report time). Add `pause()` for V2 emergency flow. Fix `addLiquidity` attribution for Pancake partial fills (attribute actual transferred amount, or transfer exact amount to pair in one hop).
3. If (B): obtain an explicit written change to this audit’s 0%/2%/LP requirements. Until then Direct is **out of spec**.
4. Stop claiming UI collects 2% while `web3PancakeSwap.js` talks to the Router — either route through the gateway or accept open-pair bypass as policy.
5. Align frontend tax (`RACE_TRANSFER_TAX_BPS = 400`) with RaceCoinNext default **0%** pair/wallet rules so make-whole does not mint by mistake.
6. Add Direct `minUsdtOut` = **user net** if any sell take exists.
7. Restrict Direct `rescueToken` `to` to Multisig if (B) is chosen.
8. Re-run full Hardhat suite after mock/source inventory is stable (`RaceSwapGateway` 17 tests failed in the full run due to missing `RaceSwapMockRouter` artifact/source).

### 2. Must configure before deployment (do not invent values here)

1. Five V2 signer addresses.
2. Official BSC USDT, Pancake V2 router, factory, RACE/USDT pair.
3. Token: `setQuoteToken`, `setOfficialPair`, `setTradeGateway(gateway)`.
4. Gateway: `setOfficialPair`.
5. If (A): `feeRecipient` wallet (not the gateway, not zero).
6. If (B): six BUY and six SELL wallets, enable flags, slice bps — **NOT CONFIGURED** today.
7. Decide whether public Pancake LP is allowed beside Multisig LP.

### 3. Recommended improvements

1. Duplicate-wallet check on `setBuyWallet` / `setSellWallet`.
2. Constructor codehash check that `multisig` is `RaceMultiSigV2`.
3. Re-validate `factory.getPair` inside `buy`/`sell`.
4. Real BSC fork tests (Pancake pair, FoT, partial `addLiquidity`).
5. Track Swap contracts in git; remove nested-repo confusion.
6. Quote helper (`sellFeePreview`) on whichever contract is chosen.

### 4. Optional future features

1. Gateway-level anti-bot (token already has a switch).
2. On-contract `addLiquidity` for Direct **if** LP requirement is kept — that is a **new contract**, not a Multisig config update.
3. Disable open-pair sells at token layer (would be a **token** change; **out of scope** unless explicitly approved; tokenomics lock still applies).

---

## K. Test results (actually run)

### Compile

```
npx hardhat compile
```

Result: **success** (`Nothing to compile` on the second invocation; first compile in session had already built Direct). Solc 0.8.22, viaIR, optimizer 200.

### Swap-focused unit tests (isolated)

```
npx hardhat test test/RaceSwapGateway.test.js test/RaceSwapGatewayDirect.test.js test/RaceUSDTGateway.test.js
```

**47 passing**, 0 failing:

- RaceSwapGateway: **17 passing** (0% buy, 2% sell, LP to Multisig, rescue to Multisig, pause via `setPaused`, reentrancy) — ran while those files/artifacts still existed.
- RaceSwapGatewayDirect: **13 passing**
- RaceUSDTGateway: **17 passing**

### Full suite

```
npx hardhat test
```

**332 passing, 17 failing.** All 17 failures were `RaceSwapGateway` `ENOENT` on `artifacts/.../RaceSwapMockRouter.json` after `RaceSwapGatewayMocks.sol` was no longer present. Direct tests still passed in that run.

This is an **inventory/tooling failure**, not a new assertion failure inside Direct. Isolated 17/17 for `RaceSwapGateway` had already shown those assertions green against the inspected bytecode.

### Security tests

- Direct: stranger admin, 2-of-5, 48h, pause emergency path, router reentrancy, failed distribution wallet, failed swap atomicity — **pass**.
- Direct: **no** test that BUY remains 0%; **no** test of 2% USDT; **no** LP tests (functions absent).
- `RaceSwapGateway`: 2% and LP tests **passed in isolation**; **not** re-runnable at report time because sources/mocks vanished.
- No fork test vs live Pancake.
- No test that UI calls the gateway (it does not).

### Skipped / unavailable

| Check | Result |
|---|---|
| Slither | **Not installed** |
| Echidna / Foundry fuzz | Not in this workflow |
| Mainnet/testnet fork | Not run (no deploy; no production RPC exercise) |
| Production addresses | **NOT CONFIGURED** — not invented |

---

## L. Deployment readiness

**READY FOR FIXES AND RE-AUDIT**

Not production-ready. Not testnet-ready until product choice, source inventory, fee model, frontend routing, and (if LP is required) real Pancake liquidity tests are done. Local unit tests on Direct are necessary but not sufficient.

---

## M. Final summary (Hindi)

1. **Swap kitna complete hai?** Is audit ke 0% buy / 2% USDT sell / LP-Multisig baseline par: remaining Direct contract roughly **~40%**. Inspected `RaceSwapGateway` us baseline ke closer tha (**~75%** core), lekin emergency `pause()` missing + real Pancake LP attribution risk + file ab disk/git par nahi. UI + deploy milake production system **50% se kaafi neeche**. Precise 1% claims evidence support nahi karte.

2. **Pending tasks:** Section J — **8 must-fix**, **7 must-configure**, **6 recommended**, **3 optional**. Pehla kaam: ek product choose karna.

3. **Sabse dangerous:** (C-1) galat contract ko 2% fee ke naam par deploy karna; (C-2) official UI Pancake Router se fee bypass; (H-4) agar 0%/2% gateway wapas aaye to real `addLiquidity` revert/unsafe attribution; (H-5) make-whole mint vs Next 0% tax mismatch.

4. **BUY properly implemented?** Path **haan** (Direct + inspected RaceSwapGateway). **0% fee invariant** Direct par **nahi** (enable ho sakti hai). Inspected RaceSwapGateway par **haan**.

5. **SELL properly implemented?** Swap + `attributeSell` **haan**. Baseline 2% USDT Direct par **nahi**. Inspected RaceSwapGateway par **haan** (unit tests).

6. **2% USDT fee correctly deduct hoti hai?** Direct: **nahi**. `RaceSwapGateway` (inspected): **haan**, gross USDT × 200 / 10000, mock tests green. UI: **nahi** (Router direct).

7. **Six-wallet actually working hai?** Direct bytecode + tests: **haan** (20% buy / 100% and 20% sell). Wallets **NOT CONFIGURED**. Yeh model is audit ki 2% single-wallet requirement se **takrata** hai.

8. **Multisig aur 48h enforced hain?** V2 source: **haan** (3-of-5, 48h, pause immediate). Gateway: sirf `msg.sender == multisig`. Direct tests 2-of-5 + timelock **pass**. Inspected RaceSwapGateway emergency pause **V2 ke saath match nahi**.

9. **Liquidity / LP ownership secure hain?** Direct: **nahi implemented**. Open pair par koi bhi LP add kar sakta hai. Inspected RaceSwapGateway: LP `to = multisig` in code/tests, lekin real Pancake partial fill vs `attributeSell` **HIGH** risk; file missing.

10. **Deploy se pehle zaroori:** ek model lock; matching bytecode git mein; Direct ko 2% na kaho; UI ko gateway se jodo ya bypass policy likho; production addresses alag se do (invent mat karo); `pause()` V2-compatible; real Pancake tests; make-whole/4% tax ko Next ke 0% ke saath align; full suite green with stable mocks.

---

**No code was modified in this task. No contract was deployed. Wait for explicit approval before any fix.**

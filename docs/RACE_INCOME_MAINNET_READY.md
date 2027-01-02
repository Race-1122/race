# Race Income Contracts — Mainnet Ready (NO DEPLOY YET)

**Status:** CODE READY for later Multisig-controlled deploy. **Do not deploy / go-live until explicit GO.**

## Roles

| Contract | Product role | Asset |
|----------|--------------|-------|
| `RaceIncomeModule` | **Production member income** | RACE mint on withdraw |
| `RaceIncomeVault` | Optional / legacy USDT settlement | USDT only — **not** member coin income |

Tokenomics unchanged (MAX_SUPPLY 150M, income allocation via RaceCoin).

---

## RaceIncomeModule — Multisig surface

| Function | Who | Purpose |
|----------|-----|---------|
| `setPoster` / `setPosters` | Multisig | Poster allowlist |
| `setPaused` | Multisig | Emergency stop |
| `reduceClaimable` | Multisig | Unclaimed accounting fix only (no wallet seize) |
| `rescueERC20` | Multisig | Stuck tokens (claimable is virtual) |
| `creditIncome` / `batchCreditIncome` | Poster | Virtual credit |
| `creditStakeUnlockRelease` | Poster | Lock time done → on-chain + internal release |
| `withdraw` | User | Mint real RACE (requires `isWired`) |

**No backdoors:** Multisig cannot mint RACE directly; cannot seize already-withdrawn wallet RACE; `multisig` + `raceToken` immutable.

---

## RaceIncomeVault — Owner (= Multisig after Ownable2Step)

| Function | Who | Purpose |
|----------|-----|---------|
| Config setters / pause | Owner | Signer, fee recipient, pool |
| `withdrawPendingLiquidity` | Owner | Return **unccredited** push liquidity only |
| `rescueExcessIncomeToken` | Owner | Dust above `pending + outstanding` only |
| `rescueERC20` | Owner | Non-USDT stuck tokens |
| `getVaultStatus` | Anyone | Solvency snapshot |
| credit / migrate / withdraw | Signer + users | Unchanged settlement path |

**No backdoors:** Owner cannot set arbitrary user balances; cannot drain `totalOutstanding`.

---

## Pre-deploy checklist (manual, after GO)

1. Deploy Multisig V3 (or use live) as Module `multisig` + Vault `initialOwner` (then `acceptOwnership` if 2-step).
2. Deploy `RaceIncomeModule(multisig, raceCoin)`.
3. Multisig: RaceCoin `setIncomeModule(module)`.
4. Multisig: Module `setPoster(backend, true)`.
5. Verify `module.isWired() == true`.
6. **Do not** deploy Vault for member RACE income unless separate USDT product approved.
7. If Vault used: Ownable2Step → Multisig; fund pool; set signer; check `getVaultStatus().solvent`.

---

## Tests

- `npx hardhat test test/RaceIncomeModule.test.js`
- `npx hardhat test test/security/RaceIncomeVaultSecurity.test.js`

---

**FINAL:** Ready for later deploy flow. This document does **not** authorize mainnet deploy.

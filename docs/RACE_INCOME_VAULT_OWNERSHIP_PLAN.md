# RaceIncomeVault — Multisig Ownership Migration Plan

**Status:** Plan only — **no Mainnet ownership transfer executed**  
**Date:** 2026-12-03

---

## Ownable administrative surface (reviewed)

| Function | Access | Risk if EOA-owned |
|----------|--------|-------------------|
| `setSettlementSigner` | `onlyOwner` | Compromised owner can redirect EIP-712 settlement authority |
| `setAdminFeeRecipient` | `onlyOwner` | Fee proceeds redirection |
| `setIncomeLiquidityPool` | `onlyOwner` | Changes which address may `depositLiquidity` |
| `pause` / `unpause` | `onlyOwner` | Availability / griefing |
| `transferOwnership` / `acceptOwnership` | Ownable2Step | Two-step; pending owner must accept |

Sensitive funding path: only `incomeLiquidityPool` may call `depositLiquidity` (push). Credits consume `pendingLiquidity` — no arbitrary `transferFrom(pool)`.

---

## Safe configuration sequence (Testnet first)

1. Deploy `RaceIncomeVault` with `initialOwner = deployer` (temporary) **or** directly `initialOwner = Multisig` if Multisig can accept construction.
2. Configure `settlementSigner`, `adminFeeRecipient`, `incomeLiquidityPool`.
3. Fund via `depositLiquidity` from the pool wallet/contract.
4. **Ownership handoff (Ownable2Step):**
   - Owner calls `transferOwnership(MULTISIG)`.
   - Multisig (3-of-5 + timelock as applicable) executes `acceptOwnership()` on the vault.
   - Verify `owner() == MULTISIG` and `pendingOwner() == 0`.
5. Verify non-Multisig EOAs cannot call admin setters.

## Mainnet rule

- **Do not** transfer vault ownership on Mainnet until Testnet cutover is evidenced and operators explicitly approve.
- Prefer deploying new vaults with Multisig as initial owner when practical.

## Residual trust

- Settlement signer key custody remains operationally critical.
- Pool wallet that can `depositLiquidity` must be Multisig-controlled or tightly custody-bound.

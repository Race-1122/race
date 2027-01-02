# RACE Testnet — Fee Verification

## Policy (source)

| Path | Fee | Destination |
|------|-----|-------------|
| Internal / Pancake BUY | **0%** | — |
| Internal / Pancake SELL | **2% USDT** (`SELL_FEE_BPS=200`) | Admin Fee Wallet |
| Wallet transfer fee | Default **0%**; Multisig max **4%** | Fee recipient |
| BUY vs transfer fee | Pair legs skip wallet transfer fee | `_walletTransferFee` |

## Live Testnet measurements

**None** — no deployed Controller/InternalSwap on chain 97 this session.

## Hardhat evidence (not live)

Controller tests assert BUY 0% / SELL 2% USDT to `feeRecipient`, and direct Pair/Router sell blocked when gateway set; unset gateway fail-closed covered.

## After funding

Record before/after USDT balances for fee wallet and user with exact wei + tx hashes in an appendixendum to this file.

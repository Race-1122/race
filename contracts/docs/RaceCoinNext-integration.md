# RaceCoinNext integration notes

This file describes the current `RaceCoinNext` source in `contracts/src/RaceCoin.sol`.
It is not a deployment record. Do not put signer keys or production addresses in frontend code.
Read addresses from your own deployment config.

ABI: `contracts/deployments/abis/RaceCoinNext.abi.json` after `npm run export:abis`.
Multisig ABI: `contracts/deployments/abis/RaceMultiSigV2.abi.json`.

## Supply (locked)

| Constant | Amount |
| --- | --- |
| MAX_SUPPLY | 150,000,000 RACE |
| INITIAL_MINT | 1,000,000 RACE to the Multisig |
| INCOME_ALLOCATION | 118,400,000 RACE via `incomeMint` |
| EXPENSE_ALLOCATION | 30,000,000 RACE via `emergencyMint` |
| ICO_ALLOCATION | 600,000 RACE reserved, no mint function |

Decimals: 18.

## Multisig

`RaceMultiSigV2` is 3-of-5. Ordinary calls, including `setFeeBps`, `setFeeRecipient`, `setFeeExempt`, and `setIncomeModule`, use `submitTimelockedTransaction` and wait 48 hours after the third approval. `emergencyMint` and emergency pause execute as soon as three signers approve. One signer cannot change configuration.

## Wallet transfer fee

Default `transferFeeBps` is 0. A zero fee sends the full amount to the recipient.
`setFeeBps` accepts 0 through 400 (4%). It does not change `buyFeeBps` or `sellFeeBps`.
A non-zero fee requires `feeRecipient` first. Only the Multisig can set the rate, the recipient, or an exemption.

Charged on wallet-to-wallet `transfer`, `transferFrom`, and `transferBatch`.
Not charged on mint, burn, fee-exempt accounts, the fee recipient, or transfers where `from` or `to` is `officialPair`.
Fee = `amount * transferFeeBps / 10000`, rounded down. The recipient gets `amount - fee`.
Two `Transfer` events are emitted when a fee is taken: one to `feeRecipient`, one to the recipient. `TransferFeeCollected` records the fee.

`setFutureFeeConfig` still only stores gateway buy/sell settings. This token does not deduct those values.

## Mint

`incomeMint(to, amount, kind, recordId)` — only `incomeModule`. `kind` is 1 through 6. `recordId` is single-use. Counts against `INCOME_ALLOCATION` and `MAX_SUPPLY`. Rejects a blacklisted `to`.

`emergencyMint(requestId, beneficiary, reasonHash, amount)` — only the Multisig. `beneficiary` must be the configured `adminWallet`. `requestId` is single-use. Counts against `EXPENSE_ALLOCATION` and `MAX_SUPPLY`. Rejects a blacklisted beneficiary.

There is no public `mint`. Burning tokens does not restore income or expense allocation.

## Staking migration

Not implemented. Legacy stake contracts expose `stakeAt(user, index)`, not a stake-id lookup, and the locked supply has no separate migration bucket. Do not call a migration method; none exists.

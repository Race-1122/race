# RACE — Mainnet Pre-Deployment Checklist

**Rule:** Passing Testnet does **not** make Mainnet READY. Explicit human approval required.  
**Agent must never set `CONFIRM_MAINNET_DEPLOYMENT=YES`.**

## Gate A — Testnet evidence (mandatory)

- [ ] Fresh Testnet wallets funded with tBNB (documented public addresses + funding tx hashes)
- [ ] Full ecosystem deployed on chain **97** with addresses file updated
- [ ] Multisig 3-of-5 config executed after 48h eta (`tradeGateway == Controller`)
- [ ] On-chain BUY 0% / SELL 2% proven with balance deltas + tx hashes
- [ ] Direct Pair/Router sell blocked; unset gateway fail-closed proven
- [ ] Internal vault vs Pancake LP separation proven
- [ ] Emergency + FULL_PAUSE + bot restrict proven on 97
- [ ] IncomeVault Multisig ownership (Ownable2Step) proven
- [ ] Frontend/backend Testnet E2E signed off
- [ ] Hardhat + PHPUnit + Slither High=0 re-run after final code freeze
- [ ] Human reviews all `docs/RACE_TESTNET_*` reports

## Gate B — Live Mainnet token compatibility

- [ ] Prove live token bytecode supports RaceCoinNext gateway ABI **or** Multisig-approved migration
- [ ] As of 2026-12-03, live `0x7603…` **does not** match RaceCoinNext (migration required)

## Gate C — Mainnet ops pack

- [ ] Separate `contracts/.env.mainnet` (never reuse Testnet keys)
- [ ] Fresh Mainnet deployer funded with real BNB (human only)
- [ ] Multisig 3-of-5 signers available
- [ ] Fee recipient + auth signer custody confirmed
- [ ] Explicit written approval to deploy Mainnet

## Forbidden until Gate A–C clear

- Any chain-56 transaction  
- Production `.env` edits by automation  
- Proxy/UUPS tokenomics changes  

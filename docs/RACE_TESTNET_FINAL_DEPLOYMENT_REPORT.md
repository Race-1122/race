# RACE — Testnet Final Deployment Report

**Date:** 2026-12-03  
**Authorization:** Testnet only (Chain ID **97**)  
**Mainnet actions:** **NONE**  
**Production `contracts/.env`:** **NOT read for keys / NOT modified**

---

## Final verdict

# C. TESTNET DEPLOYMENT BLOCKED — CREDENTIALS, FUNDING OR INFRASTRUCTURE REQUIRED

**Update 2026-12-03 (wait mode):** Operator instructed **do not retry deploy while balance is zero**. Project + `.env.testnet` left untouched for Mainnet/production. Agent is **polling Chain 97** for confirmed funding (≥0.05 tBNB on ≥2 independent RPCs) before any deploy.  

**Live hold status:** multiple independent Testnet RPCs still report deployer **0 tBNB**, nonce **0**. **No deploy attempted in wait mode.** Background poller: `scripts/_wait-testnet-funding.js` → status file `contracts/deployments/bscTestnet/funding-status.json`.

| Completed | Blocked |
|-----------|---------|
| New Testnet wallet set generated & gitignored | **tBNB still not on deployer address** (4 RPCs + nonce=0) |
| `contracts/.env.testnet` created (secrets local) | Live contract deployment on 97 |
| Chain ID 97 RPC verified | On-chain scenario matrix + tx hashes |
| Preflight Multisig 5/5 address↔key match OK | Frontend/backend live Testnet E2E |
| Deploy + Multisig queue scripts ready | BscScan verification of new contracts |
| Hardhat 350 / PHPUnit 4 / Slither High 0 | |

**Do not interpret this as Mainnet readiness.**

---

## 1. Security boundaries observed

- Connected deploy attempt reported **`chainId 97`** then aborted on zero balance.  
- No Mainnet (56) broadcast.  
- No `CONFIRM_MAINNET_DEPLOYMENT`.  
- Secrets only in gitignored `.env.testnet` / `.testnet-secrets/`.  
- Private keys **never** printed in reports.

## 2. Wallet generation

- Method: local `ethers.Wallet.createRandom()` (10 roles).  
- Public addresses: `docs/RACE_TESTNET_FINAL_DEPLOYMENT_ADDRESSES.md`  
- `.gitignore` updated for `.env.testnet`, `.env.mainnet`, `.testnet-secrets/`.

## 3. Funding attempt (failed) — continue pass re-check

| Check | Result |
|-------|--------|
| `eth_chainId` on Testnet RPCs | **97** |
| Deployer Testnet balance (4 RPCs) | **0 tBNB** |
| Deployer Testnet nonce | **0** (no outbound txs ever) |
| Same address Mainnet balance (read-only) | **0 BNB** |
| Preflight Multisig signers 1–5 | Addresses unique; keys match addresses |
| Secrets source | `contracts/.env.testnet` only |

| Channel | Result |
|---------|--------|
| Official https://www.bnbchain.org/en/testnet-faucet | Needs 0.002 Mainnet BNB on same address — agent will not fund Mainnet |
| QuickNode / Chainstack | Wallet connect / API key — not completed |

**Missing requirement:** Confirmed **Testnet (97)** inbound funding to  
`0x275790B84dF9027C57c08249ac3d677b9B3d361a`  
Please send the **funding transaction hash** (public) so we can verify receipt. Do **not** send private keys.

Continue-pass abort evidence:

```text
chainId 97 / rpcProbed 97
deployer 0x275790B84dF9027C57c08249ac3d677b9B3d361a
balanceTBNB 0.0 / sufficient false
STOP: balance 0.0 tBNB < 0.05
```

## 4. Source audit (pre-deploy)

| Keep for Testnet production path | Do **not** set as tradeGateway |
|----------------------------------|--------------------------------|
| RaceCoinNext, RaceMultiSigV2, RaceSwapController, RaceInternalSwap, RaceIncomeVault | RaceSwapGatewayDirect, RaceUSDTGateway |

Business rules preserved in source: 150M max / 1M initial / BUY 0% / SELL 2% USDT / Multisig 3-of-5 / 48h timelock / no Proxy-UUPS tokenomics change.

**Structural Testnet note:** After deploy, Multisig config (`setTradeGateway`, `setExecutor`, RACE transfers from Multisig) requires **48h eta** before execute — plan staged testing.

## 5. Deployment artifacts prepared

| Script | Purpose |
|--------|---------|
| `scripts/deploy-full-ecosystem-testnet.js` | Full stack deploy on 97 |
| `scripts/queue-multisig-testnet-config.js` | 3-of-5 queue gateway/executor/feeExempt |
| `scripts/deploy-swap-stack-testnet.js` | Prior swap-stack helper |

## 6. Automated verification (offline)

| Check | Result |
|-------|--------|
| Hardhat | **350 passing** |
| PHPUnit SwapTradeAuth | **4/4** |
| Slither | **0 Critical / 0 High** (243 findings) |
| Compiler target | solc **0.8.22**, optimizer **200**, **viaIR** |

## 7. Companion reports

- `RACE_TESTNET_ONCHAIN_TEST_RESULTS.md`  
- `RACE_TESTNET_SECURITY_REPORT.md`  
- `RACE_TESTNET_MULTISIG_REPORT.md`  
- `RACE_TESTNET_FEE_VERIFICATION.md`  
- `RACE_TESTNET_LIQUIDITY_REPORT.md`  
- `RACE_TESTNET_FRONTEND_BACKEND_REPORT.md`  
- `RACE_TESTNET_FINAL_DEPLOYMENT_ADDRESSES.md`  
- `RACE_MAINNET_PREDEPLOYMENT_CHECKLIST.md`

## 8. Operator resume steps

1. Fund deployer (and optionally Multisig signers) with tBNB; reply with **public** addresses + funding **tx hashes** only.  
2. Explicitly ask agent to **continue Testnet deploy** (still chain 97 only).  
3. After deploy: queue Multisig → wait eta → execute → run on-chain matrix → refresh all reports.  
4. Only then human Mainnet review per checklist.

## STOP

Awaiting your funding / explicit continue instruction.  
**Verdict remains: C — TESTNET DEPLOYMENT BLOCKED.**

/**
 * DRY_RUN only — no broadcast. Plans Multisig V3 config for BUY USDT distribution.
 * Usage: npx hardhat run scripts/dry-run-buy-distribution-plan.js --network bscTestnet
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');

async function main() {
    const outDir = path.join(__dirname, '..', 'deployments', 'bscTestnet');
    const planPath = path.join(outDir, 'buy-distribution-dry-run-plan-latest.json');

    const v3Path = path.join(outDir, 'multisig-v3-latest.json');
    const ecoPath = path.join(outDir, 'full-ecosystem-latest.json');

    const v3 = fs.existsSync(v3Path) ? JSON.parse(fs.readFileSync(v3Path, 'utf8')) : null;
    const eco = fs.existsSync(ecoPath) ? JSON.parse(fs.readFileSync(ecoPath, 'utf8')) : null;

    const iface = new ethers.Interface([
        'function setDistributionConfig(uint16[5] bps, address[5] wallets)',
        'function setDistributionEnabled(bool enabled)',
        'function getDistributionConfig() view returns (bool enabled, uint16[5] bps, address[5] wallets)',
    ]);

    const plan = {
        mode: 'DRY_RUN',
        preparedAt: new Date().toISOString(),
        doNotBroadcast: true,
        economicModel: {
            formula: 'netSwapUsdt = liquidityBps share of grossUsdt; RACE out quoted from netSwapUsdt only',
            sellUnaffected: true,
            defaultEnabled: false,
            approvedCycleBps: [5500, 2000, 1000, 1000, 500],
            approvedCycleLabels: {
                liquidity: '55%',
                treasury: '20%',
                btcCryptoForex: '10%',
                personalExpenses: '10%',
                validators: '5%',
            },
            percentages:
                'Locked 5-bucket cycle — UNCONFIGURED on-chain until setDistributionConfig + enable',
        },
        reuseMultisigV3: v3?.RaceMultiSigV3 || null,
        preserveV2: eco?.addresses?.RaceMultiSigV2 || '0x69e4635991aA37C9Aa819B4843361d8Ef4196B92',
        preserveV2Ops: '0-21 do not cancel/execute',
        targetController: eco?.addresses?.RaceSwapController || 'PENDING_V3_ECOSYSTEM_DEPLOY',
        steps: [
            'Deploy or reuse RaceSwapController bytecode with distribution (no auto-deploy here)',
            'Multisig setDistributionConfig(bps, wallets) with wallets[0]=0x0 and sum(bps)=10000',
            'Multisig setDistributionEnabled(true)',
            'Verify getDistributionConfig on-chain',
            'Smoke BUY internal + pancake on Testnet only after explicit approval',
        ],
        sampleCalldataSelectors: {
            setDistributionConfig: iface.getFunction('setDistributionConfig').selector,
            setDistributionEnabled: iface.getFunction('setDistributionEnabled').selector,
        },
        note: 'No percentages invented. No DRY_RUN=0. No ownership changes. No liquidity moves.',
    };

    fs.mkdirSync(outDir, { recursive: true });
    fs.writeFileSync(planPath, JSON.stringify(plan, null, 2));
    console.log(JSON.stringify(plan, null, 2));
    console.log('Wrote', planPath);
}

main().catch((e) => {
    console.error(e);
    process.exit(1);
});

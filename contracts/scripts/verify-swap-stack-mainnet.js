/**
 * Post-deployment verification for Race Swap Stack on BNB Mainnet (56).
 * Read-only eth_calls by default. Never spends BNB. Never prints private keys.
 *
 * Loads contracts/.env.mainnet + optional deployments/mainnet/swap-stack-deployment-latest.json
 *
 * Usage:
 *   npx hardhat run scripts/verify-swap-stack-mainnet.js --network bsc
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { parseEnvFile, envFirst } = require('./lib/loadContractsEnv');

const MAINNET_ENV_PATH = path.join(__dirname, '..', '.env.mainnet');
const LATEST_DEPLOY = path.join(__dirname, '..', 'deployments', 'mainnet', 'swap-stack-deployment-latest.json');

function loadEnv() {
    if (fs.existsSync(MAINNET_ENV_PATH)) {
        const parsed = parseEnvFile(MAINNET_ENV_PATH);
        for (const [k, v] of Object.entries(parsed)) process.env[k] = v;
    }
}

function fail(msg) {
    throw new Error(`VERIFY FAIL: ${msg}`);
}

async function main() {
    loadEnv();
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 56) fail(`chainId ${net.chainId} != 56`);

    let deployed = {};
    if (fs.existsSync(LATEST_DEPLOY)) {
        deployed = JSON.parse(fs.readFileSync(LATEST_DEPLOY, 'utf8'));
    }

    const raceAddr = ethers.getAddress(envFirst('MAINNET_RACE_TOKEN') || deployed.raceToken || '');
    const ctlAddr = ethers.getAddress(envFirst('MAINNET_SWAP_CONTROLLER') || deployed.swapController || '');
    const internalAddr = ethers.getAddress(envFirst('MAINNET_INTERNAL_SWAP') || deployed.internalSwap || '');
    const multisig = ethers.getAddress(envFirst('MAINNET_MULTISIG') || deployed.multisig || '');
    const feeRecipient = ethers.getAddress(envFirst('MAINNET_FEE_RECIPIENT') || deployed.feeRecipient || '');
    const usdt = ethers.getAddress(envFirst('MAINNET_USDT') || deployed.usdt || '');

    if (!raceAddr || !ctlAddr || !internalAddr || !multisig) {
        fail('Missing race/controller/internal/multisig addresses (env or deployment json)');
    }

    const race = await ethers.getContractAt(
        [
            'function multisig() view returns (address)',
            'function MAX_SUPPLY() view returns (uint256)',
            'function tradeGateway() view returns (address)',
            'function tradingController() view returns (address)',
            'function tradingMode() view returns (uint8)',
            'function BUY_FEE_BPS() view returns (uint256)',
        ],
        raceAddr,
    );
    const ctl = await ethers.getContractAt('RaceSwapController', ctlAddr);
    const internal = await ethers.getContractAt('RaceInternalSwap', internalAddr);

    const results = [];
    const check = async (name, fn) => {
        try {
            await fn();
            results.push({ name, ok: true });
            console.log('PASS', name);
        } catch (e) {
            results.push({ name, ok: false, error: e.message || String(e) });
            console.log('FAIL', name, e.message || e);
        }
    };

    await check('chainId-56', async () => {
        if (Number(net.chainId) !== 56) fail('bad chain');
    });
    await check('token-multisig', async () => {
        if (ethers.getAddress(await race.multisig()) !== multisig) fail('token multisig mismatch');
    });
    await check('max-supply-150m', async () => {
        if ((await race.MAX_SUPPLY()) !== ethers.parseEther('150000000')) fail('MAX_SUPPLY');
    });
    await check('controller-constants-fees', async () => {
        if ((await ctl.BUY_FEE_BPS()) !== 0n) fail('BUY fee');
        if ((await ctl.SELL_FEE_BPS()) !== 200n) fail('SELL fee');
    });
    await check('internal-fees', async () => {
        if ((await internal.BUY_FEE_BPS()) !== 0n) fail('internal BUY');
        if ((await internal.SELL_FEE_BPS()) !== 200n) fail('internal SELL');
    });
    await check('controller-multisig', async () => {
        if (ethers.getAddress(await ctl.multisig()) !== multisig) fail('ctl multisig');
    });
    await check('controller-feeRecipient', async () => {
        if (feeRecipient && ethers.getAddress(await ctl.feeRecipient()) !== feeRecipient) fail('fee recipient');
    });
    await check('internal-executor-is-controller', async () => {
        if (ethers.getAddress(await internal.executor()) !== ctlAddr) fail('executor');
    });
    await check('tradeGateway-is-controller', async () => {
        const gw = await race.tradeGateway();
        if (gw === ethers.ZeroAddress) fail('tradeGateway unset — Pair SELL fee bypass OPEN');
        if (ethers.getAddress(gw) !== ctlAddr) fail(`tradeGateway=${gw} != controller`);
    });
    await check('tradingController-is-controller', async () => {
        const tc = await race.tradingController();
        if (tc === ethers.ZeroAddress) fail('tradingController unset');
        if (ethers.getAddress(tc) !== ctlAddr) fail(`tradingController=${tc}`);
    });
    await check('controller-race-usdt', async () => {
        if (ethers.getAddress(await ctl.race()) !== raceAddr) fail('ctl.race');
        if (usdt && ethers.getAddress(await ctl.usdt()) !== usdt) fail('ctl.usdt');
    });
    await check('no-gateway-direct-as-tradeGateway', async () => {
        // Soft check: gateway code size only; human must ensure not GatewayDirect
        const gw = await race.tradeGateway();
        const code = await ethers.provider.getCode(gw);
        if (!code || code === '0x') fail('gateway has no code');
    });

    const failed = results.filter((r) => !r.ok);
    const report = {
        chainId: Number(net.chainId),
        verifiedAt: new Date().toISOString(),
        addresses: { raceAddr, ctlAddr, internalAddr, multisig, feeRecipient, usdt },
        results,
        passed: failed.length === 0,
    };
    const outDir = path.join(__dirname, '..', 'deployments', 'mainnet');
    fs.mkdirSync(outDir, { recursive: true });
    const outFile = path.join(outDir, 'swap-stack-verify-latest.json');
    fs.writeFileSync(outFile, JSON.stringify(report, null, 2));
    console.log('Wrote', outFile);

    if (failed.length) {
        console.error(`VERIFY FAILED: ${failed.length} check(s)`);
        process.exit(1);
    }
    console.log('VERIFY PASSED');
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

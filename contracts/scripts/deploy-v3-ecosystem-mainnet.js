/**
 * MAINNET V3 ecosystem deploy (explicit operator GO).
 * Reuses live RaceMultiSigV3. Deploys:
 *   RaceCoin → RaceInternalSwap → RaceSwapController → RaceIncomeModule
 * Does NOT deploy RaceIncomeVault (RACE-only member income).
 * Does NOT auto-execute Multisig wiring (prints calldata only).
 *
 *   npx hardhat run scripts/deploy-v3-ecosystem-mainnet.js --network bsc
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { parseEnvFile, looksLikePlaceholderKey, envFirst } = require('./lib/loadContractsEnv');

const MAINNET_ENV = path.join(__dirname, '..', '.env.mainnet');
const FALLBACK_ENV = path.join(__dirname, '..', '.env');
const MULTISIG_V3 = '0xd656Aba082159dC68E15F6Dabc07A8184edc4A39';
const MAINNET_USDT = '0x55d398326f99059fF775485246999027B3197955';
const MAINNET_ROUTER = '0x10ED43C718714eb63d5aA57B78B54704E256024E';

function loadEnv() {
    const file = fs.existsSync(MAINNET_ENV) ? MAINNET_ENV : FALLBACK_ENV;
    if (!fs.existsSync(file)) throw new Error('STOP: no .env.mainnet or .env');
    const parsed = parseEnvFile(file);
    for (const [k, v] of Object.entries(parsed)) process.env[k] = v;
    console.log('Loaded env:', file);
}

async function main() {
    loadEnv();

    const net = await ethers.provider.getNetwork();
    const chainId = Number(net.chainId);
    if (chainId !== 56) throw new Error(`STOP: chainId ${chainId} != 56`);
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'mainnet') {
        throw new Error('STOP: DEPLOY_ENV=mainnet required');
    }
    if (String(process.env.CONFIRM_MAINNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT=YES required');
    }
    if (String(process.env.EXPECTED_CHAIN_ID || '56') !== '56') {
        throw new Error('STOP: EXPECTED_CHAIN_ID must be 56');
    }

    const pk = envFirst('MAINNET_DEPLOYER_PRIVATE_KEY', 'DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) throw new Error('STOP: deployer key missing');

    const [deployer] = await ethers.getSigners();
    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Network:', network.name, 'chainId:', chainId);
    console.log('Deployer:', deployer.address);
    console.log('BNB:', ethers.formatEther(bal));
    if (bal < ethers.parseEther('0.02')) {
        throw new Error('STOP: need ≥0.02 BNB for full V3 deploy');
    }

    const multisig = ethers.getAddress(envFirst('MAINNET_MULTISIG', 'RACE_MULTISIG_CONTRACT') || MULTISIG_V3);
    const v3 = await ethers.getContractAt('RaceMultiSigV3', multisig);
    if ((await v3.REQUIRED()) !== 3n) throw new Error('STOP: Multisig REQUIRED != 3');
    if ((await v3.SIGNER_COUNT()) !== 5n) throw new Error('STOP: Multisig SIGNER_COUNT != 5');

    const usdt = ethers.getAddress(envFirst('MAINNET_USDT', 'USDT') || MAINNET_USDT);
    const router = ethers.getAddress(envFirst('MAINNET_PANCAKE_ROUTER', 'PANCAKE_ROUTER') || MAINNET_ROUTER);
    const feeRecipient = ethers.getAddress(
        envFirst('MAINNET_FEE_RECIPIENT', 'ICO_ADMIN_WALLET') || deployer.address,
    );
    const authSigner = ethers.getAddress(
        envFirst('MAINNET_SWAP_AUTH_SIGNER', 'ORACLE_UPDATER', 'ICO_ADMIN_WALLET') || deployer.address,
    );
    const price = ethers.parseEther(envFirst('MAINNET_INTERNAL_PRICE', 'RACE_REWARD_PRICE_USDT') || '0.05');

    const record = {
        network: 'bsc',
        chainId: 56,
        deployedAt: new Date().toISOString(),
        deployer: deployer.address,
        RaceMultiSigV3: multisig,
        usdt,
        pancakeRouter: router,
        feeRecipient,
        authSigner,
        internalPriceUsdtPerRace: ethers.formatEther(price),
        addresses: { RaceMultiSigV3: multisig },
        txs: {},
        notes: [
            'RaceIncomeVault NOT deployed (member income = RaceIncomeModule / RACE only).',
            'Multisig wiring NOT auto-executed — use calldata below with 3-of-5.',
            'Initial 1M RACE minted to Multisig on RaceCoin deploy.',
        ],
    };

    async function deployNamed(label, name, args) {
        console.log('Deploying', label, '...');
        const factory = await ethers.getContractFactory(name);
        const c = await factory.deploy(...args);
        await c.waitForDeployment();
        const addr = await c.getAddress();
        const tx = c.deploymentTransaction();
        record.addresses[label] = addr;
        record.txs[label] = tx ? tx.hash : null;
        console.log(label + ':', addr);
        console.log('  tx:', tx?.hash || '(none)');
        return c;
    }

    const race = await deployNamed('RaceCoin', 'RaceCoin', [multisig]);
    const maxSupply = await race.MAX_SUPPLY();
    if (maxSupply !== ethers.parseEther('150000000')) {
        throw new Error('STOP: MAX_SUPPLY mismatch after deploy');
    }
    if ((await race.multisig()) !== multisig) throw new Error('STOP: race.multisig mismatch');

    // admin=deployer for LP add; withdraw remains Multisig-only
    const internal = await deployNamed('RaceInternalSwap', 'RaceInternalSwap', [
        deployer.address,
        multisig,
        await race.getAddress(),
        usdt,
        price,
    ]);

    const controller = await deployNamed('RaceSwapController', 'RaceSwapController', [
        multisig,
        await race.getAddress(),
        usdt,
        await internal.getAddress(),
        router,
        feeRecipient,
        authSigner,
    ]);

    const incomeModule = await deployNamed('RaceIncomeModule', 'RaceIncomeModule', [
        multisig,
        await race.getAddress(),
    ]);

    const raceIface = race.interface;
    const internalIface = internal.interface;
    const moduleIface = incomeModule.interface;
    record.multisigWiringCalldata = {
        setIncomeModule: raceIface.encodeFunctionData('setIncomeModule', [await incomeModule.getAddress()]),
        setTradeGateway: raceIface.encodeFunctionData('setTradeGateway', [await controller.getAddress()]),
        setTradingController: raceIface.encodeFunctionData('setTradingController', [await controller.getAddress()]),
        setSellBurnMarket_internal: raceIface.encodeFunctionData('setSellBurnMarket', [
            await internal.getAddress(),
            true,
        ]),
        setFeeExempt_controller: raceIface.encodeFunctionData('setFeeExempt', [await controller.getAddress(), true]),
        setFeeExempt_internal: raceIface.encodeFunctionData('setFeeExempt', [await internal.getAddress(), true]),
        setExecutor: internalIface.encodeFunctionData('setExecutor', [await controller.getAddress()]),
        setFeeRecipient_internal: internalIface.encodeFunctionData('setFeeRecipient', [feeRecipient]),
        setPoster_hint: 'Multisig → IncomeModule.setPoster(backend, true) — set backend address manually',
        warning: 'Never setTradeGateway to RaceSwapGatewayDirect / RaceUSDTGateway.',
    };

    const dir = path.join(__dirname, '..', 'deployments', 'mainnet');
    fs.mkdirSync(dir, { recursive: true });
    const stamped = path.join(dir, `v3-ecosystem-${Date.now()}.json`);
    const latest = path.join(dir, 'v3-ecosystem-latest.json');
    fs.writeFileSync(stamped, JSON.stringify(record, null, 2));
    fs.writeFileSync(latest, JSON.stringify(record, null, 2));
    console.log('Wrote', stamped);
    console.log(JSON.stringify(record, null, 2));
    console.log('DONE deploy. Next: Multisig 3-of-5 execute wiring calldata, then verify.');
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

/**
 * PREPARE / OPTIONAL DEPLOY — New Testnet stack bound to existing RaceMultiSigV3.
 *
 * Default: DRY_RUN=1 (compile-time checks + plan print only; NO broadcast).
 * To actually deploy later (after approval):
 *   CONFIRM_V3_ECOSYSTEM_DEPLOY=YES DRY_RUN=0 npx hardhat run --network bscTestnet scripts/deploy-full-ecosystem-v3-testnet.js
 *
 * Does NOT touch live V2 stack, V2 ops 0–21, Mainnet, or move liquidity.
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { loadTestnetEnvOnly, envFirst, looksLikePlaceholderKey } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

const DRY = String(process.env.DRY_RUN || '1') !== '0';

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'testnet') {
        throw new Error('STOP: DEPLOY_ENV must be testnet');
    }
    if (process.env.CONFIRM_MAINNET_DEPLOYMENT) {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT must not be set');
    }

    const v3Path = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-v3-latest.json');
    if (!fs.existsSync(v3Path)) throw new Error('STOP: multisig-v3-latest.json missing');
    const v3Dep = JSON.parse(fs.readFileSync(v3Path, 'utf8'));
    const v3Addr = v3Dep.RaceMultiSigV3;
    const v3 = await ethers.getContractAt('RaceMultiSigV3', v3Addr);
    if ((await v3.REQUIRED()) !== 3n) throw new Error('STOP: V3 REQUIRED != 3');
    if ((await v3.TIMELOCK()) !== 0n) throw new Error('STOP: V3 TIMELOCK != 0');

    const live = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );

    const plan = {
        mode: DRY ? 'DRY_RUN' : 'LIVE_DEPLOY',
        chainId: 97,
        existingV3: v3Addr,
        preserveV2: live.addresses.RaceMultiSigV2,
        preserveV2Ops: '0-21 do not cancel/execute',
        deployOrder: [
            'RaceCoin(v3)',
            'MockERC20 USDT (new testnet mock OR reuse policy TBD)',
            'RaceInternalSwap(admin, v3, race, usdt, price)',
            'RaceSwapController(v3, race, usdt, internal, router, feeRecipient, authSigner)',
            'RaceIncomeVault(deployer, usdt, ...) then transferOwnership(v3)+accept via V3',
            'createPair; V3 immediate config: quote, feeExempt, gateway, executor, pair, pancake',
            'Seed InternalVault + separate Pancake LP (new liquidity only — do not move V2 LP)',
        ],
        tokenomics: {
            MAX_SUPPLY: '150000000',
            INITIAL_MINT: '1000000',
            BUY_FEE_BPS: 0,
            SELL_FEE_BPS: 200,
            transferFeeDefault: 0,
            transferFeeCapBps: 400,
        },
    };

    console.log(JSON.stringify(plan, null, 2));

    if (DRY) {
        console.log('DRY_RUN_COMPLETE — no transactions broadcast. Set DRY_RUN=0 and CONFIRM_V3_ECOSYSTEM_DEPLOY=YES after approval.');
        const out = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'v3-ecosystem-deploy-plan-latest.json');
        fs.writeFileSync(out, JSON.stringify({ ...plan, preparedAt: new Date().toISOString() }, null, 2));
        return;
    }

    if (String(process.env.CONFIRM_V3_ECOSYSTEM_DEPLOY || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_V3_ECOSYSTEM_DEPLOY=YES required for live deploy');
    }
    if (String(process.env.CONFIRM_TESTNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_TESTNET_DEPLOYMENT=YES required');
    }

    const [deployer] = await ethers.getSigners();
    const pk = envFirst('TESTNET_DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) throw new Error('STOP: TESTNET_DEPLOYER_PRIVATE_KEY missing');

    const feeRecipient = ethers.getAddress(envFirst('TESTNET_FEE_RECIPIENT') || deployer.address);
    const authSigner = ethers.getAddress(envFirst('TESTNET_SWAP_AUTH_SIGNER') || deployer.address);
    const routerAddr = ethers.getAddress(
        envFirst('TESTNET_PANCAKE_ROUTER') || '0xD99D1c33F9fC3444f8101754aBC46c52416550D1',
    );
    const settlementSigner = ethers.getAddress(envFirst('INCOME_VAULT_SETTLEMENT_SIGNER') || authSigner);
    const incomePool = ethers.getAddress(envFirst('INCOME_VAULT_LIQUIDITY_POOL') || deployer.address);
    const price = ethers.parseEther(envFirst('TESTNET_INTERNAL_PRICE', '1') || '1');

    const record = {
        network: 'bscTestnet',
        chainId: 97,
        deployedAt: new Date().toISOString(),
        governance: 'RaceMultiSigV3',
        RaceMultiSigV3: v3Addr,
        deployer: deployer.address,
        feeRecipient,
        authSigner,
        pancakeRouter: routerAddr,
        legacyV2StackPreserved: live.addresses,
        addresses: { RaceMultiSigV3: v3Addr },
        txs: {},
        notes: [
            'V3 TIMELOCK=0 — config executable immediately after 3-of-5.',
            'Legacy V2 stack and ops 0-21 intentionally preserved / not migrated by this script.',
        ],
    };

    async function deployNamed(label, factoryName, args) {
        console.log('Deploying', label, '...');
        const factory = await ethers.getContractFactory(factoryName);
        const c = await factory.deploy(...args);
        await c.waitForDeployment();
        const addr = await c.getAddress();
        const tx = c.deploymentTransaction();
        record.addresses[label] = addr;
        record.txs[label] = tx ? tx.hash : null;
        console.log(label, addr, tx?.hash);
        return c;
    }

    const race = await deployNamed('RaceCoin', 'RaceCoin', [v3Addr]);
    const usdt = await deployNamed('MockERC20_USDT', 'MockERC20', ['Testnet USDT V3', 'USDT', 18]);
    // admin = V3 so deployer has no permanent rescue/admin on InternalSwap (reserves still Multisig-only).
    const internal = await deployNamed('RaceInternalSwap', 'RaceInternalSwap', [
        v3Addr,
        v3Addr,
        await race.getAddress(),
        await usdt.getAddress(),
        price,
    ]);
    const controller = await deployNamed('RaceSwapController', 'RaceSwapController', [
        v3Addr,
        await race.getAddress(),
        await usdt.getAddress(),
        await internal.getAddress(),
        routerAddr,
        feeRecipient,
        authSigner,
    ]);
    const vault = await deployNamed('RaceIncomeVault', 'RaceIncomeVault', [
        deployer.address,
        await usdt.getAddress(),
        settlementSigner,
        feeRecipient,
        incomePool,
    ]);

    record.tokenChecks = {
        totalSupply: (await race.totalSupply()).toString(),
        maxSupply: (await race.MAX_SUPPLY()).toString(),
        multisig: await race.multisig(),
        initialMintOk: (await race.totalSupply()) === ethers.parseEther('1000000'),
        maxSupplyOk: (await race.MAX_SUPPLY()) === ethers.parseEther('150000000'),
    };

    const dir = path.join(__dirname, '..', 'deployments', 'bscTestnet');
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    fs.writeFileSync(path.join(dir, `full-ecosystem-v3-${stamp}.json`), JSON.stringify(record, null, 2));
    fs.writeFileSync(path.join(dir, 'full-ecosystem-v3-latest.json'), JSON.stringify(record, null, 2));
    // Do NOT overwrite full-ecosystem-latest.json (V2 stack).
    console.log('V3_ECOSYSTEM_DEPLOYED', JSON.stringify(record.addresses, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

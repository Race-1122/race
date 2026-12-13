/**
 * Redeploy RaceIncomeModule (settleTo) against live V3 RaceCoin + Multisig.
 * Does not change RaceCoin; Multisig must setIncomeModule(new) + setPoster.
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { parseEnvFile, looksLikePlaceholderKey, envFirst } = require('./lib/loadContractsEnv');

const MAINNET_ENV = path.join(__dirname, '..', '.env.mainnet');

function loadEnv() {
    const file = fs.existsSync(MAINNET_ENV) ? MAINNET_ENV : path.join(__dirname, '..', '.env');
    const parsed = parseEnvFile(file);
    for (const [k, v] of Object.entries(parsed)) process.env[k] = v;
}

async function main() {
    loadEnv();
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 56) throw new Error('STOP: mainnet only');
    if (String(process.env.CONFIRM_MAINNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT=YES required');
    }

    const latestPath = path.join(__dirname, '..', 'deployments', 'mainnet', 'v3-ecosystem-latest.json');
    const latest = JSON.parse(fs.readFileSync(latestPath, 'utf8'));
    const multisig = latest.addresses.RaceMultiSigV3;
    const race = latest.addresses.RaceCoin;
    const [deployer] = await ethers.getSigners();
    console.log('Deployer', deployer.address);
    console.log('RaceCoin', race, 'Multisig', multisig);

    const factory = await ethers.getContractFactory('RaceIncomeModule');
    const module = await factory.deploy(multisig, race);
    await module.waitForDeployment();
    const addr = await module.getAddress();
    const tx = module.deploymentTransaction()?.hash;
    console.log('RaceIncomeModule NEW:', addr, tx);

    latest.addresses.RaceIncomeModule = addr;
    latest.addresses.RaceIncomeModulePrevious = '0x45bd5077bD372F22F2492BfB0a04CDFA4bef7c85';
    latest.txs.RaceIncomeModule = tx;
    latest.multisigWiringCalldata = latest.multisigWiringCalldata || {};
    const raceIface = new ethers.Interface(['function setIncomeModule(address)']);
    latest.multisigWiringCalldata.setIncomeModule = raceIface.encodeFunctionData('setIncomeModule', [addr]);
    latest.redeployedIncomeModuleAt = new Date().toISOString();
    latest.notes = [
        ...(latest.notes || []),
        'IncomeModule redeployed with settleTo (poster credit+mint). Update Multisig setIncomeModule + setPoster.',
    ];

    fs.writeFileSync(latestPath, JSON.stringify(latest, null, 2));
    const stamped = path.join(
        __dirname,
        '..',
        'deployments',
        'mainnet',
        `income-module-redeploy-${Date.now()}.json`,
    );
    fs.writeFileSync(
        stamped,
        JSON.stringify({ RaceIncomeModule: addr, tx, race, multisig, deployedAt: new Date().toISOString() }, null, 2),
    );

    // Patch .env.mainnet + root .env pointers (no secrets printed)
    for (const envFile of [
        path.join(__dirname, '..', '.env.mainnet'),
        path.join(__dirname, '..', '..', '.env'),
    ]) {
        if (!fs.existsSync(envFile)) continue;
        let t = fs.readFileSync(envFile, 'utf8');
        const set = (k, v) => {
            const re = new RegExp('^' + k + '=.*$', 'm');
            if (re.test(t)) t = t.replace(re, k + '=' + v);
            else t = t.trimEnd() + '\n' + k + '=' + v + '\n';
        };
        set('RACE_INCOME_MODULE', addr);
        set('RACE_TOKEN_CONTRACT', race);
        set('RACE_MULTISIG_CONTRACT', multisig);
        if (envFile.endsWith('.env.mainnet')) {
            set('MAINNET_RACE_TOKEN', race);
            set('MAINNET_MULTISIG', multisig);
        }
        fs.writeFileSync(envFile, t);
        console.log('Updated', envFile);
    }

    console.log(JSON.stringify({ RaceIncomeModule: addr, tx }, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

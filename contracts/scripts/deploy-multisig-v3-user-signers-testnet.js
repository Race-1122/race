/**
 * Deploy RaceMultiSigV3 on BSC Testnet with USER-provided signer addresses.
 * Does NOT require signer private keys (only deployer gas key).
 * Does NOT touch live V2 ops / Mainnet.
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { loadTestnetEnvOnly, envFirst, looksLikePlaceholderKey } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'testnet') {
        throw new Error('STOP: DEPLOY_ENV must be testnet');
    }
    if (process.env.CONFIRM_MAINNET_DEPLOYMENT) {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT must not be set');
    }
    if (String(process.env.CONFIRM_TESTNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_TESTNET_DEPLOYMENT=YES required');
    }
    if (String(process.env.CONFIRM_USER_MULTISIG_V3_DEPLOY || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_USER_MULTISIG_V3_DEPLOY=YES required');
    }

    const [deployer] = await ethers.getSigners();
    const pk = envFirst('TESTNET_DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) throw new Error('STOP: TESTNET_DEPLOYER_PRIVATE_KEY missing');

    // Prefer .env MULTISIG_SIGNERS CSV; fallback TESTNET_MULTISIG_SIGNER_1..5
    let signers = [];
    const csv = envFirst('MULTISIG_SIGNERS');
    if (csv) {
        signers = csv.split(',').map((s) => ethers.getAddress(s.trim())).filter(Boolean);
    } else {
        for (let i = 1; i <= 5; i++) {
            signers.push(ethers.getAddress(envFirst(`TESTNET_MULTISIG_SIGNER_${i}`)));
        }
    }
    if (signers.length !== 5) throw new Error('STOP: need exactly 5 Multisig signers');
    if (new Set(signers.map((s) => s.toLowerCase())).size !== 5) {
        throw new Error('STOP: signers not unique');
    }

    const livePath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json');
    const live = JSON.parse(fs.readFileSync(livePath, 'utf8'));
    const v2Addr = live.addresses.RaceMultiSigV2;
    const v2 = await ethers.getContractAt('RaceMultiSigV2', v2Addr);
    const v2Count = Number(await v2.operationCount());

    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Network', network.name, 'chainId', 97);
    console.log('Deployer', deployer.address, 'tBNB', ethers.formatEther(bal));
    console.log('Preserving live V2', v2Addr, 'ops', v2Count);
    if (bal < ethers.parseEther('0.002')) throw new Error('STOP: deployer tBNB too low');

    console.log('Deploying RaceMultiSigV3 with USER signers', signers);
    const factory = await ethers.getContractFactory('RaceMultiSigV3');
    const ms = await factory.deploy(signers);
    await ms.waitForDeployment();
    const addr = await ms.getAddress();
    const deployTx = ms.deploymentTransaction();
    const rc = await deployTx.wait();

    const required = await ms.REQUIRED();
    const timelock = await ms.TIMELOCK();
    const stored = await ms.getSigners();
    if (required !== 3n) throw new Error('STOP: REQUIRED != 3');
    if (timelock !== 0n) throw new Error('STOP: TIMELOCK != 0');
    for (let i = 0; i < 5; i++) {
        if (stored[i].toLowerCase() !== signers[i].toLowerCase()) {
            throw new Error(`STOP: on-chain signer ${i} mismatch`);
        }
    }

    const out = {
        network: 'bscTestnet',
        chainId: 97,
        deployedAt: new Date().toISOString(),
        deployer: deployer.address,
        RaceMultiSigV3: addr,
        deployTx: deployTx.hash,
        deployBlock: rc.blockNumber,
        gasUsed: rc.gasUsed.toString(),
        REQUIRED: '3',
        TIMELOCK: '0',
        signers,
        signerSource: 'USER_PROVIDED_ADDRESSES',
        note: 'Approve→execute immediate (no 48h wait). Signer private keys were not used/stored by this script.',
        liveV2Preserved: {
            address: v2Addr,
            operationCount: v2Count,
            note: 'Old auto-gen V2/V3 untouched; this is a new V3 for user wallets',
        },
        previousAutoGenV3: '0x9015684e4ddE209e57AbC75d8147A813D770Cb4e',
    };

    const dir = path.join(__dirname, '..', 'deployments', 'bscTestnet');
    fs.mkdirSync(dir, { recursive: true });
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    fs.writeFileSync(path.join(dir, `multisig-v3-user-${stamp}.json`), JSON.stringify(out, null, 2));
    fs.writeFileSync(path.join(dir, 'multisig-v3-user-latest.json'), JSON.stringify(out, null, 2));
    // Also refresh multisig-v3-latest.json to point at the user Multisig
    fs.writeFileSync(path.join(dir, 'multisig-v3-latest.json'), JSON.stringify(out, null, 2));
    console.log(JSON.stringify(out, null, 2));
    console.log('USER_V3_DEPLOY_OK', addr);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

/**
 * Deploy RaceMultiSigV3 ONLY on BSC Mainnet (chain 56).
 * Signers from contracts/.env MULTISIG_SIGNERS (5 addresses).
 * Does NOT deploy RaceCoin / Controller / InternalSwap / Vault.
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { loadContractsEnv, envFirst, looksLikePlaceholderKey } = require('./lib/loadContractsEnv');

loadContractsEnv();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 56) throw new Error('STOP: chainId != 56 (mainnet only)');
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'mainnet') {
        throw new Error('STOP: DEPLOY_ENV must be mainnet');
    }
    if (String(process.env.CONFIRM_MAINNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT=YES required');
    }
    if (String(process.env.CONFIRM_MAINNET_MULTISIG_V3_DEPLOY || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_MAINNET_MULTISIG_V3_DEPLOY=YES required');
    }
    if (String(process.env.CONFIRM_TESTNET_DEPLOYMENT || '').toUpperCase() === 'YES') {
        throw new Error('STOP: CONFIRM_TESTNET_DEPLOYMENT must not be set for mainnet');
    }

    const pk = envFirst('DEPLOYER_PRIVATE_KEY', 'MAINNET_DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) throw new Error('STOP: DEPLOYER_PRIVATE_KEY missing');

    const [deployer] = await ethers.getSigners();
    const derived = new ethers.Wallet(pk.startsWith('0x') ? pk : `0x${pk}`).address;
    if (deployer.address.toLowerCase() !== derived.toLowerCase()) {
        throw new Error(`STOP: hardhat signer ${deployer.address} != key address ${derived}`);
    }

    const csv = envFirst('MULTISIG_SIGNERS');
    if (!csv) throw new Error('STOP: MULTISIG_SIGNERS missing in .env');
    const signers = csv.split(',').map((s) => ethers.getAddress(s.trim())).filter(Boolean);
    if (signers.length !== 5) throw new Error('STOP: MULTISIG_SIGNERS must have exactly 5');
    if (new Set(signers.map((s) => s.toLowerCase())).size !== 5) {
        throw new Error('STOP: Multisig signers not unique');
    }

    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Network', network.name, 'chainId', 56);
    console.log('Deployer', deployer.address, 'BNB', ethers.formatEther(bal));
    console.log('Signers', signers);
    if (bal < ethers.parseEther('0.02')) throw new Error('STOP: deployer BNB too low (<0.02)');

    console.log('Deploying RaceMultiSigV3 (TIMELOCK=0, 3-of-5)...');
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
        network: 'bsc',
        chainId: 56,
        deployedAt: new Date().toISOString(),
        deployer: deployer.address,
        RaceMultiSigV3: addr,
        deployTx: deployTx.hash,
        deployBlock: rc.blockNumber,
        gasUsed: rc.gasUsed.toString(),
        REQUIRED: '3',
        TIMELOCK: '0',
        signers,
        bscscan: `https://bscscan.com/address/${addr}`,
        note: 'Multisig only. Token/Controller/InternalSwap/Vault NOT deployed in this tx.',
    };

    const dir = path.join(__dirname, '..', 'deployments', 'bsc');
    fs.mkdirSync(dir, { recursive: true });
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    fs.writeFileSync(path.join(dir, `multisig-v3-${stamp}.json`), JSON.stringify(out, null, 2));
    fs.writeFileSync(path.join(dir, 'multisig-v3-latest.json'), JSON.stringify(out, null, 2));
    console.log(JSON.stringify(out, null, 2));
    console.log('MAINNET_MULTISIG_V3_OK', addr);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

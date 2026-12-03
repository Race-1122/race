/**
 * Deploy RaceMultiSigV3 ONLY on BSC Testnet (chain 97).
 * Does NOT touch live RaceMultiSigV2, ops 0–21, Mainnet, or ownership migration.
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

    const [deployer] = await ethers.getSigners();
    const pk = envFirst('TESTNET_DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) throw new Error('STOP: TESTNET_DEPLOYER_PRIVATE_KEY missing');

    const signers = [];
    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const addr = ethers.getAddress(envFirst(`TESTNET_MULTISIG_SIGNER_${i}`));
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        if (!k) throw new Error(`STOP: TESTNET_MULTISIG_SIGNER_${i}_KEY missing`);
        const w = new ethers.Wallet(k.startsWith('0x') ? k : `0x${k}`);
        if (w.address.toLowerCase() !== addr.toLowerCase()) {
            throw new Error(`STOP: signer ${i} key/address mismatch ${w.address} vs ${addr}`);
        }
        signers.push(addr);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const unique = new Set(signers.map((s) => s.toLowerCase()));
    if (unique.size !== 5) throw new Error('STOP: signers not unique');

    // Preserve check: live V2 ops must remain pending (read-only)
    const livePath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json');
    const live = JSON.parse(fs.readFileSync(livePath, 'utf8'));
    const v2 = await ethers.getContractAt('RaceMultiSigV2', live.addresses.RaceMultiSigV2);
    const v2Count = Number(await v2.operationCount());
    let v2Executed = 0;
    for (let i = 0; i < v2Count; i++) {
        const op = await v2.getOperation(i);
        if (op.executed) v2Executed += 1;
    }
    console.log('Live V2', live.addresses.RaceMultiSigV2, 'ops', v2Count, 'executed', v2Executed);
    if (v2Executed > 0) {
        console.warn('NOTE: some V2 ops already executed (not by this script) — continuing V3-only deploy');
    }

    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Network', network.name, 'chainId', 97);
    console.log('Deployer', deployer.address, 'tBNB', ethers.formatEther(bal));
    if (bal < ethers.parseEther('0.002')) throw new Error('STOP: deployer tBNB too low');

    console.log('Deploying RaceMultiSigV3 with signers', signers);
    const factory = await ethers.getContractFactory('RaceMultiSigV3');
    const ms = await factory.deploy(signers);
    await ms.waitForDeployment();
    const addr = await ms.getAddress();
    const deployTx = ms.deploymentTransaction();
    const rc = await deployTx.wait();

    const required = await ms.REQUIRED();
    const timelock = await ms.TIMELOCK();
    const stored = await ms.getSigners();
    if (required !== 3n) throw new Error('STOP: REQUIRED != 3 after deploy');
    if (timelock !== 0n) throw new Error('STOP: TIMELOCK != 0 after deploy');
    for (let i = 0; i < 5; i++) {
        if (stored[i].toLowerCase() !== signers[i].toLowerCase()) {
            throw new Error(`STOP: on-chain signer ${i} mismatch`);
        }
    }

    // Disposable probes for governance tests (NOT live Token/Controller/Vault)
    const Recorder = await ethers.getContractFactory('RaceMultiSigV2Recorder');
    const recorder = await Recorder.deploy();
    await recorder.waitForDeployment();
    const recorderTx = recorder.deploymentTransaction();
    await recorderTx.wait();

    const Pausable = await ethers.getContractFactory('RaceMultiSigV2Pausable');
    const pausable = await Pausable.deploy();
    await pausable.waitForDeployment();
    const pausableTx = pausable.deploymentTransaction();
    await pausableTx.wait();

    const MintMock = await ethers.getContractFactory('RaceMultiSigV2MintMock');
    const mintMock = await MintMock.deploy();
    await mintMock.waitForDeployment();
    const mintTx = mintMock.deploymentTransaction();
    await mintTx.wait();

    // Probe with onlyMultisig-style fee/gateway/vault setters (msg.sender == V3)
    const Probe = await ethers.getContractFactory('RaceMultiSigV3GovernanceProbe');
    let probe;
    let probeTxHash = null;
    try {
        probe = await Probe.deploy(addr);
        await probe.waitForDeployment();
        probeTxHash = probe.deploymentTransaction().hash;
        await probe.deploymentTransaction().wait();
    } catch (e) {
        // Will compile probe in same run — if missing, script fails below
        throw e;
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
        REQUIRED: required.toString(),
        TIMELOCK: timelock.toString(),
        signers,
        probes: {
            recorder: await recorder.getAddress(),
            recorderTx: recorderTx.hash,
            pausable: await pausable.getAddress(),
            pausableTx: pausableTx.hash,
            mintMock: await mintMock.getAddress(),
            mintMockTx: mintTx.hash,
            governanceProbe: await probe.getAddress(),
            governanceProbeTx: probeTxHash,
        },
        liveV2Preserved: {
            address: live.addresses.RaceMultiSigV2,
            operationCount: v2Count,
            executedCount: v2Executed,
            note: 'V3 deploy did not cancel/execute/modify V2 ops',
        },
        migrationNote:
            'Token/Controller/InternalSwap/IncomeVault still authorize live V2 only. V3 does not control them until separate migration approval.',
    };

    const dir = path.join(__dirname, '..', 'deployments', 'bscTestnet');
    fs.mkdirSync(dir, { recursive: true });
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    fs.writeFileSync(path.join(dir, `multisig-v3-${stamp}.json`), JSON.stringify(out, null, 2));
    fs.writeFileSync(path.join(dir, 'multisig-v3-latest.json'), JSON.stringify(out, null, 2));
    console.log(JSON.stringify(out, null, 2));
    console.log('V3_DEPLOY_OK', addr);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

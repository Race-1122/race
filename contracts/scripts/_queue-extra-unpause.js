/**
 * Queue a second controller.unpause for FULL_PAUSE recovery after EMERGENCY used the first.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const signers = keys.map((k) => new ethers.Wallet(k, ethers.provider));
    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const data = controller.interface.encodeFunctionData('unpause', []);
    const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(dep.addresses.RaceSwapController, 0, data);
    const tx = await ms.connect(signers[0]).submitTimelockedTransaction(dep.addresses.RaceSwapController, 0, data);
    await tx.wait();
    for (const s of signers.slice(0, 3)) {
        const c = await ms.connect(s).confirmOperation(id);
        await c.wait();
    }
    const op = await ms.getOperation(id);
    const row = {
        label: 'controller_unpause_after_fullPause',
        id: id.toString(),
        target: dep.addresses.RaceSwapController,
        eta: op.eta.toString(),
        etaIso: new Date(Number(op.eta) * 1000).toISOString(),
        submitTx: tx.hash,
    };
    const f = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-postconfig-queue-latest.json');
    const j = JSON.parse(fs.readFileSync(f, 'utf8'));
    j.queued.push(row);
    fs.writeFileSync(f, JSON.stringify(j, null, 2));
    console.log(JSON.stringify(row, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

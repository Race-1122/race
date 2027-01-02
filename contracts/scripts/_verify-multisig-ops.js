/**
 * Read-only Multisig queue status on BSC Testnet (97). .env.testnet only.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const queuePath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-queue-latest.json');
    const depPath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json');
    const queue = JSON.parse(fs.readFileSync(queuePath, 'utf8'));
    const dep = JSON.parse(fs.readFileSync(depPath, 'utf8'));

    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const block = await ethers.provider.getBlock('latest');
    const now = Number(block.timestamp);
    const count = Number(await ms.operationCount());
    const signers = await ms.getSigners();

    const ops = [];
    for (let i = 0; i < count; i++) {
        const op = await ms.getOperation(i);
        const eta = Number(op.eta);
        const confirmations = Number(op.confirmations);
        const approvals = [];
        for (const s of signers) {
            approvals.push({ signer: s, approved: await ms.hasApproved(i, s) });
        }
        const queuedMeta = (queue.queued || []).find((q) => String(q.id) === String(i));
        ops.push({
            id: i,
            label: queuedMeta?.label || null,
            kind: Number(op.kind),
            target: op.target,
            executed: op.executed,
            confirmations,
            required: 3,
            eta,
            etaIso: eta ? new Date(eta * 1000).toISOString() : null,
            secsLeft: Math.max(0, eta - now),
            executable: eta > 0 && now >= eta && !op.executed && confirmations >= 3,
            approvals,
            submitTx: queuedMeta?.submitTx || null,
        });
    }

    const maxEta = ops.reduce((m, o) => Math.max(m, o.eta || 0), 0);
    const out = {
        chainId: 97,
        checkedAt: new Date().toISOString(),
        blockTimestamp: now,
        blockIso: new Date(now * 1000).toISOString(),
        multisig: dep.addresses.RaceMultiSigV2,
        TIMELOCK: Number(await ms.TIMELOCK()),
        REQUIRED: Number(await ms.REQUIRED()),
        SIGNER_COUNT: Number(await ms.SIGNER_COUNT()),
        operationCount: count,
        allExecutable: ops.length > 0 && ops.every((o) => o.executable || o.executed),
        anyPending: ops.some((o) => !o.executed),
        maxEta,
        maxEtaIso: maxEta ? new Date(maxEta * 1000).toISOString() : null,
        secsUntilMaxEta: Math.max(0, maxEta - now),
        ops,
    };

    const file = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-status-latest.json');
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    console.log(JSON.stringify(out, null, 2));
    console.log('STATUS_FILE', file);
    if (out.allExecutable && out.anyPending) console.log('TIMELOCK_READY');
    else if (!out.anyPending) console.log('ALL_EXECUTED');
    else console.log('TIMELOCK_WAITING', out.maxEtaIso, 'secsLeft', out.secsUntilMaxEta);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

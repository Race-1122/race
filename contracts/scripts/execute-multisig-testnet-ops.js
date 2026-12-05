/**
 * Execute Multisig ops that are past eta on BSC Testnet 97.
 * Optional --only=id1,id2 or --exclude=labelSubstring
 * Loads ONLY .env.testnet.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

function parseList(flag) {
    const arg = process.argv.find((a) => a.startsWith(`--${flag}=`));
    if (!arg) return null;
    return arg
        .slice(flag.length + 3)
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const only = parseList('only');
    const exclude = parseList('exclude') || [];
    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const labels = {};
    for (const file of ['multisig-queue-latest.json', 'multisig-postconfig-queue-latest.json']) {
        const p = path.join(__dirname, '..', 'deployments', 'bscTestnet', file);
        if (!fs.existsSync(p)) continue;
        const j = JSON.parse(fs.readFileSync(p, 'utf8'));
        const rows = j.queued || (j.postconfig && j.postconfig.queued) || [];
        for (const r of rows) labels[String(r.id)] = r.label;
        if (j.postconfig && j.postconfig.queued) {
            for (const r of j.postconfig.queued) labels[String(r.id)] = r.label;
        }
    }

    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        if (!k) throw new Error(`STOP: TESTNET_MULTISIG_SIGNER_${i}_KEY required`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const executor = new ethers.Wallet(keys[0], ethers.provider);
    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const block = await ethers.provider.getBlock('latest');
    const now = Number(block.timestamp);
    const count = Number(await ms.operationCount());

    const executed = [];
    const skipped = [];

    for (let i = 0; i < count; i++) {
        const label = labels[String(i)] || `op_${i}`;
        if (only && !only.includes(String(i)) && !only.includes(label)) {
            skipped.push({ id: i, label, reason: 'not in --only' });
            continue;
        }
        if (exclude.some((x) => label.includes(x) || String(i) === x)) {
            skipped.push({ id: i, label, reason: 'excluded' });
            continue;
        }

        const op = await ms.getOperation(i);
        if (op.executed) {
            skipped.push({ id: i, label, reason: 'already executed' });
            continue;
        }
        const eta = Number(op.eta);
        const conf = Number(op.confirmations);
        if (conf < 3) {
            skipped.push({ id: i, label, reason: `need 3 approvals (have ${conf})` });
            continue;
        }
        if (eta === 0 || now < eta) {
            skipped.push({ id: i, label, reason: `timelock eta=${eta ? new Date(eta * 1000).toISOString() : 0}` });
            continue;
        }

        const tx = await ms.connect(executor).executeOperation(i);
        const rc = await tx.wait();
        executed.push({ id: i, label, tx: tx.hash, gasUsed: rc.gasUsed.toString() });
        console.log('EXECUTED', i, label, tx.hash);
    }

    const out = {
        chainId: 97,
        executedAt: new Date().toISOString(),
        blockTimestamp: now,
        executed,
        skipped,
    };
    const file = path.join(
        __dirname,
        '..',
        'deployments',
        'bscTestnet',
        `multisig-execute-${new Date().toISOString().replace(/[:.]/g, '-')}.json`,
    );
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    fs.writeFileSync(
        path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-execute-latest.json'),
        JSON.stringify(out, null, 2),
    );
    console.log(JSON.stringify({ executed: executed.length, skipped: skipped.length, file }, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

/**
 * Execute Multisig ops in dependency waves. STOP on first failure.
 * Usage:
 *   npx hardhat run scripts/execute-multisig-ordered.js --network bscTestnet -- --wave=A_gateway_core
 *   --wave=B_seed_pair_pancake | D_fee_on_bot | E_pause_ops | F_fee_restore
 * Never executes before eta. Chain 97 / .env.testnet only.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

const WAVES = {
    A_gateway_core: [0, 1, 2, 3, 4, 5, 6],
    B_seed_pair_pancake: [7, 8, 9, 10, 11, 12, 17],
    D_fee_on_bot: [13, 14, 15, 16],
    E_pause_ops: [18, 19, 21], // fullPause then unpause paths handled carefully by emergency script too
    F_fee_restore: [20],
};

function waveArg() {
    const a = process.argv.find((x) => x.startsWith('--wave='));
    if (a) return a.slice('--wave='.length);
    if (process.env.FORCE_WAVE) return process.env.FORCE_WAVE;
    if (process.env.HARDHAT_WAVE) return process.env.HARDHAT_WAVE;
    throw new Error('STOP: --wave= or FORCE_WAVE required');
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const wave = waveArg();
    const ids = WAVES[wave];
    if (!ids) throw new Error(`STOP: unknown wave ${wave}`);

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const decodePath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-decode-latest.json');
    if (!fs.existsSync(decodePath)) throw new Error('STOP: run _decode-multisig-ops.js first');
    const decoded = JSON.parse(fs.readFileSync(decodePath, 'utf8'));
    if (decoded.issues && decoded.issues.length) {
        throw new Error(`STOP: decode issues present — ${decoded.issues.join('; ')}`);
    }

    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        if (!k) throw new Error(`STOP: TESTNET_MULTISIG_SIGNER_${i}_KEY required`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const executor = new ethers.Wallet(keys[0], ethers.provider);
    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);

    const executed = [];
    for (const id of ids) {
        const block = await ethers.provider.getBlock('latest');
        const now = Number(block.timestamp);
        const op = await ms.getOperation(id);
        const label = decoded.ops?.[id]?.label || `op_${id}`;
        if (op.executed) {
            console.log('ALREADY', id, label);
            executed.push({ id, label, status: 'already_executed' });
            continue;
        }
        const eta = Number(op.eta);
        const conf = Number(op.confirmations);
        if (conf < 3) throw new Error(`STOP: op ${id} ${label} approvals=${conf} < 3`);
        if (eta === 0 || now < eta) {
            throw new Error(
                `STOP: op ${id} ${label} before ETA (now=${now} eta=${eta} iso=${new Date(eta * 1000).toISOString()})`,
            );
        }
        try {
            const tx = await ms.connect(executor).executeOperation(id);
            const rc = await tx.wait();
            if (rc.status !== 1) throw new Error(`tx status ${rc.status}`);
            const after = await ms.getOperation(id);
            if (!after.executed) throw new Error('executed flag still false after tx');
            executed.push({ id, label, tx: tx.hash, gasUsed: rc.gasUsed.toString(), status: 'executed' });
            console.log('EXECUTED', id, label, tx.hash);
        } catch (e) {
            const fail = {
                wave,
                id,
                label,
                error: e.shortMessage || e.message,
                at: new Date().toISOString(),
                executedSoFar: executed,
            };
            const failFile = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-execute-FAIL.json');
            fs.writeFileSync(failFile, JSON.stringify(fail, null, 2));
            console.error('STOP_ON_FAIL', JSON.stringify(fail, null, 2));
            throw e;
        }
    }

    const out = {
        chainId: 97,
        wave,
        executedAt: new Date().toISOString(),
        executed,
    };
    const file = path.join(__dirname, '..', 'deployments', 'bscTestnet', `multisig-execute-${wave}-latest.json`);
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    console.log(JSON.stringify({ wave, count: executed.length, file }, null, 2));
    console.log('WAVE_OK', wave);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

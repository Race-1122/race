/**
 * EMERGENCY (immediate Multisig pause on controller) + FULL_PAUSE/unpause (pre-queued).
 * Chain 97 / .env.testnet only.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

function result(name, ok, detail, extra = {}) {
    return { name, ok: !!ok, detail, ...extra, at: new Date().toISOString() };
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const evidence = { chainId: 97, startedAt: new Date().toISOString(), tests: [], txs: [] };

    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const signers = keys.map((k) => new ethers.Wallet(k, ethers.provider));

    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const userKey = envFirst('TESTNET_USER_PRIVATE_KEY', 'TESTNET_DEPLOYER_PRIVATE_KEY');
    const user = new ethers.Wallet(userKey.startsWith('0x') ? userKey : `0x${userKey}`, ethers.provider);

    // EMERGENCY via submitEmergencyPause(controller) — immediate after 3 confirms
    {
        const id = await ms.connect(signers[0]).submitEmergencyPause.staticCall(dep.addresses.RaceSwapController);
        const tx = await ms.connect(signers[0]).submitEmergencyPause(dep.addresses.RaceSwapController);
        await tx.wait();
        evidence.txs.push({ label: '10.submitEmergencyPause', hash: tx.hash, id: id.toString() });
        for (const s of signers.slice(0, 3)) {
            const c = await ms.connect(s).confirmOperation(id);
            await c.wait();
        }
        const ex = await ms.connect(signers[0]).executeOperation(id);
        await ex.wait();
        evidence.txs.push({ label: '10.executeEmergencyPause', hash: ex.hash });
        const mode = await race.tradingMode();
        evidence.tests.push(result('10.EMERGENCY_mode', mode === 1n, mode.toString()));
        evidence.tests.push(result('10.pancake_off_in_emergency', (await controller.pancakeEnabled()) === false, await controller.pancakeEnabled()));

        const pair = await race.officialPair();
        if (pair !== ethers.ZeroAddress && (await race.balanceOf(user.address)) > 0n) {
            try {
                await race.connect(user).transfer(pair, 1n);
                evidence.tests.push(result('10.EMERGENCY_blocks_pair_transfer', false, 'did not revert'));
            } catch (e) {
                evidence.tests.push(result('10.EMERGENCY_blocks_pair_transfer', true, e.shortMessage || e.message));
            }
        }
    }

    // Recover via pre-queued controller_unpause if executable; else note blocker
    // First try execute unpause by label
    {
        const postQ = JSON.parse(
            fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-postconfig-queue-latest.json'), 'utf8'),
        );
        const unpause = (postQ.queued || []).find((q) => q.label === 'controller_unpause');
        const unpause2 = (postQ.queued || []).find((q) => q.label === 'controller_unpause_after_fullPause');
        const fullPause = (postQ.queued || []).find((q) => q.label === 'controller_fullPause');
        const block = await ethers.provider.getBlock('latest');
        const now = Number(block.timestamp);

        async function execIfReady(row, label) {
            if (!row) return false;
            const op = await ms.getOperation(row.id);
            if (op.executed || Number(op.eta) > now || Number(op.confirmations) < 3) {
                evidence.tests.push(result(label, false, `not ready executed=${op.executed} eta=${op.eta}`));
                return false;
            }
            const tx = await ms.connect(signers[0]).executeOperation(row.id);
            await tx.wait();
            evidence.txs.push({ label, hash: tx.hash, id: row.id });
            return true;
        }

        if (await execIfReady(unpause, '10.execute_unpause_after_emergency')) {
            evidence.tests.push(
                result('10.recovered_NORMAL_after_emergency', (await race.tradingMode()) === 0n, (await race.tradingMode()).toString()),
            );
        }

        if (await execIfReady(fullPause, '10.execute_fullPause')) {
            evidence.tests.push(result('10.FULL_PAUSE_mode', (await race.tradingMode()) === 2n, (await race.tradingMode()).toString()));
            try {
                await race.connect(user).transfer(signers[4].address, 1n);
                evidence.tests.push(result('10.FULL_PAUSE_blocks_transfer', false, 'transfer did not revert'));
            } catch (e) {
                evidence.tests.push(result('10.FULL_PAUSE_blocks_transfer', true, e.shortMessage || e.message));
            }
            if (await execIfReady(unpause2, '10.execute_unpause_after_fullPause')) {
                evidence.tests.push(
                    result('10.recovered_after_FULL_PAUSE', (await race.tradingMode()) === 0n, (await race.tradingMode()).toString()),
                );
            }
        }
    }

    evidence.finishedAt = new Date().toISOString();
    evidence.passCount = evidence.tests.filter((t) => t.ok).length;
    evidence.failCount = evidence.tests.filter((t) => !t.ok).length;
    const out = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'emergency-matrix-latest.json');
    fs.writeFileSync(out, JSON.stringify(evidence, null, 2));
    console.log(JSON.stringify({ pass: evidence.passCount, fail: evidence.failCount, out }, null, 2));
    if (evidence.failCount > 0) process.exitCode = 1;
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

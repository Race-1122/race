/**
 * Ordered post-ETA pipeline. STOP on first failure. Chain 97 / .env.testnet only.
 * Never touches Mainnet.
 */
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');

function run(scriptAndArgs, label) {
    console.log('\n===', label, '===');
    const args = ['hardhat', 'run', '--network', 'bscTestnet', scriptAndArgs[0]];
    // hardhat run does not forward --wave well after script; use env
    const env = { ...process.env };
    if (scriptAndArgs[1]) {
        // pass via HH_WAVE for execute-multisig-ordered when needed
        const wave = scriptAndArgs.find((a) => a.startsWith('--wave='));
        if (wave) env.HH_WAVE = wave.slice('--wave='.length);
    }
    // Prefer: node -e wrapper through hardhat by writing wave into argv via env
    const r = spawnSync(
        'npx',
        ['hardhat', 'run', '--network', 'bscTestnet', ...scriptAndArgs.filter((a) => !a.startsWith('--wave='))],
        {
            cwd: path.join(__dirname, '..'),
            encoding: 'utf8',
            shell: true,
            env: {
                ...env,
                HARDHAT_WAVE: (scriptAndArgs.find((a) => a.startsWith('--wave=')) || '').replace('--wave=', '') || env.HARDHAT_WAVE,
            },
        },
    );
    if (r.stdout) process.stdout.write(r.stdout);
    if (r.stderr) process.stderr.write(r.stderr);
    if (r.status !== 0) {
        throw new Error(`STOP: ${label} failed status=${r.status}`);
    }
    return r;
}

function runWave(wave) {
    // Patch: execute-multisig-ordered reads process.argv; hardhat strips unknown.
    // Invoke via node with hardhat runtime environment bootstrap:
    const r = spawnSync(
        'npx',
        ['hardhat', 'run', '--network', 'bscTestnet', 'scripts/execute-multisig-ordered.js'],
        {
            cwd: path.join(__dirname, '..'),
            encoding: 'utf8',
            shell: true,
            env: { ...process.env, FORCE_WAVE: wave },
        },
    );
    // FORCE_WAVE fallback — update execute script to read it
    if (r.stdout) process.stdout.write(r.stdout);
    if (r.stderr) process.stderr.write(r.stderr);
    if (r.status !== 0) throw new Error(`STOP: wave ${wave} failed`);
}

function main() {
    run(['scripts/_decode-multisig-ops.js'], 'precheck-decode');
    const decode = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-decode-latest.json'), 'utf8'),
    );
    if (Number(decode.chainId) !== 97) throw new Error('STOP: chainId != 97');
    if (decode.issues?.length) throw new Error(`STOP: decode issues: ${decode.issues.join('; ')}`);
    if (!decode.anyExecutableNow && decode.secsUntilMaxEta > 0) {
        throw new Error(`STOP: timelock not ready secsLeft=${decode.secsUntilMaxEta}`);
    }

    runWave('A_gateway_core');
    runWave('B_seed_pair_pancake');
    run(['scripts/run-post-timelock-full-matrix.js'], 'C_live_swaps_fee_off');
    runWave('D_fee_on_bot');
    run(['scripts/run-transfer-fee-on-and-bot-tests.js'], 'D_fee_bot_verify');
    run(['scripts/run-emergency-pause-tests.js'], 'E_emergency_fullpause');
    runWave('F_fee_restore');
    run(['scripts/_decode-multisig-ops.js'], 'post-decode-verify');

    console.log('\nPIPELINE_COMPLETE');
}

main();

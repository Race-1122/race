/**
 * Poll until Multisig max pending eta is reached on chain 97.
 * Prints TIMELOCK_READY when executable.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('ethers');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

const RPCS = [
    envFirst('BSC_TESTNET_RPC', 'BSC_TESTNET_RPC_URL') || 'https://bsc-testnet.bnbchain.org',
    'https://bsc-testnet-dataseed.bnbchain.org',
    'https://data-seed-prebsc-1-s1.binance.org:8545',
];

const MS_ABI = [
    'function operationCount() view returns (uint256)',
    'function getOperation(uint256) view returns (uint8,address,uint256,bytes,address,address,bytes32,address,bytes32,uint256,bool,uint256,uint64)',
    'function TIMELOCK() view returns (uint256)',
    'function REQUIRED() view returns (uint256)',
];

async function provider() {
    for (const url of RPCS) {
        try {
            const p = new ethers.JsonRpcProvider(url);
            const net = await p.getNetwork();
            if (Number(net.chainId) === 97) return p;
        } catch (_) {
            /* try next */
        }
    }
    throw new Error('No working chain-97 RPC');
}

async function status() {
    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const p = await provider();
    const ms = new ethers.Contract(dep.addresses.RaceMultiSigV2, MS_ABI, p);
    const block = await p.getBlock('latest');
    const now = Number(block.timestamp);
    const count = Number(await ms.operationCount());
    let maxEta = 0;
    let pending = 0;
    let ready = 0;
    let executed = 0;
    for (let i = 0; i < count; i++) {
        const op = await ms.getOperation(i);
        const done = op[10];
        const conf = Number(op[11]);
        const eta = Number(op[12]);
        if (done) {
            executed += 1;
            continue;
        }
        pending += 1;
        if (eta > maxEta) maxEta = eta;
        if (eta > 0 && now >= eta && conf >= 3) ready += 1;
    }
    return { now, nowIso: new Date(now * 1000).toISOString(), count, pending, ready, executed, maxEta, maxEtaIso: maxEta ? new Date(maxEta * 1000).toISOString() : null, secsLeft: Math.max(0, maxEta - now) };
}

async function main() {
    const pollMs = Number(process.env.MULTI_SIG_POLL_MS || 60000);
    console.log('Waiting Multisig ETA on chain 97; poll', pollMs, 'ms');
    for (;;) {
        const s = await status();
        console.log(JSON.stringify({ ...s, at: new Date().toISOString() }));
        if (s.pending === 0) {
            console.log('ALL_EXECUTED');
            return;
        }
        if (s.ready > 0 && s.secsLeft === 0) {
            // Prefer waiting until ALL pending with eta are ready
            if (s.ready === s.pending || s.secsLeft === 0) {
                // if maxEta passed, all with eta should be ready
                if (s.now >= s.maxEta) {
                    console.log('TIMELOCK_READY');
                    return;
                }
            }
        }
        if (s.now >= s.maxEta && s.pending > 0) {
            console.log('TIMELOCK_READY');
            return;
        }
        const sleep = Math.min(pollMs, Math.max(5000, s.secsLeft > 120 ? 60000 : 10000));
        await new Promise((r) => setTimeout(r, sleep));
    }
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

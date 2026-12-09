/**
 * Poll BSC Testnet until deployer has tBNB. Never deploys. Never prints keys.
 * Exit 0 when funded; exit 2 on timeout; exit 1 on error.
 */
const https = require('https');
const fs = require('fs');
const path = require('path');
const { parseEnvFile } = require('./lib/loadContractsEnv');

const env = parseEnvFile(path.join(__dirname, '..', '.env.testnet'));
const addr = process.argv[2] || (() => {
    const { Wallet } = require('ethers');
    const pk = (env.TESTNET_DEPLOYER_PRIVATE_KEY || '').trim();
    if (!pk) throw new Error('no deployer key in .env.testnet');
    return new Wallet(pk.startsWith('0x') ? pk : `0x${pk}`).address;
})();

const RPCS = [
    env.BSC_TESTNET_RPC || 'https://bsc-testnet.bnbchain.org',
    'https://bsc-testnet-dataseed.bnbchain.org',
    env.BSC_TESTNET_RPC_FALLBACK_2 || 'https://data-seed-prebsc-2-s1.binance.org:8545',
].filter(Boolean);

const MIN_WEI = BigInt(process.env.MIN_TBBNB_WEI || String(5n * 10n ** 16n)); // 0.05 tBNB
const INTERVAL_MS = Number(process.env.FUND_POLL_MS || 45000);
const MAX_MS = Number(process.env.FUND_WAIT_MS || 45 * 60 * 1000); // 45 min
const OUT = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'funding-status.json');

function post(rpc, body) {
    return new Promise((resolve, reject) => {
        const u = new URL(rpc);
        const d = JSON.stringify(body);
        const req = https.request(
            {
                hostname: u.hostname,
                path: (u.pathname || '/') + (u.search || ''),
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(d) },
                timeout: 12000,
            },
            (res) => {
                let b = '';
                res.on('data', (c) => (b += c));
                res.on('end', () => {
                    try {
                        resolve(JSON.parse(b));
                    } catch (e) {
                        reject(e);
                    }
                });
            },
        );
        req.on('error', reject);
        req.on('timeout', () => {
            req.destroy();
            reject(new Error('timeout'));
        });
        req.write(d);
        req.end();
    });
}

async function probe(rpc) {
    const c = await post(rpc, { jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] });
    const b = await post(rpc, { jsonrpc: '2.0', id: 2, method: 'eth_getBalance', params: [addr, 'latest'] });
    const n = await post(rpc, {
        jsonrpc: '2.0',
        id: 3,
        method: 'eth_getTransactionCount',
        params: [addr, 'latest'],
    });
    return {
        rpc,
        chainId: parseInt(c.result, 16),
        balWei: BigInt(b.result).toString(),
        balTBNB: Number(BigInt(b.result)) / 1e18,
        nonce: parseInt(n.result, 16),
    };
}

function sleep(ms) {
    return new Promise((r) => setTimeout(r, ms));
}

(async () => {
    const started = Date.now();
    fs.mkdirSync(path.dirname(OUT), { recursive: true });
    console.log(
        JSON.stringify({
            phase: 'WAITING_FOR_FUNDING',
            address: addr,
            minTBNB: Number(MIN_WEI) / 1e18,
            intervalSec: INTERVAL_MS / 1000,
            maxWaitMin: MAX_MS / 60000,
            note: 'No deploy while balance below minimum',
        }),
    );

    while (Date.now() - started < MAX_MS) {
        const rows = [];
        for (const rpc of RPCS.slice(0, 3)) {
            try {
                const row = await probe(rpc);
                rows.push(row);
            } catch (e) {
                rows.push({ rpc, error: String(e.message || e) });
            }
        }
        const ok97 = rows.filter((r) => r.chainId === 97 && r.balWei !== undefined);
        const funded = ok97.filter((r) => BigInt(r.balWei) >= MIN_WEI);
        const status = {
            checkedAt: new Date().toISOString(),
            address: addr,
            probes: rows,
            independentFundedRpcs: funded.length,
            ready: funded.length >= 2,
        };
        fs.writeFileSync(OUT, JSON.stringify(status, null, 2));
        console.log(
            JSON.stringify({
                checkedAt: status.checkedAt,
                ready: status.ready,
                balances: ok97.map((r) => ({ rpc: r.rpc, balTBNB: r.balTBNB, chainId: r.chainId })),
            }),
        );
        if (status.ready) {
            console.log('FUNDING_CONFIRMED');
            process.exit(0);
        }
        await sleep(INTERVAL_MS);
    }
    console.log('FUNDING_WAIT_TIMEOUT');
    process.exit(2);
})().catch((e) => {
    console.error(String(e.message || e));
    process.exit(1);
});

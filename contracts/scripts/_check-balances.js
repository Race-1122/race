const https = require('https');
const addr = process.argv[2] || '0x275790B84dF9027C57c08249ac3d677b9B3d361a';
const rpcs = [
    'https://bsc-testnet.bnbchain.org',
    'https://data-seed-prebsc-1-s1.binance.org:8545',
    'https://data-seed-prebsc-2-s1.binance.org:8545',
    'https://bsc-testnet-dataseed.bnbchain.org',
];

function post(rpc, body) {
    return new Promise((resolve, reject) => {
        const u = new URL(rpc);
        const d = JSON.stringify(body);
        const req = https.request(
            {
                hostname: u.hostname,
                port: u.port || 443,
                path: (u.pathname || '/') + (u.search || ''),
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(d) },
                timeout: 25000,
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

(async () => {
    for (const rpc of rpcs) {
        try {
            const c = await post(rpc, { jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] });
            const b = await post(rpc, { jsonrpc: '2.0', id: 2, method: 'eth_getBalance', params: [addr, 'latest'] });
            const n = await post(rpc, { jsonrpc: '2.0', id: 3, method: 'eth_blockNumber', params: [] });
            console.log(
                JSON.stringify({
                    rpc,
                    chainId: parseInt(c.result, 16),
                    block: parseInt(n.result, 16),
                    balWei: BigInt(b.result).toString(),
                    balTBNB: Number(BigInt(b.result)) / 1e18,
                }),
            );
        } catch (e) {
            console.log(JSON.stringify({ rpc, error: String(e.message || e) }));
        }
    }
})();

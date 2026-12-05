const https = require('https');
const addr = process.argv[2] || '0x275790B84dF9027C57c08249ac3d677b9B3d361a';

function post(rpc, body) {
    return new Promise((resolve, reject) => {
        const u = new URL(rpc);
        const d = JSON.stringify(body);
        const req = https.request(
            {
                hostname: u.hostname,
                path: u.pathname || '/',
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(d) },
                timeout: 20000,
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
        req.write(d);
        req.end();
    });
}

(async () => {
    const testRpc = 'https://bsc-testnet.bnbchain.org';
    const mainRpc = 'https://bsc-dataseed.binance.org';
    const tChain = await post(testRpc, { jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] });
    const tBal = await post(testRpc, { jsonrpc: '2.0', id: 2, method: 'eth_getBalance', params: [addr, 'latest'] });
    const tNonce = await post(testRpc, {
        jsonrpc: '2.0',
        id: 3,
        method: 'eth_getTransactionCount',
        params: [addr, 'latest'],
    });
    const mChain = await post(mainRpc, { jsonrpc: '2.0', id: 4, method: 'eth_chainId', params: [] });
    const mBal = await post(mainRpc, { jsonrpc: '2.0', id: 5, method: 'eth_getBalance', params: [addr, 'latest'] });
    console.log(
        JSON.stringify(
            {
                address: addr,
                testnet: {
                    chainId: parseInt(tChain.result, 16),
                    balTBNB: Number(BigInt(tBal.result)) / 1e18,
                    nonce: parseInt(tNonce.result, 16),
                },
                mainnetReadOnly: {
                    chainId: parseInt(mChain.result, 16),
                    balBNB: Number(BigInt(mBal.result)) / 1e18,
                },
            },
            null,
            2,
        ),
    );
})().catch((e) => {
    console.error(String(e.message || e));
    process.exit(1);
});

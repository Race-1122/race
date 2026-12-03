const fs = require('fs');
const path = require('path');
const { ethers } = require('ethers');

const envPath = path.join(__dirname, '..', '.env');
const text = fs.readFileSync(envPath, 'utf8');
const env = {};
for (const line of text.split(/\r?\n/)) {
    if (!line || line.startsWith('#') || !line.includes('=')) continue;
    const i = line.indexOf('=');
    env[line.slice(0, i).trim()] = line.slice(i + 1).trim();
}
const pk = env.DEPLOYER_PRIVATE_KEY;
if (!pk) {
    console.error('STOP: no key');
    process.exit(1);
}
const wallet = new ethers.Wallet(pk);
const provider = new ethers.JsonRpcProvider('https://bsc-dataseed.binance.org');

(async () => {
    const net = await provider.getNetwork();
    const bal = await provider.getBalance(wallet.address);
    const code = await provider.getCode('0xd656Aba082159dC68E15F6Dabc07A8184edc4A39');
    console.log(
        JSON.stringify(
            {
                chainId: Number(net.chainId),
                deployer: wallet.address,
                bnb: ethers.formatEther(bal),
                multisigV3CodeLen: code.length,
            },
            null,
            2,
        ),
    );
})().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

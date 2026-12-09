/**
 * Preflight for Testnet deploy — prints PUBLIC info only (no private keys).
 * Loads ONLY contracts/.env.testnet.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst, looksLikePlaceholderKey } = require('./lib/loadContractsEnv');

const loaded = loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    const chainId = Number(net.chainId);
    if (chainId !== 97) throw new Error(`STOP: chainId ${chainId} != 97`);

    const rpc = envFirst('BSC_TESTNET_RPC');
    const probe = await fetch(rpc, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] }),
    }).then((r) => r.json());
    const probed = parseInt(probe.result, 16);
    if (probed !== 97) throw new Error(`STOP: RPC chainId ${probed} != 97`);

    // Refuse production pollution
    if (process.env.CONFIRM_MAINNET_DEPLOYMENT) throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT set');
    if (String(process.env.DEPLOY_ENV).toLowerCase() !== 'testnet') throw new Error('STOP: DEPLOY_ENV');
    if (fs.existsSync(path.join(__dirname, '..', '.env'))) {
        // file may exist but must not be loaded — loadTestnetEnvOnly already forces testnet file
    }

    const pk = envFirst('TESTNET_DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) throw new Error('STOP: bad TESTNET_DEPLOYER_PRIVATE_KEY');

    const [deployer] = await ethers.getSigners();
    const bal = await ethers.provider.getBalance(deployer.address);
    const voters = [];
    for (let i = 1; i <= 5; i++) {
        const a = envFirst(`TESTNET_MULTISIG_SIGNER_${i}`);
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        if (!a || !k) throw new Error(`STOP: missing Multisig signer ${i}`);
        const w = new ethers.Wallet(k.startsWith('0x') ? k : `0x${k}`);
        if (w.address.toLowerCase() !== ethers.getAddress(a).toLowerCase()) {
            throw new Error(`STOP: Multisig signer ${i} key/address mismatch`);
        }
        voters.push(ethers.getAddress(a));
    }
    const uniq = new Set(voters.map((v) => v.toLowerCase()));
    if (uniq.size !== 5) throw new Error('STOP: Multisig signers not unique');

    const minWei = ethers.parseEther('0.05'); // conservative floor for full stack
    const out = {
        envFile: loaded,
        chainId,
        rpcProbed: probed,
        deployer: deployer.address,
        balanceWei: bal.toString(),
        balanceTBNB: ethers.formatEther(bal),
        sufficient: bal >= minWei,
        minRequiredTBNB: '0.05',
        multisigSigners: voters,
        feeRecipient: envFirst('TESTNET_FEE_RECIPIENT'),
        authSigner: envFirst('TESTNET_SWAP_AUTH_SIGNER'),
        confirmTestnet: envFirst('CONFIRM_TESTNET_DEPLOYMENT'),
        confirmMainnetPresent: process.env.CONFIRM_MAINNET_DEPLOYMENT !== undefined,
        router: envFirst('TESTNET_PANCAKE_ROUTER'),
    };
    console.log(JSON.stringify(out, null, 2));
    if (!out.sufficient) throw new Error(`STOP: balance ${out.balanceTBNB} tBNB < ${out.minRequiredTBNB}`);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

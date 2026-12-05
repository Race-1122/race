/** Fund Multisig signers + pool/user with tiny tBNB from deployer. Testnet only. */
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: not 97');
    const [deployer] = await ethers.getSigners();
    const recipients = [];
    for (let i = 1; i <= 5; i++) recipients.push(envFirst(`TESTNET_MULTISIG_SIGNER_${i}`));
    recipients.push(envFirst('INCOME_VAULT_LIQUIDITY_POOL'));
    recipients.push(envFirst('TESTNET_FEE_RECIPIENT'));
    const amount = ethers.parseEther('0.008');
    const txs = [];
    for (const to of recipients.filter(Boolean)) {
        const bal = await ethers.provider.getBalance(to);
        if (bal >= ethers.parseEther('0.005')) {
            console.log('skip funded', to);
            continue;
        }
        const tx = await deployer.sendTransaction({ to, value: amount });
        await tx.wait();
        txs.push({ to, hash: tx.hash });
        console.log('funded', to, tx.hash);
    }
    console.log(JSON.stringify({ deployer: deployer.address, txs }, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

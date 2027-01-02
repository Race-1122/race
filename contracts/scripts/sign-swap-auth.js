/**
 * Off-chain EIP-712 signer for RaceSwapController.SwapAuthorization.
 * Env: RACE_SWAP_AUTH_PRIVATE_KEY, CONTROLLER, CHAIN_ID, USER, ROUTE, SIDE, AMOUNT, MIN_OUT, NONCE, DEADLINE, AUTH_EPOCH
 * Prints JSON { signature, digest, signer }.
 */
const { Wallet, TypedDataEncoder } = require('ethers');

async function main() {
    const key = process.env.RACE_SWAP_AUTH_PRIVATE_KEY || '';
    if (!/^0x[0-9a-fA-F]{64}$/.test(key)) {
        throw new Error('RACE_SWAP_AUTH_PRIVATE_KEY missing or invalid');
    }
    const wallet = new Wallet(key);
    const domain = {
        name: 'RaceSwapController',
        version: '1',
        chainId: Number(process.env.CHAIN_ID || '56'),
        verifyingContract: process.env.CONTROLLER,
    };
    const types = {
        SwapAuthorization: [
            { name: 'user', type: 'address' },
            { name: 'route', type: 'uint8' },
            { name: 'side', type: 'uint8' },
            { name: 'amount', type: 'uint256' },
            { name: 'minOut', type: 'uint256' },
            { name: 'nonce', type: 'uint256' },
            { name: 'deadline', type: 'uint256' },
            { name: 'authEpoch', type: 'uint256' },
        ],
    };
    const value = {
        user: process.env.USER,
        route: Number(process.env.ROUTE),
        side: Number(process.env.SIDE),
        amount: process.env.AMOUNT,
        minOut: process.env.MIN_OUT,
        nonce: process.env.NONCE,
        deadline: process.env.DEADLINE,
        authEpoch: process.env.AUTH_EPOCH || '0',
    };
    const signature = await wallet.signTypedData(domain, types, value);
    const digest = TypedDataEncoder.hash(domain, types, value);
    process.stdout.write(JSON.stringify({ signature, digest, signer: wallet.address.toLowerCase() }));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

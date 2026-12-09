/**
 * Deploy RaceSwapController + RaceInternalSwap stack on BNB Smart Chain TESTNET only (chainId 97).
 *
 * SAFETY:
 * - Refuses mainnet / chainId 56
 * - Refuses when DEPLOY_ENV=mainnet or CONFIRM_MAINNET_DEPLOYMENT=YES
 * - Requires CONFIRM_TESTNET_DEPLOYMENT=YES
 * - Prefers TESTNET_DEPLOYER_PRIVATE_KEY over production DEPLOYER_PRIVATE_KEY
 * - Never configures RaceSwapGatewayDirect as tradeGateway
 * - Starts with pancakeEnabled path unset (officialPair not set on controller) so Internal-only
 *
 * Usage (from contracts/):
 *   1) Copy .env.testnet.example → .env.testnet and fill TESTNET-only secrets
 *   2) npx hardhat run scripts/deploy-swap-stack-testnet.js --network bscTestnet
 *
 * Loads ONLY contracts/.env.testnet — never contracts/.env / production keys.
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const {
    loadTestnetEnvOnly,
    looksLikePlaceholderKey,
    envFirst,
} = require('./lib/loadContractsEnv');

const loadedTestnetEnvPath = loadTestnetEnvOnly();

function assertTestnetOnly(chainId) {
    if (Number(chainId) !== 97) {
        throw new Error(`STOP: chainId must be 97 (got ${chainId}). Mainnet forbidden.`);
    }
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'testnet') {
        throw new Error('STOP: DEPLOY_ENV must be testnet in .env.testnet');
    }
    if (process.env.CONFIRM_MAINNET_DEPLOYMENT !== undefined && String(process.env.CONFIRM_MAINNET_DEPLOYMENT).length) {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT must not be set for testnet deploy.');
    }
    if (String(process.env.EXPECTED_CHAIN_ID || '') !== '97') {
        throw new Error('STOP: EXPECTED_CHAIN_ID must be 97 in .env.testnet');
    }
    if (String(process.env.CONFIRM_TESTNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: Set CONFIRM_TESTNET_DEPLOYMENT=YES in .env.testnet');
    }
}

async function main() {
    console.log('Loaded testnet env:', loadedTestnetEnvPath);

    const net = await ethers.provider.getNetwork();
    const chainId = Number(net.chainId);
    assertTestnetOnly(chainId);

    // Independent eth_chainId check on configured RPC (defense in depth).
    const rpcUrl = envFirst('BSC_TESTNET_RPC', 'BSC_TESTNET_RPC_URL');
    if (!rpcUrl) throw new Error('STOP: BSC_TESTNET_RPC missing in .env.testnet');
    const rpcProbe = await fetch(rpcUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] }),
    }).then((r) => r.json());
    const probed = parseInt(rpcProbe.result, 16);
    if (probed !== 97) {
        throw new Error(`STOP: RPC eth_chainId is ${probed}, expected 97`);
    }
    console.log('RPC chainId probe: 97 OK —', rpcUrl);

    const testnetKey = envFirst('TESTNET_DEPLOYER_PRIVATE_KEY');
    if (!testnetKey || looksLikePlaceholderKey(testnetKey)) {
        throw new Error('STOP: TESTNET_DEPLOYER_PRIVATE_KEY missing/invalid in .env.testnet (production keys forbidden).');
    }
    // Explicitly refuse using production DEPLOYER_PRIVATE_KEY even if present in shell.
    if (envFirst('DEPLOYER_PRIVATE_KEY') && !envFirst('TESTNET_DEPLOYER_PRIVATE_KEY')) {
        throw new Error('STOP: production DEPLOYER_PRIVATE_KEY cannot replace TESTNET_DEPLOYER_PRIVATE_KEY');
    }

    const signers = await ethers.getSigners();
    if (!signers.length) {
        throw new Error(
            'STOP: Hardhat has no bscTestnet accounts. Ensure .env.testnet has TESTNET_DEPLOYER_PRIVATE_KEY and restart the command.',
        );
    }
    const deployer = signers[0];
    console.log('Network:', network.name, 'chainId:', chainId);
    console.log('Deployer:', deployer.address);

    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Deployer tBNB:', ethers.formatEther(bal));
    if (bal === 0n) throw new Error('STOP: Deployer has 0 tBNB — fund testnet wallet first');

    // Prefer explicit Multisig voters from env; else derive 5 Hardhat-style is wrong on testnet.
    // For live testnet we deploy a fresh RaceMultiSigV2 with MULTISIG_SIGNER_1..5 or generate from deployer+warning.
    let voters = [];
    for (let i = 1; i <= 5; i++) {
        const v = envFirst(`TESTNET_MULTISIG_SIGNER_${i}`, `MULTISIG_SIGNER_${i}`);
        if (v) voters.push(ethers.getAddress(v));
    }
    if (voters.length !== 5) {
        throw new Error(
            'STOP: Set TESTNET_MULTISIG_SIGNER_1..5 (recommended) or MULTISIG_SIGNER_1..5 for a fresh 3-of-5 Multisig.',
        );
    }

    const feeRecipient = ethers.getAddress(
        envFirst('TESTNET_FEE_RECIPIENT', 'SWAP_FEE_RECIPIENT') || deployer.address,
    );
    const authSigner = ethers.getAddress(
        envFirst('TESTNET_SWAP_AUTH_SIGNER', 'SWAP_AUTH_SIGNER') || deployer.address,
    );

    const usdtAddr = envFirst('TESTNET_USDT_ADDRESS', 'USDT');
    let usdt;
    if (usdtAddr) {
        usdt = await ethers.getContractAt('MockERC20', ethers.getAddress(usdtAddr));
        console.log('Using existing test USDT:', usdtAddr);
    } else {
        const Mock = await ethers.getContractFactory('MockERC20');
        usdt = await Mock.deploy('Testnet USDT', 'USDT', 18);
        await usdt.waitForDeployment();
        console.log('Deployed MockERC20 USDT:', await usdt.getAddress());
    }

    const routerAddr = envFirst('TESTNET_PANCAKE_ROUTER', 'PANCAKE_ROUTER_ADDRESS', 'PANCAKE_ROUTER');
    if (!routerAddr) {
        throw new Error('STOP: Set TESTNET_PANCAKE_ROUTER (Pancake testnet router). Pair remains unset initially.');
    }

    console.log('Deploying RaceMultiSigV2...');
    const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters);
    await ms.waitForDeployment();
    const msAddr = await ms.getAddress();
    console.log('RaceMultiSigV2:', msAddr);

    console.log('Deploying RaceCoin...');
    const race = await (await ethers.getContractFactory('RaceCoin')).deploy(msAddr);
    await race.waitForDeployment();
    const raceAddr = await race.getAddress();
    console.log('RaceCoin:', raceAddr);

    const price = ethers.parseEther(envFirst('TESTNET_INTERNAL_PRICE', '1') || '1');
    console.log('Deploying RaceInternalSwap...');
    const internal = await (
        await ethers.getContractFactory('RaceInternalSwap')
    ).deploy(deployer.address, msAddr, raceAddr, await usdt.getAddress(), price);
    await internal.waitForDeployment();
    const internalAddr = await internal.getAddress();
    console.log('RaceInternalSwap:', internalAddr);

    console.log('Deploying RaceSwapController...');
    const controller = await (
        await ethers.getContractFactory('RaceSwapController')
    ).deploy(
        msAddr,
        raceAddr,
        await usdt.getAddress(),
        internalAddr,
        ethers.getAddress(routerAddr),
        feeRecipient,
        authSigner,
    );
    await controller.waitForDeployment();
    const controllerAddr = await controller.getAddress();
    console.log('RaceSwapController:', controllerAddr);
    console.log('NOTE: Controller officialPair left unset → Pancake path disabled until Multisig sets it.');
    console.log('NOTE: Multisig must setTradeGateway(controller), setTradingController, setExecutor via 3-of-5 + 48h.');

    const out = {
        network: 'bscTestnet',
        chainId: 97,
        deployedAt: new Date().toISOString(),
        deployer: deployer.address,
        multisig: msAddr,
        multisigSigners: voters,
        raceCoinNext: raceAddr,
        usdt: await usdt.getAddress(),
        internalSwap: internalAddr,
        swapController: controllerAddr,
        pancakeRouter: ethers.getAddress(routerAddr),
        feeRecipient,
        authSigner,
        pancakeOfficialPairOnController: null,
        tradeGateway: 'PENDING_MULTISIG_setTradeGateway',
        note: 'TESTNET ONLY — RaceSwapGatewayDirect must NOT be set as tradeGateway',
    };

    const dir = path.join(__dirname, '..', 'deployments', 'bscTestnet');
    fs.mkdirSync(dir, { recursive: true });
    const file = path.join(dir, 'swap-stack-deployment.json');
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    console.log('Wrote', file);
    console.log(JSON.stringify(out, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

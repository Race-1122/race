/**
 * PRODUCTION PACKAGE — RaceSwapController + RaceInternalSwap on BNB Smart Chain MAINNET (56).
 *
 * SAFETY (hard abort unless operator explicitly confirms):
 * - Loads ONLY contracts/.env.mainnet (never contracts/.env, never .env.testnet keys)
 * - Requires CONFIRM_MAINNET_DEPLOYMENT=YES set manually in .env.mainnet
 * - Requires eth_chainId === 56 before any tx
 * - Does NOT set CONFIRM_MAINNET_DEPLOYMENT automatically
 * - Does NOT configure RaceSwapGatewayDirect as tradeGateway
 * - Prefers existing MAINNET_MULTISIG + MAINNET_RACE_TOKEN (no silent new token)
 * - Prints Multisig wiring calldata; does not auto-execute Multisig timelock ops
 *
 * Usage (operator only, after explicit approval):
 *   cd contracts
 *   # fill .env.mainnet from .env.mainnet.example, then manually set CONFIRM_MAINNET_DEPLOYMENT=YES
 *   npx hardhat run scripts/deploy-swap-stack-mainnet.js --network bsc
 *
 * THIS FILE MUST NOT BE RUN BY THE AGENT WITHOUT USER APPROVAL.
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { parseEnvFile, looksLikePlaceholderKey, envFirst } = require('./lib/loadContractsEnv');

const MAINNET_ENV_PATH = path.join(__dirname, '..', '.env.mainnet');

function loadMainnetEnvOnly() {
    if (!fs.existsSync(MAINNET_ENV_PATH)) {
        throw new Error(
            'STOP: contracts/.env.mainnet missing. Copy .env.mainnet.example → .env.mainnet and fill MAINNET-only values.',
        );
    }
    const parsed = parseEnvFile(MAINNET_ENV_PATH);
    for (const [k, v] of Object.entries(parsed)) {
        process.env[k] = v;
    }
    // Never inherit testnet confirmation / keys semantics
    delete process.env.CONFIRM_TESTNET_DEPLOYMENT;
    delete process.env.TESTNET_DEPLOYER_PRIVATE_KEY;
}

function assertMainnetOnly(chainId) {
    if (Number(chainId) !== 56) {
        throw new Error(`STOP: chainId must be 56 (got ${chainId}). Testnet/other forbidden.`);
    }
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'mainnet') {
        throw new Error('STOP: DEPLOY_ENV must be mainnet in .env.mainnet');
    }
    if (String(process.env.EXPECTED_CHAIN_ID || '') !== '56') {
        throw new Error('STOP: EXPECTED_CHAIN_ID must be 56');
    }
    if (String(process.env.CONFIRM_MAINNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error(
            'STOP: CONFIRM_MAINNET_DEPLOYMENT is not YES. Operator must set it manually in .env.mainnet. Agent must not set it.',
        );
    }
    if (String(process.env.CONFIRM_TESTNET_DEPLOYMENT || '').toUpperCase() === 'YES') {
        throw new Error('STOP: CONFIRM_TESTNET_DEPLOYMENT must not be YES during mainnet deploy');
    }
}

async function probeChainId(rpcUrl) {
    const res = await fetch(rpcUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] }),
    });
    const json = await res.json();
    return parseInt(json.result, 16);
}

function requireAddr(label, value) {
    if (!value || !ethers.isAddress(value)) {
        throw new Error(`STOP: ${label} missing/invalid`);
    }
    return ethers.getAddress(value);
}

async function main() {
    loadMainnetEnvOnly();
    console.log('Loaded mainnet env file:', MAINNET_ENV_PATH);

    const rpcUrl = envFirst('BSC_MAINNET_RPC', 'BSC_RPC_URL');
    if (!rpcUrl) throw new Error('STOP: BSC_MAINNET_RPC missing');
    if (/testnet|chapel|97/i.test(rpcUrl)) {
        throw new Error('STOP: RPC URL looks like testnet');
    }

    const probed = await probeChainId(rpcUrl);
    if (probed !== 56) throw new Error(`STOP: RPC eth_chainId=${probed}, expected 56`);
    console.log('RPC chainId probe: 56 OK');

    const net = await ethers.provider.getNetwork();
    const chainId = Number(net.chainId);
    assertMainnetOnly(chainId);

    const pk = envFirst('MAINNET_DEPLOYER_PRIVATE_KEY');
    if (!pk || looksLikePlaceholderKey(pk)) {
        throw new Error('STOP: MAINNET_DEPLOYER_PRIVATE_KEY missing/invalid in .env.mainnet');
    }

    const signers = await ethers.getSigners();
    if (!signers.length) {
        throw new Error(
            'STOP: No Hardhat accounts for network bsc. Configure MAINNET_DEPLOYER_PRIVATE_KEY via hardhat mainnet accounts loader or pass through HH.',
        );
    }
    const deployer = signers[0];
    console.log('Network:', network.name, 'chainId:', chainId);
    console.log('Deployer:', deployer.address);
    // Do not log key material.

    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Deployer BNB:', ethers.formatEther(bal));
    if (bal === 0n) throw new Error('STOP: Deployer has 0 BNB');

    const multisig = requireAddr('MAINNET_MULTISIG', envFirst('MAINNET_MULTISIG'));
    const raceAddr = requireAddr('MAINNET_RACE_TOKEN', envFirst('MAINNET_RACE_TOKEN'));
    const usdt = requireAddr('MAINNET_USDT', envFirst('MAINNET_USDT', 'USDT'));
    const router = requireAddr('MAINNET_PANCAKE_ROUTER', envFirst('MAINNET_PANCAKE_ROUTER', 'PANCAKE_ROUTER'));
    const feeRecipient = requireAddr('MAINNET_FEE_RECIPIENT', envFirst('MAINNET_FEE_RECIPIENT'));
    const authSigner = requireAddr('MAINNET_SWAP_AUTH_SIGNER', envFirst('MAINNET_SWAP_AUTH_SIGNER'));

    if (String(process.env.ALLOW_NEW_RACE_TOKEN || 'NO').toUpperCase() === 'YES') {
        throw new Error(
            'STOP: ALLOW_NEW_RACE_TOKEN=YES is not supported by this script. Deploy Controller against existing RaceCoin only.',
        );
    }

    // Compatibility probes (must exist on live RaceCoinNext-class token)
    const race = await ethers.getContractAt(
        [
            'function multisig() view returns (address)',
            'function MAX_SUPPLY() view returns (uint256)',
            'function INITIAL_MINT() view returns (uint256)',
            'function tradeGateway() view returns (address)',
            'function setTradeGateway(address)',
            'function setTradingController(address)',
            'function tradingMode() view returns (uint8)',
            'function officialPair() view returns (address)',
        ],
        raceAddr,
    );

    const onchainMs = await race.multisig();
    if (ethers.getAddress(onchainMs) !== multisig) {
        throw new Error(`STOP: token.multisig()=${onchainMs} != MAINNET_MULTISIG=${multisig}`);
    }
    const maxSupply = await race.MAX_SUPPLY();
    if (maxSupply !== ethers.parseEther('150000000')) {
        throw new Error(`STOP: unexpected MAX_SUPPLY ${maxSupply}`);
    }
    // tradeGateway / tradingMode presence = ABI probe via call
    await race.tradeGateway();
    await race.tradingMode();
    console.log('Race token ABI probes OK (multisig, MAX_SUPPLY, tradeGateway, tradingMode)');

    const price = ethers.parseEther(envFirst('MAINNET_INTERNAL_PRICE', '1') || '1');

    let internalAddr = envFirst('MAINNET_INTERNAL_SWAP');
    let internal;
    if (internalAddr) {
        internalAddr = requireAddr('MAINNET_INTERNAL_SWAP', internalAddr);
        internal = await ethers.getContractAt('RaceInternalSwap', internalAddr);
        console.log('Using existing RaceInternalSwap:', internalAddr);
    } else {
        console.log('Deploying RaceInternalSwap...');
        const factory = await ethers.getContractFactory('RaceInternalSwap');
        internal = await factory.deploy(deployer.address, multisig, raceAddr, usdt, price);
        await internal.waitForDeployment();
        internalAddr = await internal.getAddress();
        console.log('RaceInternalSwap:', internalAddr);
        console.log('InternalSwap deploy tx:', internal.deploymentTransaction()?.hash || '(unknown)');
    }

    console.log('Deploying RaceSwapController...');
    const ctlFactory = await ethers.getContractFactory('RaceSwapController');
    const controller = await ctlFactory.deploy(
        multisig,
        raceAddr,
        usdt,
        internalAddr,
        router,
        feeRecipient,
        authSigner,
    );
    await controller.waitForDeployment();
    const controllerAddr = await controller.getAddress();
    const ctlTx = controller.deploymentTransaction()?.hash || '(unknown)';
    console.log('RaceSwapController:', controllerAddr);
    console.log('Controller deploy tx:', ctlTx);

    // Encode Multisig wiring (operator executes via Multisig UI / submitTimelockedTransaction)
    const raceIface = new ethers.Interface([
        'function setTradingController(address)',
        'function setTradeGateway(address)',
        'function setQuoteToken(address)',
        'function setOfficialPair(address,address)',
    ]);
    const internalIface = new ethers.Interface(['function setExecutor(address)', 'function setFeeRecipient(address)']);
    const wiring = {
        setTradingController: raceIface.encodeFunctionData('setTradingController', [controllerAddr]),
        setTradeGateway: raceIface.encodeFunctionData('setTradeGateway', [controllerAddr]),
        setExecutor: internalIface.encodeFunctionData('setExecutor', [controllerAddr]),
        setInternalFeeRecipient: internalIface.encodeFunctionData('setFeeRecipient', [feeRecipient]),
        warning: 'Never setTradeGateway(RaceSwapGatewayDirect). Pancake officialPair on Controller remains unset until listing readiness.',
    };

    const out = {
        network: 'bsc',
        chainId: 56,
        deployedAt: new Date().toISOString(),
        deployer: deployer.address,
        multisig,
        raceToken: raceAddr,
        usdt,
        pancakeRouter: router,
        internalSwap: internalAddr,
        swapController: controllerAddr,
        feeRecipient,
        authSigner,
        controllerDeployTx: ctlTx,
        multisigWiringCalldata: wiring,
        tradeGateway: 'PENDING_MULTISIG_setTradeGateway(controller)',
        note: 'MAINNET — post-deploy: run scripts/verify-swap-stack-mainnet.js after Multisig wiring',
    };

    const dir = path.join(__dirname, '..', 'deployments', 'mainnet');
    fs.mkdirSync(dir, { recursive: true });
    const file = path.join(dir, `swap-stack-deployment-${Date.now()}.json`);
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    // Also write a stable pointer (overwritten each successful deploy)
    fs.writeFileSync(path.join(dir, 'swap-stack-deployment-latest.json'), JSON.stringify(out, null, 2));
    console.log('Wrote', file);
    console.log(JSON.stringify(out, null, 2));
    console.log('STOP: Multisig must execute wiring. Do not claim production-ready until verify-swap-stack-mainnet.js passes.');
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

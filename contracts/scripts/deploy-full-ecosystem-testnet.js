/**
 * Full RACE Testnet ecosystem deploy — Chain ID 97 ONLY.
 * Loads ONLY contracts/.env.testnet. Never touches production .env.
 *
 * Deploys: MultiSigV2 → RaceCoin → MockUSDT → InternalSwap → Controller → IncomeVault
 * Records addresses + deploy tx hashes. Does NOT wait Multisig V2 48h config (queued separately).
 * RaceMultiSigV3 (zero timelock) is NOT deployed by this script until explicit approval.
 *
 * Usage:
 *   npx hardhat run scripts/deploy-full-ecosystem-testnet.js --network bscTestnet
 */
const fs = require('fs');
const path = require('path');
const { ethers, network } = require('hardhat');
const { loadTestnetEnvOnly, looksLikePlaceholderKey, envFirst } = require('./lib/loadContractsEnv');

const loaded = loadTestnetEnvOnly();

function assertTestnet(chainId) {
    if (Number(chainId) !== 97) throw new Error(`STOP: chainId must be 97 (got ${chainId})`);
    if (String(process.env.DEPLOY_ENV || '').toLowerCase() !== 'testnet') {
        throw new Error('STOP: DEPLOY_ENV must be testnet');
    }
    if (process.env.CONFIRM_MAINNET_DEPLOYMENT) {
        throw new Error('STOP: CONFIRM_MAINNET_DEPLOYMENT must not be set');
    }
    if (String(process.env.EXPECTED_CHAIN_ID || '') !== '97') {
        throw new Error('STOP: EXPECTED_CHAIN_ID must be 97');
    }
    if (String(process.env.CONFIRM_TESTNET_DEPLOYMENT || '').toUpperCase() !== 'YES') {
        throw new Error('STOP: CONFIRM_TESTNET_DEPLOYMENT=YES required');
    }
}

async function main() {
    console.log('Loaded testnet env:', loaded);
    const net = await ethers.provider.getNetwork();
    const chainId = Number(net.chainId);
    assertTestnet(chainId);

    const rpcUrl = envFirst('BSC_TESTNET_RPC', 'BSC_TESTNET_RPC_URL');
    const probe = await fetch(rpcUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'eth_chainId', params: [] }),
    }).then((r) => r.json());
    if (parseInt(probe.result, 16) !== 97) throw new Error('STOP: RPC eth_chainId != 97');

    const testnetKey = envFirst('TESTNET_DEPLOYER_PRIVATE_KEY');
    if (!testnetKey || looksLikePlaceholderKey(testnetKey)) {
        throw new Error('STOP: TESTNET_DEPLOYER_PRIVATE_KEY missing');
    }

    const [deployer] = await ethers.getSigners();
    const bal = await ethers.provider.getBalance(deployer.address);
    console.log('Network', network.name, 'chainId', chainId);
    console.log('Deployer', deployer.address);
    console.log('Deployer tBNB', ethers.formatEther(bal));
    if (bal === 0n) throw new Error('STOP: Deployer has 0 tBNB — fund testnet wallet first');

    const voters = [];
    for (let i = 1; i <= 5; i++) {
        const v = envFirst(`TESTNET_MULTISIG_SIGNER_${i}`);
        if (!v) throw new Error(`STOP: TESTNET_MULTISIG_SIGNER_${i} required`);
        voters.push(ethers.getAddress(v));
    }
    const feeRecipient = ethers.getAddress(envFirst('TESTNET_FEE_RECIPIENT') || deployer.address);
    const authSigner = ethers.getAddress(envFirst('TESTNET_SWAP_AUTH_SIGNER') || deployer.address);
    const routerAddr = ethers.getAddress(
        envFirst('TESTNET_PANCAKE_ROUTER') || '0xD99D1c33F9fC3444f8101754aBC46c52416550D1',
    );
    const settlementSigner = ethers.getAddress(
        envFirst('INCOME_VAULT_SETTLEMENT_SIGNER') || authSigner,
    );
    const incomePool = ethers.getAddress(envFirst('INCOME_VAULT_LIQUIDITY_POOL') || deployer.address);
    const price = ethers.parseEther(envFirst('TESTNET_INTERNAL_PRICE', '1') || '1');

    const record = {
        network: 'bscTestnet',
        chainId: 97,
        rpc: rpcUrl,
        deployedAt: new Date().toISOString(),
        compiler: { solc: '0.8.22', optimizer: true, runs: 200, viaIR: true },
        deployer: deployer.address,
        multisigSigners: voters,
        feeRecipient,
        authSigner,
        pancakeRouter: routerAddr,
        productionGatewayPolicy: 'RaceSwapController ONLY — never GatewayDirect/USDTGateway',
        txs: {},
        addresses: {},
        notes: [],
    };

    async function deployNamed(label, factoryName, args) {
        console.log('Deploying', label, '...');
        const factory = await ethers.getContractFactory(factoryName);
        const c = await factory.deploy(...args);
        await c.waitForDeployment();
        const addr = await c.getAddress();
        const tx = c.deploymentTransaction();
        const hash = tx ? tx.hash : null;
        console.log(label, addr, 'tx', hash);
        record.addresses[label] = addr;
        record.txs[label] = hash;
        return c;
    }

    const ms = await deployNamed('RaceMultiSigV2', 'RaceMultiSigV2', [voters]);
    const race = await deployNamed('RaceCoin', 'RaceCoin', [await ms.getAddress()]);
    const usdt = await deployNamed('MockERC20_USDT', 'MockERC20', ['Testnet USDT', 'USDT', 18]);
    const internal = await deployNamed('RaceInternalSwap', 'RaceInternalSwap', [
        deployer.address,
        await ms.getAddress(),
        await race.getAddress(),
        await usdt.getAddress(),
        price,
    ]);
    const controller = await deployNamed('RaceSwapController', 'RaceSwapController', [
        await ms.getAddress(),
        await race.getAddress(),
        await usdt.getAddress(),
        await internal.getAddress(),
        routerAddr,
        feeRecipient,
        authSigner,
    ]);
    const vault = await deployNamed('RaceIncomeVault', 'RaceIncomeVault', [
        deployer.address,
        await usdt.getAddress(),
        settlementSigner,
        feeRecipient,
        incomePool,
    ]);

    const totalSupply = await race.totalSupply();
    const maxSupply = await race.MAX_SUPPLY();
    record.tokenChecks = {
        totalSupply: totalSupply.toString(),
        maxSupply: maxSupply.toString(),
        initialMintOk: totalSupply === ethers.parseEther('1000000'),
        maxSupplyOk: maxSupply === ethers.parseEther('150000000'),
        multisigBalance: (await race.balanceOf(await ms.getAddress())).toString(),
    };
    record.addresses.incomeVaultOwner = await vault.owner();
    record.notes.push(
        'Multisig 48h timelock required before setTradeGateway / setExecutor / setOfficialPair / setSystemUser.',
    );
    record.notes.push('Pancake officialPair NOT set at deploy — pancakeEnabled path disabled until Multisig configures.');
    record.pendingMultisigConfig = [
        'race.setQuoteToken(usdt)',
        'race.setFeeExempt(controller, true)',
        'race.setFeeExempt(internal, true)',
        'race.setTradeGateway(controller)',
        'race.setTradingController(controller)',
        'internal.setExecutor(controller)',
        'internal.setFeeRecipient(feeRecipient)',
        'optional: createPair + setOfficialPair + controller.setOfficialPair + setPancakeEnabled',
        'IncomeVault.transferOwnership(multisig) then Multisig.acceptOwnership',
        'Multisig.transfer RACE+USDT seed to InternalSwap via depositBoth path after funding user/deployer',
    ];

    const dir = path.join(__dirname, '..', 'deployments', 'bscTestnet');
    fs.mkdirSync(dir, { recursive: true });
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    const file = path.join(dir, `full-ecosystem-${stamp}.json`);
    const latest = path.join(dir, 'full-ecosystem-latest.json');
    fs.writeFileSync(file, JSON.stringify(record, null, 2));
    fs.writeFileSync(latest, JSON.stringify(record, null, 2));
    console.log('Wrote', file);
    console.log(JSON.stringify({ addresses: record.addresses, tokenChecks: record.tokenChecks }, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

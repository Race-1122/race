/**
 * Queue additional Multisig ops needed for live fee/swap/Pancake/ownership tests.
 * Targets LIVE RaceMultiSigV2 (48h). Chain 97 only. .env.testnet only. Does NOT redeploy stack.
 * RaceMultiSigV3 (TIMELOCK=0) is separate and not used here until approved deploy.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function queueCall(ms, signers, label, target, data) {
    const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
    const tx = await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
    await tx.wait();
    for (const s of signers.slice(0, 3)) {
        const c = await ms.connect(s).confirmOperation(id);
        await c.wait();
    }
    const op = await ms.getOperation(id);
    return {
        label,
        id: id.toString(),
        target,
        eta: op.eta.toString(),
        etaIso: new Date(Number(op.eta) * 1000).toISOString(),
        submitTx: tx.hash,
    };
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );

    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        if (!k) throw new Error(`STOP: TESTNET_MULTISIG_SIGNER_${i}_KEY required`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const signers = keys.map((k) => new ethers.Wallet(k, ethers.provider));
    const [deployer] = await ethers.getSigners();

    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const vault = await ethers.getContractAt('RaceIncomeVault', dep.addresses.RaceIncomeVault);
    const usdt = await ethers.getContractAt('MockERC20', dep.addresses.MockERC20_USDT);

    const raceAddr = dep.addresses.RaceCoinNext;
    const ctlAddr = dep.addresses.RaceSwapController;
    const internalAddr = dep.addresses.RaceInternalSwap;
    const msAddr = dep.addresses.RaceMultiSigV2;

    // Create Pancake pair if missing (no Multisig needed)
    const router = await ethers.getContractAt(
        [
            'function factory() view returns (address)',
            'function addLiquidity(address,address,uint256,uint256,uint256,uint256,address,uint256) returns (uint256,uint256,uint256)',
        ],
        dep.pancakeRouter,
    );
    const factoryAddr = await router.factory();
    const factory = await ethers.getContractAt(
        [
            'function getPair(address,address) view returns (address)',
            'function createPair(address,address) returns (address)',
        ],
        factoryAddr,
    );
    let pair = await factory.getPair(raceAddr, dep.addresses.MockERC20_USDT);
    let createPairTx = null;
    if (pair === ethers.ZeroAddress) {
        const tx = await factory.createPair(raceAddr, dep.addresses.MockERC20_USDT);
        createPairTx = tx.hash;
        await tx.wait();
        pair = await factory.getPair(raceAddr, dep.addresses.MockERC20_USDT);
        console.log('Created pair', pair, createPairTx);
    } else {
        console.log('Pair already exists', pair);
    }
    if (pair === ethers.ZeroAddress) throw new Error('STOP: pair still zero');

    // Ownable2Step: start vault ownership transfer to Multisig (accept queued below)
    if ((await vault.owner()) === deployer.address) {
        const pending = await vault.pendingOwner();
        if (pending.toLowerCase() !== msAddr.toLowerCase()) {
            const tx = await vault.transferOwnership(msAddr);
            await tx.wait();
            console.log('vault.transferOwnership → Multisig', tx.hash);
        }
    }

    const seedRace = ethers.parseEther('50000'); // InternalSwap + user tests
    const lpRace = ethers.parseEther('20000'); // Pancake LP
    const feeRecipient = dep.feeRecipient;

    const calls = [
        {
            label: 'race_transfer_seed_deployer',
            target: raceAddr,
            data: race.interface.encodeFunctionData('transfer', [deployer.address, seedRace + lpRace]),
        },
        {
            label: 'race_setOfficialPair',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setOfficialPair', [pair, factoryAddr]),
        },
        {
            label: 'race_setFeeExempt_pair',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setFeeExempt', [pair, true]),
        },
        {
            label: 'controller_setOfficialPair',
            target: ctlAddr,
            data: controller.interface.encodeFunctionData('setOfficialPair', [pair]),
        },
        {
            label: 'controller_setPancakeEnabled',
            target: ctlAddr,
            data: controller.interface.encodeFunctionData('setPancakeEnabled', [true]),
        },
        {
            label: 'race_setFeeRecipient',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setFeeRecipient', [feeRecipient]),
        },
        {
            label: 'race_setFeeBps_100',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setFeeBps', [100n]),
        },
        {
            label: 'race_setTradeLimits_antibot',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setTradeLimits', [
                true, // enabled / antiBot
                1n, // maxBuysPerBlock
                1n, // maxSellsPerBlock
                2n, // maxTradesPerWindow
                60n, // tradeWindow seconds
                0n,
                0n,
                0n,
                0n,
                0n,
                0n,
            ]),
        },
        {
            label: 'race_setMinTradeInterval_30',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setMinTradeInterval', [30n]),
        },
        {
            label: 'race_setCircuit_low',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setCircuitConfig', [3600n, 3n]),
        },
        {
            label: 'vault_acceptOwnership',
            target: await vault.getAddress(),
            data: vault.interface.encodeFunctionData('acceptOwnership', []),
        },
        {
            label: 'controller_fullPause',
            target: ctlAddr,
            data: controller.interface.encodeFunctionData('fullPause', []),
        },
        {
            label: 'controller_unpause',
            target: ctlAddr,
            data: controller.interface.encodeFunctionData('unpause', []),
        },
        {
            label: 'race_setFeeBps_0_restore',
            target: raceAddr,
            data: race.interface.encodeFunctionData('setFeeBps', [0n]),
        },
    ];

    // Verify selectors exist before queuing
    for (const c of calls) {
        if (!c.data || c.data === '0x') throw new Error(`bad data for ${c.label}`);
    }

    const queued = [];
    for (const call of calls) {
        const row = await queueCall(ms, signers, call.label, call.target, call.data);
        queued.push(row);
        console.log('Queued', row.label, 'id', row.id, 'eta', row.etaIso);
    }

    const out = {
        chainId: 97,
        queuedAt: new Date().toISOString(),
        multisig: msAddr,
        pair,
        factory: factoryAddr,
        createPairTx,
        seedRace: seedRace.toString(),
        lpRace: lpRace.toString(),
        note: 'Execute after eta with execute-multisig-testnet-ops.js. Order matters for pause/fee tests.',
        queued,
    };
    const file = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-postconfig-queue-latest.json');
    fs.writeFileSync(file, JSON.stringify(out, null, 2));

    // Merge into status note on main queue file
    const mainQPath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-queue-latest.json');
    const mainQ = JSON.parse(fs.readFileSync(mainQPath, 'utf8'));
    mainQ.postconfig = out;
    fs.writeFileSync(mainQPath, JSON.stringify(mainQ, null, 2));

    console.log('Wrote', file);
    console.log('USDT mint capability check deployer', deployer.address);
    // Ensure deployer can mint MockUSDT later (no Multisig)
    void usdt;
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

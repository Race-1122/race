/**
 * Queue Multisig 3-of-5 config ops on BSC Testnet (97) against the LIVE RaceMultiSigV2.
 * Loads ONLY .env.testnet. Never prints private keys.
 * Live V2: after confirmations, ops become executable at eta (= now + 48h).
 * RaceMultiSigV3 (TIMELOCK=0) is a separate unreleased version — do not use here until approved deploy.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const latestPath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json');
    if (!fs.existsSync(latestPath)) throw new Error('STOP: full-ecosystem-latest.json missing — deploy first');
    const dep = JSON.parse(fs.readFileSync(latestPath, 'utf8'));

    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        if (!k) throw new Error(`STOP: TESTNET_MULTISIG_SIGNER_${i}_KEY required`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const signers = keys.map((k) => new ethers.Wallet(k, ethers.provider));
    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const internal = await ethers.getContractAt('RaceInternalSwap', dep.addresses.RaceInternalSwap);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const usdt = dep.addresses.MockERC20_USDT;
    const ctl = dep.addresses.RaceSwapController;
    const internalAddr = dep.addresses.RaceInternalSwap;

    const calls = [
        { label: 'setQuoteToken', target: await race.getAddress(), data: race.interface.encodeFunctionData('setQuoteToken', [usdt]) },
        {
            label: 'setFeeExempt_controller',
            target: await race.getAddress(),
            data: race.interface.encodeFunctionData('setFeeExempt', [ctl, true]),
        },
        {
            label: 'setFeeExempt_internal',
            target: await race.getAddress(),
            data: race.interface.encodeFunctionData('setFeeExempt', [internalAddr, true]),
        },
        {
            label: 'setTradeGateway',
            target: await race.getAddress(),
            data: race.interface.encodeFunctionData('setTradeGateway', [ctl]),
        },
        {
            label: 'setTradingController',
            target: await race.getAddress(),
            data: race.interface.encodeFunctionData('setTradingController', [ctl]),
        },
        {
            label: 'setExecutor',
            target: internalAddr,
            data: internal.interface.encodeFunctionData('setExecutor', [ctl]),
        },
        {
            label: 'setFeeRecipient_internal',
            target: internalAddr,
            data: internal.interface.encodeFunctionData('setFeeRecipient', [dep.feeRecipient]),
        },
    ];

    const queued = [];
    for (const call of calls) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(call.target, 0, call.data);
        const tx = await ms.connect(signers[0]).submitTimelockedTransaction(call.target, 0, call.data);
        await tx.wait();
        for (const s of signers.slice(0, 3)) {
            const c = await ms.connect(s).confirmOperation(id);
            await c.wait();
        }
        const op = await ms.getOperation(id);
        queued.push({
            label: call.label,
            id: id.toString(),
            target: call.target,
            eta: op.eta.toString(),
            etaIso: new Date(Number(op.eta) * 1000).toISOString(),
            submitTx: tx.hash,
        });
        console.log('Queued', call.label, 'id', id.toString(), 'eta', queued[queued.length - 1].etaIso);
    }

    const out = {
        chainId: 97,
        queuedAt: new Date().toISOString(),
        multisig: dep.addresses.RaceMultiSigV2,
        note: 'Execute after eta with executeOperation(id). Do not claim gateway configured until executed.',
        queued,
    };
    const file = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-queue-latest.json');
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    console.log('Wrote', file);
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

/**
 * Queue + immediately execute (V3 TIMELOCK=0) post-deploy wiring for V3 ecosystem.
 * PREPARE ONLY until CONFIRM_V3_ECOSYSTEM_CONFIG=YES.
 * Does not touch V2 Multisig or V2 ops.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const ecoPath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-v3-latest.json');
    if (!fs.existsSync(ecoPath)) {
        console.log('PREPARE_ONLY: full-ecosystem-v3-latest.json missing — deploy V3 ecosystem first after approval.');
        process.exit(0);
    }
    if (String(process.env.CONFIRM_V3_ECOSYSTEM_CONFIG || '').toUpperCase() !== 'YES') {
        console.log('PREPARE_ONLY: set CONFIRM_V3_ECOSYSTEM_CONFIG=YES to broadcast. Exiting without txs.');
        process.exit(0);
    }

    const dep = JSON.parse(fs.readFileSync(ecoPath, 'utf8'));
    const keys = [];
    for (let i = 1; i <= 5; i++) {
        const k = envFirst(`TESTNET_MULTISIG_SIGNER_${i}_KEY`);
        keys.push(k.startsWith('0x') ? k : `0x${k}`);
    }
    const signers = keys.map((k) => new ethers.Wallet(k, ethers.provider));
    const ms = await ethers.getContractAt('RaceMultiSigV3', dep.RaceMultiSigV3 || dep.addresses.RaceMultiSigV3);
    if ((await ms.TIMELOCK()) !== 0n) throw new Error('STOP: expected V3 TIMELOCK=0');

    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const internal = await ethers.getContractAt('RaceInternalSwap', dep.addresses.RaceInternalSwap);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const vault = await ethers.getContractAt('RaceIncomeVault', dep.addresses.RaceIncomeVault);

    async function exec(label, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        const sub = await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        await sub.wait();
        for (const s of signers.slice(0, 3)) {
            await (await ms.connect(s).confirmOperation(id)).wait();
        }
        const ex = await ms.connect(signers[0]).executeOperation(id);
        await ex.wait();
        console.log(label, 'id', id.toString(), 'exec', ex.hash);
        return ex.hash;
    }

    const raceAddr = dep.addresses.RaceCoinNext;
    const ctl = dep.addresses.RaceSwapController;
    const internalAddr = dep.addresses.RaceInternalSwap;
    const usdt = dep.addresses.MockERC20_USDT;

    const txs = {};
    txs.setQuoteToken = await exec('setQuoteToken', raceAddr, race.interface.encodeFunctionData('setQuoteToken', [usdt]));
    txs.setFeeExempt_controller = await exec(
        'setFeeExempt_controller',
        raceAddr,
        race.interface.encodeFunctionData('setFeeExempt', [ctl, true]),
    );
    txs.setFeeExempt_internal = await exec(
        'setFeeExempt_internal',
        raceAddr,
        race.interface.encodeFunctionData('setFeeExempt', [internalAddr, true]),
    );
    txs.setTradeGateway = await exec(
        'setTradeGateway',
        raceAddr,
        race.interface.encodeFunctionData('setTradeGateway', [ctl]),
    );
    txs.setTradingController = await exec(
        'setTradingController',
        raceAddr,
        race.interface.encodeFunctionData('setTradingController', [ctl]),
    );
    txs.setExecutor = await exec(
        'setExecutor',
        internalAddr,
        internal.interface.encodeFunctionData('setExecutor', [ctl]),
    );
    txs.setFeeRecipient_internal = await exec(
        'setFeeRecipient_internal',
        internalAddr,
        internal.interface.encodeFunctionData('setFeeRecipient', [dep.feeRecipient]),
    );

    // Vault ownership: deployer transferOwnership then V3 accept
    const [deployer] = await ethers.getSigners();
    if ((await vault.owner()) === deployer.address) {
        const t = await vault.transferOwnership(await ms.getAddress());
        await t.wait();
        txs.vault_transferOwnership = t.hash;
    }
    txs.vault_acceptOwnership = await exec(
        'vault_acceptOwnership',
        await vault.getAddress(),
        vault.interface.encodeFunctionData('acceptOwnership', []),
    );

    const out = {
        chainId: 97,
        configuredAt: new Date().toISOString(),
        RaceMultiSigV3: await ms.getAddress(),
        TIMELOCK: '0',
        txs,
        note: 'Immediate execute after 3-of-5 — no 48h wait',
    };
    fs.writeFileSync(
        path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-v3-ecosystem-config-latest.json'),
        JSON.stringify(out, null, 2),
    );
    console.log(JSON.stringify(out, null, 2));
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

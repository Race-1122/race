/**
 * Decode Multisig ops 0-21 calldata on chain 97. Verify targets/ETA/approvals/dependencies.
 * Never executes. .env.testnet only.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

const EXPECTED = {
    0: { label: 'setQuoteToken', targetKey: 'RaceCoinNext', fn: 'setQuoteToken' },
    1: { label: 'setFeeExempt_controller', targetKey: 'RaceCoinNext', fn: 'setFeeExempt' },
    2: { label: 'setFeeExempt_internal', targetKey: 'RaceCoinNext', fn: 'setFeeExempt' },
    3: { label: 'setTradeGateway', targetKey: 'RaceCoinNext', fn: 'setTradeGateway' },
    4: { label: 'setTradingController', targetKey: 'RaceCoinNext', fn: 'setTradingController' },
    5: { label: 'setExecutor', targetKey: 'RaceInternalSwap', fn: 'setExecutor' },
    6: { label: 'setFeeRecipient_internal', targetKey: 'RaceInternalSwap', fn: 'setFeeRecipient' },
    7: { label: 'race_transfer_seed_deployer', targetKey: 'RaceCoinNext', fn: 'transfer' },
    8: { label: 'race_setOfficialPair', targetKey: 'RaceCoinNext', fn: 'setOfficialPair' },
    9: { label: 'race_setFeeExempt_pair', targetKey: 'RaceCoinNext', fn: 'setFeeExempt' },
    10: { label: 'controller_setOfficialPair', targetKey: 'RaceSwapController', fn: 'setOfficialPair' },
    11: { label: 'controller_setPancakeEnabled', targetKey: 'RaceSwapController', fn: 'setPancakeEnabled' },
    12: { label: 'race_setFeeRecipient', targetKey: 'RaceCoinNext', fn: 'setFeeRecipient' },
    13: { label: 'race_setFeeBps_100', targetKey: 'RaceCoinNext', fn: 'setFeeBps' },
    14: { label: 'race_setTradeLimits_antibot', targetKey: 'RaceCoinNext', fn: 'setTradeLimits' },
    15: { label: 'race_setMinTradeInterval_30', targetKey: 'RaceCoinNext', fn: 'setMinTradeInterval' },
    16: { label: 'race_setCircuit_low', targetKey: 'RaceCoinNext', fn: 'setCircuitConfig' },
    17: { label: 'vault_acceptOwnership', targetKey: 'RaceIncomeVault', fn: 'acceptOwnership' },
    18: { label: 'controller_fullPause', targetKey: 'RaceSwapController', fn: 'fullPause' },
    19: { label: 'controller_unpause', targetKey: 'RaceSwapController', fn: 'unpause' },
    20: { label: 'race_setFeeBps_0_restore', targetKey: 'RaceCoinNext', fn: 'setFeeBps' },
    21: { label: 'controller_unpause_after_fullPause', targetKey: 'RaceSwapController', fn: 'unpause' },
};

/** Dependency-safe execute waves (never early; fee-on / pause last). */
const EXECUTE_WAVES = [
    {
        name: 'A_gateway_core',
        ids: [0, 1, 2, 3, 4, 5, 6],
        note: 'quote + feeExempt + gateway + tradingController + executor + internal feeRecipient',
    },
    {
        name: 'B_seed_pair_pancake',
        ids: [7, 8, 9, 10, 11, 12, 17],
        note: 'RACE seed, officialPair token+controller, pair feeExempt, pancake on, token feeRecipient, vault accept',
    },
    {
        name: 'C_live_swaps_fee_off',
        ids: [],
        note: 'NO Multisig exec — run live Internal/Pancake BUY/SELL while transferFeeBps=0',
    },
    {
        name: 'D_fee_on_bot',
        ids: [13, 14, 15, 16],
        note: 'transfer fee 1%, antibot, cooldown 30s, circuit trips=3',
    },
    {
        name: 'E_emergency_fullpause',
        ids: [18, 19, 21],
        note: 'EMERGENCY immediate separate; then fullPause → unpause → unpause2; fee restore 20 last',
    },
    {
        name: 'F_fee_restore',
        ids: [20],
        note: 'setFeeBps(0) restore',
    },
];

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const postQ = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-postconfig-queue-latest.json'), 'utf8'),
    );

    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const internal = await ethers.getContractAt('RaceInternalSwap', dep.addresses.RaceInternalSwap);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const vault = await ethers.getContractAt('RaceIncomeVault', dep.addresses.RaceIncomeVault);

    const ifaces = {
        RaceCoinNext: race.interface,
        RaceInternalSwap: internal.interface,
        RaceSwapController: controller.interface,
        RaceIncomeVault: vault.interface,
    };

    const block = await ethers.provider.getBlock('latest');
    const now = Number(block.timestamp);
    const count = Number(await ms.operationCount());
    const issues = [];
    const ops = [];

    for (let i = 0; i < count; i++) {
        const exp = EXPECTED[i];
        const op = await ms.getOperation(i);
        const target = op.target;
        const eta = Number(op.eta);
        const conf = Number(op.confirmations);
        const data = op.data;
        let decoded = null;
        let decodeOk = false;
        if (exp) {
            const expectedTarget = dep.addresses[exp.targetKey];
            if (target.toLowerCase() !== expectedTarget.toLowerCase()) {
                issues.push(`op ${i}: target mismatch got=${target} want=${expectedTarget}`);
            }
            try {
                decoded = ifaces[exp.targetKey].parseTransaction({ data });
                decodeOk = decoded && decoded.name === exp.fn;
                if (!decodeOk) issues.push(`op ${i}: fn mismatch got=${decoded?.name} want=${exp.fn}`);
            } catch (e) {
                issues.push(`op ${i}: decode failed ${e.message}`);
            }
        } else {
            issues.push(`op ${i}: unexpected id (no EXPECTED map)`);
        }

        const args =
            decoded && decoded.args
                ? decoded.args.map((a) => (typeof a === 'bigint' ? a.toString() : a?.toString?.() ?? a))
                : null;

        ops.push({
            id: i,
            label: exp?.label || null,
            kind: Number(op.kind),
            target,
            expectedTarget: exp ? dep.addresses[exp.targetKey] : null,
            executed: op.executed,
            confirmations: conf,
            eta,
            etaIso: eta ? new Date(eta * 1000).toISOString() : null,
            secsLeft: Math.max(0, eta - now),
            executable: eta > 0 && now >= eta && !op.executed && conf >= 3,
            selector: data.slice(0, 10),
            fn: decoded?.name || null,
            args,
            decodeOk,
        });
    }

    // Intent checks on decoded args
    const ctl = dep.addresses.RaceSwapController.toLowerCase();
    const internalAddr = dep.addresses.RaceInternalSwap.toLowerCase();
    const usdt = dep.addresses.MockERC20_USDT.toLowerCase();
    const feeRecipient = dep.feeRecipient.toLowerCase();
    const pair = (postQ.pair || '').toLowerCase();
    const factory = (postQ.factory || '').toLowerCase();
    const deployer = dep.deployer.toLowerCase();

    function arg(id, i) {
        return (ops[id]?.args?.[i] ?? '').toString().toLowerCase();
    }
    function isTrue(v) {
        return v === true || v === 'true' || v === '1';
    }

    if (arg(0, 0) !== usdt) issues.push('op0 quoteToken != MockUSDT');
    if (arg(1, 0) !== ctl || !isTrue(ops[1]?.args?.[1])) issues.push('op1 feeExempt controller true');
    if (arg(2, 0) !== internalAddr || !isTrue(ops[2]?.args?.[1])) issues.push('op2 feeExempt internal true');
    if (arg(3, 0) !== ctl) issues.push('op3 tradeGateway != controller');
    if (arg(4, 0) !== ctl) issues.push('op4 tradingController != controller');
    if (arg(5, 0) !== ctl) issues.push('op5 executor != controller');
    if (arg(6, 0) !== feeRecipient) issues.push('op6 internal feeRecipient mismatch');
    if (arg(7, 0) !== deployer) issues.push('op7 transfer to != deployer');
    if (pair && arg(8, 0) !== pair) issues.push('op8 officialPair != created pair');
    if (factory && arg(8, 1) !== factory) issues.push('op8 factory mismatch');
    if (pair && arg(9, 0) !== pair) issues.push('op9 feeExempt pair');
    if (pair && arg(10, 0) !== pair) issues.push('op10 controller officialPair');
    if (!isTrue(ops[11]?.args?.[0])) issues.push('op11 pancakeEnabled != true');
    if (arg(12, 0) !== feeRecipient) issues.push('op12 race feeRecipient');
    if (arg(13, 0) !== '100') issues.push('op13 setFeeBps != 100');
    if (!isTrue(ops[14]?.args?.[0])) issues.push('op14 antibot enabled != true');
    if (arg(15, 0) !== '30') issues.push('op15 minTradeInterval != 30');
    if (arg(16, 1) !== '3') issues.push('op16 circuitMaxTrips != 3');
    if (arg(20, 0) !== '0') issues.push('op20 setFeeBps restore != 0');

    const out = {
        chainId: 97,
        checkedAt: new Date().toISOString(),
        blockTimestamp: now,
        blockIso: new Date(now * 1000).toISOString(),
        operationCount: count,
        TIMELOCK: Number(await ms.TIMELOCK()),
        REQUIRED: Number(await ms.REQUIRED()),
        maxEtaIso: ops.reduce((m, o) => (o.eta > m ? o.eta : m), 0),
        secsUntilMaxEta: Math.max(0, ops.reduce((m, o) => Math.max(m, o.eta || 0), 0) - now),
        allPending: ops.every((o) => !o.executed),
        allApproved3: ops.every((o) => o.confirmations >= 3),
        anyExecutableNow: ops.some((o) => o.executable),
        issues,
        executeWaves: EXECUTE_WAVES,
        intendedSettings: {
            gateway: dep.addresses.RaceSwapController,
            buyFeeBps: 0,
            sellFeeBps: 200,
            transferFeeBpsSequence: '0 (phase C) → 100 (phase D) → 0 restore (phase F)',
            pair: postQ.pair,
            vaultPendingOwner: dep.addresses.RaceMultiSigV2,
            pauseSequence: 'EMERGENCY immediate → unpause(19) → fullPause(18) → unpause(21)',
        },
        ops,
    };
    out.maxEtaIso = out.maxEtaIso ? new Date(out.maxEtaIso * 1000).toISOString() : null;

    const file = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-decode-latest.json');
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    console.log(
        JSON.stringify(
            {
                chainId: out.chainId,
                count,
                allPending: out.allPending,
                allApproved3: out.allApproved3,
                anyExecutableNow: out.anyExecutableNow,
                maxEtaIso: out.maxEtaIso,
                secsUntilMaxEta: out.secsUntilMaxEta,
                issues,
                file,
            },
            null,
            2,
        ),
    );
    if (issues.length) {
        console.log('DECODE_ISSUES');
        process.exitCode = 1;
    } else {
        console.log('DECODE_OK');
    }
    if (out.anyExecutableNow) console.log('TIMELOCK_READY');
    else console.log('TIMELOCK_WAITING');
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

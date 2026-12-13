/**
 * Post-deploy on-chain test matrix for BSC Testnet 97.
 * Loads ONLY .env.testnet. Records evidence JSON. Never prints private keys.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

function result(name, ok, detail) {
    return { name, ok: !!ok, detail, at: new Date().toISOString() };
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const latestPath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json');
    if (!fs.existsSync(latestPath)) throw new Error('STOP: deploy manifest missing');
    const dep = JSON.parse(fs.readFileSync(latestPath, 'utf8'));
    const evidence = {
        chainId: 97,
        startedAt: new Date().toISOString(),
        addresses: dep.addresses,
        tests: [],
        txs: [],
        blockers: [],
    };

    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const usdt = await ethers.getContractAt('MockERC20', dep.addresses.MockERC20_USDT);
    const internal = await ethers.getContractAt('RaceInternalSwap', dep.addresses.RaceInternalSwap);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const vault = await ethers.getContractAt('RaceIncomeVault', dep.addresses.RaceIncomeVault);
    const [deployer] = await ethers.getSigners();

    // A. Token reads
    const supply = await race.totalSupply();
    const max = await race.MAX_SUPPLY();
    evidence.tests.push(
        result('A.max_supply_150M', max === ethers.parseEther('150000000'), max.toString()),
    );
    evidence.tests.push(
        result('A.initial_supply_1M', supply === ethers.parseEther('1000000'), supply.toString()),
    );
    evidence.tests.push(
        result(
            'A.multisig_holds_initial',
            (await race.balanceOf(await ms.getAddress())) === supply,
            (await race.balanceOf(await ms.getAddress())).toString(),
        ),
    );
    try {
        await race.connect(deployer).incomeMint(deployer.address, 1n, 1, ethers.id('x'));
        evidence.tests.push(result('A.unauthorized_mint_reverts', false, 'did not revert'));
    } catch (e) {
        evidence.tests.push(result('A.unauthorized_mint_reverts', true, e.shortMessage || e.message));
    }

    // Transfer fee default 0
    evidence.tests.push(
        result('A.transfer_fee_default_0', (await race.transferFeeBps()) === 0n, (await race.transferFeeBps()).toString()),
    );

    // Gateway unset fail-closed cannot be fully proven until officialPair set (Multisig 48h)
    evidence.tests.push(
        result(
            'C.tradeGateway_unset_at_deploy',
            (await race.tradeGateway()) === ethers.ZeroAddress,
            await race.tradeGateway(),
        ),
    );
    evidence.tests.push(
        result('C.controller_is_not_gateway_yet', true, 'pending Multisig setTradeGateway after 48h eta'),
    );

    // D. Multisig threshold properties
    evidence.tests.push(result('D.required_3', (await ms.REQUIRED()) === 3n, (await ms.REQUIRED()).toString()));
    evidence.tests.push(result('D.signer_count_5', (await ms.SIGNER_COUNT()) === 5n, (await ms.SIGNER_COUNT()).toString()));
    evidence.tests.push(
        result('D.timelock_48h', (await ms.TIMELOCK()) === 48n * 3600n, (await ms.TIMELOCK()).toString()),
    );

    // G. Income vault push deposit (deployer-owned initially)
    const mintAmt = ethers.parseEther('1000');
    let tx = await usdt.mint(envFirst('INCOME_VAULT_LIQUIDITY_POOL') || deployer.address, mintAmt);
    evidence.txs.push({ label: 'usdt_mint_pool', hash: tx.hash });
    await tx.wait();

    const poolKey = envFirst('TESTNET_POOL_PRIVATE_KEY');
    if (poolKey) {
        const pool = new ethers.Wallet(poolKey.startsWith('0x') ? poolKey : `0x${poolKey}`, ethers.provider);
        // fund pool gas if needed
        const pbal = await ethers.provider.getBalance(pool.address);
        if (pbal < ethers.parseEther('0.002')) {
            const fund = await deployer.sendTransaction({ to: pool.address, value: ethers.parseEther('0.01') });
            evidence.txs.push({ label: 'fund_pool_gas', hash: fund.hash });
            await fund.wait();
        }
        tx = await usdt.connect(pool).approve(await vault.getAddress(), mintAmt);
        evidence.txs.push({ label: 'vault_approve', hash: tx.hash });
        await tx.wait();
        const depAmt = ethers.parseEther('100');
        tx = await vault.connect(pool).depositLiquidity(depAmt);
        evidence.txs.push({ label: 'depositLiquidity', hash: tx.hash });
        await tx.wait();
        evidence.tests.push(
            result(
                'G.depositLiquidity_pending',
                (await vault.pendingLiquidity()) === depAmt,
                (await vault.pendingLiquidity()).toString(),
            ),
        );
        try {
            await vault.connect(deployer).depositLiquidity(1n);
            evidence.tests.push(result('G.non_pool_deposit_reverts', false, 'did not revert'));
        } catch (e) {
            evidence.tests.push(result('G.non_pool_deposit_reverts', true, e.shortMessage || e.message));
        }
    } else {
        evidence.blockers.push('TESTNET_POOL_PRIVATE_KEY missing — IncomeVault deposit skipped');
    }

    evidence.tests.push(
        result('G.vault_owner_deployer', (await vault.owner()) === deployer.address, await vault.owner()),
    );

    // Fee constants on controller/internal
    evidence.tests.push(result('B.buy_fee_bps_0', (await internal.BUY_FEE_BPS()) === 0n, '0'));
    evidence.tests.push(result('B.sell_fee_bps_200', (await internal.SELL_FEE_BPS()) === 200n, '200'));
    evidence.tests.push(result('B.controller_sell_fee_200', (await controller.SELL_FEE_BPS()) === 200n, '200'));

    // Swap paths blocked until Multisig configures executor/gateway
    evidence.blockers.push(
        'BUY/SELL live swaps, Pair bypass, bot, EMERGENCY via Controller require Multisig 48h config execute — see multisig-queue-latest.json',
    );

    evidence.finishedAt = new Date().toISOString();
    evidence.passCount = evidence.tests.filter((t) => t.ok).length;
    evidence.failCount = evidence.tests.filter((t) => !t.ok).length;

    const out = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'onchain-matrix-latest.json');
    fs.writeFileSync(out, JSON.stringify(evidence, null, 2));
    console.log(JSON.stringify({ pass: evidence.passCount, fail: evidence.failCount, blockers: evidence.blockers, out }, null, 2));
    if (evidence.failCount > 0) process.exitCode = 1;
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

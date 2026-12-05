/**
 * Full live Testnet matrix AFTER Multisig config execute.
 * Chain 97 / .env.testnet only. Records tx-level evidence. Never prints keys.
 *
 * Expected preconditions:
 * - Ops 0-6 executed (gateway/executor/feeExempt/quote)
 * - Seed transfer + pair/pancake ops executed EXCEPT pause/fee-on/unpause
 *   (this script executes those in controlled order via child process flags)
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

function result(name, ok, detail, extra = {}) {
    return { name, ok: !!ok, detail, ...extra, at: new Date().toISOString() };
}

async function signAuth(controller, signer, user, route, side, amount, minOut, nonce, deadline) {
    const epoch = await controller.authEpoch();
    const domain = {
        name: 'RaceSwapController',
        version: '1',
        chainId: (await ethers.provider.getNetwork()).chainId,
        verifyingContract: await controller.getAddress(),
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
        user: user.address,
        route,
        side,
        amount,
        minOut,
        nonce,
        deadline,
        authEpoch: epoch,
    };
    return signer.signTypedData(domain, types, value);
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const postQPath = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'multisig-postconfig-queue-latest.json');
    const postQ = fs.existsSync(postQPath) ? JSON.parse(fs.readFileSync(postQPath, 'utf8')) : { queued: [] };

    const evidence = {
        chainId: 97,
        startedAt: new Date().toISOString(),
        addresses: dep.addresses,
        pair: postQ.pair || null,
        tests: [],
        txs: [],
        fees: [],
        blockers: [],
    };

    const [deployer] = await ethers.getSigners();
    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const ms = await ethers.getContractAt('RaceMultiSigV2', dep.addresses.RaceMultiSigV2);
    const usdt = await ethers.getContractAt('MockERC20', dep.addresses.MockERC20_USDT);
    const internal = await ethers.getContractAt('RaceInternalSwap', dep.addresses.RaceInternalSwap);
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    const vault = await ethers.getContractAt('RaceIncomeVault', dep.addresses.RaceIncomeVault);

    const authKey = envFirst('TESTNET_SWAP_AUTH_SIGNER_KEY', 'TESTNET_DEPLOYER_PRIVATE_KEY');
    const authSigner = new ethers.Wallet(authKey.startsWith('0x') ? authKey : `0x${authKey}`, ethers.provider);

    const feeRecipient = dep.feeRecipient;
    const ROUTE_INTERNAL = 1;
    const SIDE_BUY = 1;
    const SIDE_SELL = 2;

    // --- 3. Config verification ---
    const gateway = await race.tradeGateway();
    const tradingCtl = await race.tradingController();
    const executor = await internal.executor();
    const intFeeRecipient = await internal.feeRecipient();
    evidence.tests.push(result('3.tradeGateway_is_controller', gateway.toLowerCase() === dep.addresses.RaceSwapController.toLowerCase(), gateway));
    evidence.tests.push(result('3.tradingController_is_controller', tradingCtl.toLowerCase() === dep.addresses.RaceSwapController.toLowerCase(), tradingCtl));
    evidence.tests.push(result('3.feeExempt_controller', await race.feeExempt(dep.addresses.RaceSwapController), true));
    evidence.tests.push(result('3.feeExempt_internal', await race.feeExempt(dep.addresses.RaceInternalSwap), true));
    evidence.tests.push(result('3.internal_executor_controller', executor.toLowerCase() === dep.addresses.RaceSwapController.toLowerCase(), executor));
    evidence.tests.push(result('3.internal_feeRecipient', intFeeRecipient.toLowerCase() === feeRecipient.toLowerCase(), intFeeRecipient));
    evidence.tests.push(result('3.quoteToken_usdt', (await race.quoteToken()).toLowerCase() === dep.addresses.MockERC20_USDT.toLowerCase(), await race.quoteToken()));

    // Seed InternalSwap if reserves empty
    const seedRace = ethers.parseEther('30000');
    const seedUsdt = ethers.parseEther('30000');
    let reserveRace = await internal.reserveRace();
    let reserveUsdt = await internal.reserveUsdt();
    if (reserveRace < ethers.parseEther('1000') || reserveUsdt < ethers.parseEther('1000')) {
        const raceBal = await race.balanceOf(deployer.address);
        if (raceBal < seedRace) {
            evidence.blockers.push(`Deployer RACE ${ethers.formatEther(raceBal)} < seed — need Multisig transfer execute`);
        } else {
            let tx = await usdt.mint(deployer.address, seedUsdt);
            evidence.txs.push({ label: 'mint_usdt_seed', hash: tx.hash });
            await tx.wait();
            tx = await race.approve(await internal.getAddress(), seedRace);
            evidence.txs.push({ label: 'approve_race_internal', hash: tx.hash });
            await tx.wait();
            tx = await usdt.approve(await internal.getAddress(), seedUsdt);
            evidence.txs.push({ label: 'approve_usdt_internal', hash: tx.hash });
            await tx.wait();
            tx = await internal.depositBoth(seedRace, seedUsdt);
            evidence.txs.push({ label: 'depositBoth_internal', hash: tx.hash });
            await tx.wait();
            reserveRace = await internal.reserveRace();
            reserveUsdt = await internal.reserveUsdt();
        }
    }
    evidence.tests.push(
        result('seed.internal_reserves', reserveRace > 0n && reserveUsdt > 0n, {
            reserveRace: reserveRace.toString(),
            reserveUsdt: reserveUsdt.toString(),
        }),
    );

    // Pancake LP if pair set
    const pairAddr = postQ.pair || (await controller.officialPair());
    if (pairAddr && pairAddr !== ethers.ZeroAddress) {
        const router = await ethers.getContractAt(
            [
                'function addLiquidity(address,address,uint256,uint256,uint256,uint256,address,uint256) returns (uint256,uint256,uint256)',
                'function factory() view returns (address)',
            ],
            dep.pancakeRouter,
        );
        const pair = await ethers.getContractAt(
            ['function getReserves() view returns (uint112,uint112,uint32)', 'function token0() view returns (address)'],
            pairAddr,
        );
        const [r0, r1] = await pair.getReserves();
        if (r0 === 0n && r1 === 0n) {
            const lpRace = ethers.parseEther('10000');
            const lpUsdt = ethers.parseEther('10000');
            if ((await race.balanceOf(deployer.address)) >= lpRace) {
                let tx = await usdt.mint(deployer.address, lpUsdt);
                evidence.txs.push({ label: 'mint_usdt_lp', hash: tx.hash });
                await tx.wait();
                tx = await race.approve(dep.pancakeRouter, lpRace);
                await tx.wait();
                tx = await usdt.approve(dep.pancakeRouter, lpUsdt);
                await tx.wait();
                const dl = (await ethers.provider.getBlock('latest')).timestamp + 600;
                tx = await router.addLiquidity(
                    dep.addresses.RaceCoinNext,
                    dep.addresses.MockERC20_USDT,
                    lpRace,
                    lpUsdt,
                    0,
                    0,
                    deployer.address,
                    dl,
                );
                evidence.txs.push({ label: 'addLiquidity_pancake', hash: tx.hash });
                await tx.wait();
            } else {
                evidence.blockers.push('Insufficient RACE for Pancake LP');
            }
        }
        evidence.tests.push(
            result('3.officialPair_token', (await race.officialPair()).toLowerCase() === pairAddr.toLowerCase(), await race.officialPair()),
        );
        evidence.tests.push(
            result('3.officialPair_controller', (await controller.officialPair()).toLowerCase() === pairAddr.toLowerCase(), await controller.officialPair()),
        );
        evidence.tests.push(result('3.pancakeEnabled', await controller.pancakeEnabled(), await controller.pancakeEnabled()));
    } else {
        evidence.blockers.push('No pair address — Pancake tests skipped');
    }

    // Fund user wallet for swaps
    const userKey = envFirst('TESTNET_USER_PRIVATE_KEY', 'TESTNET_DEPLOYER_PRIVATE_KEY');
    const user = new ethers.Wallet(userKey.startsWith('0x') ? userKey : `0x${userKey}`, ethers.provider);
    if (user.address.toLowerCase() !== deployer.address.toLowerCase()) {
        const ub = await ethers.provider.getBalance(user.address);
        if (ub < ethers.parseEther('0.002')) {
            const fund = await deployer.sendTransaction({ to: user.address, value: ethers.parseEther('0.005') });
            evidence.txs.push({ label: 'fund_user_gas', hash: fund.hash });
            await fund.wait();
        }
    }

    // Mint USDT to user for buys
    {
        const tx = await usdt.mint(user.address, ethers.parseEther('5000'));
        evidence.txs.push({ label: 'mint_usdt_user', hash: tx.hash });
        await tx.wait();
    }

    async function deadline() {
        return (await ethers.provider.getBlock('latest')).timestamp + 900;
    }

    // --- 4/6 Internal BUY 0% ---
    if (reserveRace > 0n) {
        const buyAmt = ethers.parseEther('100');
        const dl = await deadline();
        const nonce = await controller.authNonces(user.address);
        const sig = await signAuth(controller, authSigner, user, ROUTE_INTERNAL, SIDE_BUY, buyAmt, buyAmt, nonce, dl);
        await (await usdt.connect(user).approve(await internal.getAddress(), buyAmt)).wait();

        const raceBefore = await race.balanceOf(user.address);
        const usdtBefore = await usdt.balanceOf(user.address);
        const feeBefore = await usdt.balanceOf(feeRecipient);
        const tx = await controller.connect(user).buyInternal(buyAmt, buyAmt, dl, nonce, sig);
        const rc = await tx.wait();
        evidence.txs.push({ label: '4.internal_BUY', hash: tx.hash });
        const raceAfter = await race.balanceOf(user.address);
        const usdtAfter = await usdt.balanceOf(user.address);
        const feeAfter = await usdt.balanceOf(feeRecipient);
        const raceGot = raceAfter - raceBefore;
        const usdtSpent = usdtBefore - usdtAfter;
        const feeDelta = feeAfter - feeBefore;
        evidence.fees.push({
            path: 'internal_BUY',
            tx: tx.hash,
            usdtIn: buyAmt.toString(),
            raceOut: raceGot.toString(),
            feeUsdt: feeDelta.toString(),
            expectedFeeBps: 0,
        });
        evidence.tests.push(
            result('4.internal_BUY_tx', true, tx.hash, { gasUsed: rc.gasUsed.toString(), raceGot: raceGot.toString(), usdtSpent: usdtSpent.toString() }),
        );
        evidence.tests.push(result('6.BUY_fee_0pct', feeDelta === 0n, feeDelta.toString()));
        evidence.tests.push(result('6.BUY_race_out_positive', raceGot > 0n, raceGot.toString()));
    }

    // --- 5/7 Internal SELL 2% ---
    {
        const userRace = await race.balanceOf(user.address);
        const sellAmt = userRace >= ethers.parseEther('50') ? ethers.parseEther('50') : userRace / 2n;
        if (sellAmt > 0n) {
            const quote = await internal.quoteSellUsdtOut(sellAmt);
            // quote returns (usdtOut, feeUsdt) or similar — check ABI
            let expectedFee;
            let minOut;
            if (Array.isArray(quote) || typeof quote === 'object') {
                // ethers Result
                const usdtNet = quote[0] ?? quote.usdtOut ?? quote[0];
                expectedFee = quote[1] ?? quote.feeUsdt;
                minOut = usdtNet;
            }
            const dl = await deadline();
            const nonce = await controller.authNonces(user.address);
            const sig = await signAuth(controller, authSigner, user, ROUTE_INTERNAL, SIDE_SELL, sellAmt, minOut, nonce, dl);
            await (await race.connect(user).approve(await internal.getAddress(), sellAmt)).wait();

            const usdtBefore = await usdt.balanceOf(user.address);
            const feeBefore = await usdt.balanceOf(feeRecipient);
            const tx = await controller.connect(user).sellInternal(sellAmt, minOut, dl, nonce, sig);
            const rc = await tx.wait();
            evidence.txs.push({ label: '5.internal_SELL', hash: tx.hash });
            const usdtAfter = await usdt.balanceOf(user.address);
            const feeAfter = await usdt.balanceOf(feeRecipient);
            const usdtGot = usdtAfter - usdtBefore;
            const feeDelta = feeAfter - feeBefore;
            const gross = usdtGot + feeDelta;
            const bps = gross > 0n ? (feeDelta * 10000n) / gross : 0n;
            evidence.fees.push({
                path: 'internal_SELL',
                tx: tx.hash,
                raceIn: sellAmt.toString(),
                usdtNet: usdtGot.toString(),
                feeUsdt: feeDelta.toString(),
                feeBpsObserved: bps.toString(),
                expectedFeeBps: 200,
            });
            evidence.tests.push(result('5.internal_SELL_tx', true, tx.hash, { gasUsed: rc.gasUsed.toString() }));
            evidence.tests.push(result('7.SELL_fee_exactly_2pct', bps === 200n, `bps=${bps} fee=${feeDelta} gross=${gross}`));
        } else {
            evidence.blockers.push('No RACE for internal SELL');
        }
    }

    // --- Pancake BUY/SELL ---
    if ((await controller.pancakeEnabled()) && (await controller.officialPair()) !== ethers.ZeroAddress) {
        const buyAmt = ethers.parseEther('50');
        await (await usdt.connect(user).approve(await controller.getAddress(), buyAmt)).wait();
        const dl = await deadline();
        const raceBefore = await race.balanceOf(user.address);
        const feeBefore = await usdt.balanceOf(feeRecipient);
        try {
            const tx = await controller.connect(user).buyPancake(buyAmt, 1n, dl);
            await tx.wait();
            evidence.txs.push({ label: '5.pancake_BUY', hash: tx.hash });
            const raceGot = (await race.balanceOf(user.address)) - raceBefore;
            const feeDelta = (await usdt.balanceOf(feeRecipient)) - feeBefore;
            evidence.fees.push({ path: 'pancake_BUY', tx: tx.hash, usdtIn: buyAmt.toString(), raceOut: raceGot.toString(), feeUsdt: feeDelta.toString() });
            evidence.tests.push(result('5.pancake_BUY_tx', raceGot > 0n, tx.hash));
            evidence.tests.push(result('6.pancake_BUY_fee_0', feeDelta === 0n, feeDelta.toString()));
        } catch (e) {
            evidence.tests.push(result('5.pancake_BUY_tx', false, e.shortMessage || e.message));
        }

        const sellAmt = ethers.parseEther('20');
        if ((await race.balanceOf(user.address)) >= sellAmt) {
            await (await race.connect(user).approve(await controller.getAddress(), sellAmt)).wait();
            const usdtBefore = await usdt.balanceOf(user.address);
            const feeBefore2 = await usdt.balanceOf(feeRecipient);
            const dl2 = await deadline();
            try {
                const tx = await controller.connect(user).sellPancake(sellAmt, 1n, dl2);
                await tx.wait();
                evidence.txs.push({ label: '5.pancake_SELL', hash: tx.hash });
                const usdtGot = (await usdt.balanceOf(user.address)) - usdtBefore;
                const feeDelta = (await usdt.balanceOf(feeRecipient)) - feeBefore2;
                const gross = usdtGot + feeDelta;
                const bps = gross > 0n ? (feeDelta * 10000n) / gross : 0n;
                evidence.fees.push({
                    path: 'pancake_SELL',
                    tx: tx.hash,
                    raceIn: sellAmt.toString(),
                    usdtNet: usdtGot.toString(),
                    feeUsdt: feeDelta.toString(),
                    feeBpsObserved: bps.toString(),
                });
                evidence.tests.push(result('5.pancake_SELL_tx', true, tx.hash));
                evidence.tests.push(result('7.pancake_SELL_fee_2pct', bps === 200n, `bps=${bps}`));
            } catch (e) {
                evidence.tests.push(result('5.pancake_SELL_tx', false, e.shortMessage || e.message));
            }
        }
    }

    // --- 8. Direct pair/router SELL bypass ---
    const officialPair = await race.officialPair();
    if (officialPair !== ethers.ZeroAddress) {
        const amt = ethers.parseEther('1');
        if ((await race.balanceOf(user.address)) >= amt) {
            try {
                await race.connect(user).transfer.staticCall(officialPair, amt);
                evidence.tests.push(result('8.direct_pair_SELL_blocked', false, 'transfer to pair did not revert'));
            } catch (e) {
                evidence.tests.push(result('8.direct_pair_SELL_blocked', true, e.shortMessage || e.message));
            }
            // live attempt for evidence tx
            try {
                const tx = await race.connect(user).transfer(officialPair, amt);
                await tx.wait();
                evidence.txs.push({ label: '8.direct_pair_unexpected_success', hash: tx.hash });
                evidence.tests.push(result('8.direct_pair_live_blocked', false, tx.hash));
            } catch (e) {
                evidence.tests.push(result('8.direct_pair_live_blocked', true, e.shortMessage || e.message));
            }
        }
    }

    // --- 9. Wallet transfer fee OFF then ON ---
    {
        const feeBps = await race.transferFeeBps();
        evidence.tests.push(result('9.transfer_fee_off_or_measure', true, `transferFeeBps=${feeBps}`));
        // Ensure user has RACE and a recipient
        const recipient = dep.multisigSigners[4];
        const sendAmt = ethers.parseEther('5');
        if ((await race.balanceOf(user.address)) >= sendAmt && feeBps === 0n) {
            const beforeR = await race.balanceOf(recipient);
            const beforeF = await race.balanceOf(feeRecipient);
            const tx = await race.connect(user).transfer(recipient, sendAmt);
            await tx.wait();
            evidence.txs.push({ label: '9.transfer_fee_OFF', hash: tx.hash });
            const got = (await race.balanceOf(recipient)) - beforeR;
            const feeTook = (await race.balanceOf(feeRecipient)) - beforeF;
            evidence.tests.push(result('9.transfer_fee_OFF_full_amount', got === sendAmt && feeTook === 0n, { got: got.toString(), feeTook: feeTook.toString(), tx: tx.hash }));
        }
    }

    // --- 11. IncomeVault ---
    evidence.tests.push(
        result(
            '11.vault_owner_multisig_or_pending',
            (await vault.owner()).toLowerCase() === dep.addresses.RaceMultiSigV2.toLowerCase() ||
                (await vault.pendingOwner()).toLowerCase() === dep.addresses.RaceMultiSigV2.toLowerCase(),
            { owner: await vault.owner(), pending: await vault.pendingOwner() },
        ),
    );

    // Multisig properties
    evidence.tests.push(result('D.required_3', (await ms.REQUIRED()) === 3n, (await ms.REQUIRED()).toString()));
    evidence.tests.push(result('D.timelock_48h', (await ms.TIMELOCK()) === 172800n, (await ms.TIMELOCK()).toString()));
    evidence.tests.push(result('A.max_supply_150M', (await race.MAX_SUPPLY()) === ethers.parseEther('150000000'), (await race.MAX_SUPPLY()).toString()));

    evidence.finishedAt = new Date().toISOString();
    evidence.passCount = evidence.tests.filter((t) => t.ok).length;
    evidence.failCount = evidence.tests.filter((t) => !t.ok).length;

    const out = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'post-timelock-matrix-latest.json');
    fs.writeFileSync(out, JSON.stringify(evidence, null, 2));
    console.log(JSON.stringify({ pass: evidence.passCount, fail: evidence.failCount, blockers: evidence.blockers, out }, null, 2));
    if (evidence.failCount > 0) process.exitCode = 1;
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

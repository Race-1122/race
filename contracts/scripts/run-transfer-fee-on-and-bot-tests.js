/**
 * After setFeeBps(100) + antibot/cooldown executed: prove transfer fee ON + cooldown/bot.
 * Chain 97 / .env.testnet only.
 */
const fs = require('fs');
const path = require('path');
const { ethers } = require('hardhat');
const { loadTestnetEnvOnly, envFirst } = require('./lib/loadContractsEnv');

loadTestnetEnvOnly();

function result(name, ok, detail, extra = {}) {
    return { name, ok: !!ok, detail, ...extra, at: new Date().toISOString() };
}

async function main() {
    const net = await ethers.provider.getNetwork();
    if (Number(net.chainId) !== 97) throw new Error('STOP: chainId != 97');

    const dep = JSON.parse(
        fs.readFileSync(path.join(__dirname, '..', 'deployments', 'bscTestnet', 'full-ecosystem-latest.json'), 'utf8'),
    );
    const evidence = { chainId: 97, startedAt: new Date().toISOString(), tests: [], txs: [] };

    const [deployer] = await ethers.getSigners();
    const race = await ethers.getContractAt('RaceCoin', dep.addresses.RaceCoinNext);
    const userKey = envFirst('TESTNET_USER_PRIVATE_KEY', 'TESTNET_DEPLOYER_PRIVATE_KEY');
    const user = new ethers.Wallet(userKey.startsWith('0x') ? userKey : `0x${userKey}`, ethers.provider);
    const recipient = dep.multisigSigners[3];
    const feeRecipient = dep.feeRecipient;

    const feeBps = await race.transferFeeBps();
    evidence.tests.push(result('9.transferFeeBps_on', feeBps === 100n, feeBps.toString()));

    const sendAmt = ethers.parseEther('10');
    if ((await race.balanceOf(user.address)) < sendAmt) {
        // try deployer transfer if fee-exempt or fee on
        if ((await race.balanceOf(deployer.address)) >= sendAmt) {
            const tx = await race.connect(deployer).transfer(user.address, sendAmt);
            evidence.txs.push({ label: 'fund_user_race', hash: tx.hash });
            await tx.wait();
        }
    }

    if ((await race.balanceOf(user.address)) >= sendAmt && feeBps === 100n) {
        const beforeR = await race.balanceOf(recipient);
        const beforeF = await race.balanceOf(feeRecipient);
        const tx = await race.connect(user).transfer(recipient, sendAmt);
        await tx.wait();
        evidence.txs.push({ label: '9.transfer_fee_ON', hash: tx.hash });
        const got = (await race.balanceOf(recipient)) - beforeR;
        const feeTook = (await race.balanceOf(feeRecipient)) - beforeF;
        const expectedFee = (sendAmt * 100n) / 10000n;
        evidence.tests.push(
            result('9.transfer_fee_ON_1pct', feeTook === expectedFee && got === sendAmt - expectedFee, {
                got: got.toString(),
                feeTook: feeTook.toString(),
                expectedFee: expectedFee.toString(),
                tx: tx.hash,
            }),
        );
    } else {
        evidence.tests.push(result('9.transfer_fee_ON_1pct', false, 'insufficient balance or fee not on'));
    }

    evidence.tests.push(result('10.antiBotEnabled', await race.antiBotEnabled(), await race.antiBotEnabled()));
    evidence.tests.push(
        result('10.minTradeInterval_30', (await race.minTradeInterval()) === 30n, (await race.minTradeInterval()).toString()),
    );
    evidence.tests.push(
        result('10.circuitMaxTrips_3', (await race.circuitMaxTrips()) === 3n, (await race.circuitMaxTrips()).toString()),
    );

    // Cooldown: two rapid controller pancake sells or pair-touching trades if possible
    const controller = await ethers.getContractAt('RaceSwapController', dep.addresses.RaceSwapController);
    if ((await controller.pancakeEnabled()) && (await race.balanceOf(user.address)) > ethers.parseEther('2')) {
        const amt = ethers.parseEther('1');
        await (await race.connect(user).approve(await controller.getAddress(), amt * 2n)).wait();
        const dl = (await ethers.provider.getBlock('latest')).timestamp + 900;
        try {
            const tx1 = await controller.connect(user).sellPancake(amt, 1n, dl);
            await tx1.wait();
            evidence.txs.push({ label: '10.cooldown_sell1', hash: tx1.hash });
            try {
                await controller.connect(user).sellPancake(amt, 1n, dl);
                evidence.tests.push(result('10.cooldown_second_sell_blocked', false, 'second sell did not revert'));
            } catch (e) {
                evidence.tests.push(result('10.cooldown_second_sell_blocked', /cooldown|RACE:/i.test(String(e.message)), e.shortMessage || e.message));
            }
        } catch (e) {
            evidence.tests.push(result('10.cooldown_sell1', false, e.shortMessage || e.message));
        }
    }

    evidence.finishedAt = new Date().toISOString();
    evidence.passCount = evidence.tests.filter((t) => t.ok).length;
    evidence.failCount = evidence.tests.filter((t) => !t.ok).length;
    const out = path.join(__dirname, '..', 'deployments', 'bscTestnet', 'fee-bot-matrix-latest.json');
    fs.writeFileSync(out, JSON.stringify(evidence, null, 2));
    console.log(JSON.stringify({ pass: evidence.passCount, fail: evidence.failCount, out }, null, 2));
    if (evidence.failCount > 0) process.exitCode = 1;
}

main().catch((e) => {
    console.error(e.message || e);
    process.exit(1);
});

const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('Internal-only mode + future Pancake USDT fee prep', function () {
    const E = (v) => ethers.parseEther(String(v));
    const PRICE = E(1);
    const ROUTE_INTERNAL = 1;
    const SIDE_BUY = 1;
    const SIDE_SELL = 2;

    async function throughMs(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const s of signers.slice(0, 3)) await ms.connect(s).confirmOperation(id);
        // V2 timelock
        const op = await ms.getOperation(id);
        if (op.eta && op.eta > 0n) {
            const now = BigInt((await ethers.provider.getBlock('latest')).timestamp);
            if (op.eta > now) await time.increaseTo(op.eta);
        }
        await ms.connect(signers[0]).executeOperation(id);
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
        return signer.signTypedData(domain, types, {
            user: user.address,
            route,
            side,
            amount,
            minOut,
            nonce,
            deadline,
            authEpoch: epoch,
        });
    }

    async function deploy() {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const feeWallet = signers[6];
        const authSigner = signers[7];
        const otherFee = signers[8];

        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);
        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            voters[0].address,
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            PRICE,
        );
        const factory = await (await ethers.getContractFactory('RaceGatewayMockFactory')).deploy();
        const pair = await (await ethers.getContractFactory('RaceGatewayMockPair')).deploy(
            await race.getAddress(),
            await usdt.getAddress(),
        );
        await factory.setPair(await pair.getAddress());
        const router = await (await ethers.getContractFactory('RaceGatewayMockRouter')).deploy(
            await factory.getAddress(),
            await pair.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
        );
        const controller = await (await ethers.getContractFactory('RaceSwapController')).deploy(
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            await internal.getAddress(),
            await router.getAddress(),
            feeWallet.address,
            authSigner.address,
        );

        const token = await race.getAddress();
        const ctl = await controller.getAddress();
        const vault = await internal.getAddress();

        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setTradingController', [ctl]));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('setExecutor', [ctl]));
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMs(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setTradeGateway', [ctl]));
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setFeeExempt', [ctl, true]));
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setFeeExempt', [vault, true]));
        await throughMs(ms, voters, ctl, controller.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress()]));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('setAntiBotEnabled', [false]));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('setFeeRecipient', [feeWallet.address]));
        await throughMs(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address, vault],
                [E(500000), E(20000), E(50000)],
            ]),
        );
        await usdt.mint(await pair.getAddress(), E(1000000));
        await usdt.mint(user.address, E(10000));
        await usdt.mint(vault, E(50000));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('syncReservesFromBalances', []));
        await usdt.connect(user).approve(ctl, ethers.MaxUint256);
        await usdt.connect(user).approve(vault, ethers.MaxUint256);
        await race.connect(user).approve(ctl, ethers.MaxUint256);
        await race.connect(user).approve(vault, ethers.MaxUint256);

        return { voters, ms, user, feeWallet, otherFee, authSigner, race, usdt, internal, pair, router, controller };
    }

    async function dl() {
        return BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
    }

    it('1-2 Internal BUY/SELL work; reserves move correctly; pancake stays off', async function () {
        const env = await deploy();
        expect(await env.controller.pancakeEnabled()).to.equal(false);
        const deadline = await dl();
        const buyAmt = E(50);
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            buyAmt,
            buyAmt,
            nonce,
            deadline,
        );
        const rUsdt0 = await env.internal.reserveUsdt();
        const rRace0 = await env.internal.reserveRace();
        await env.controller.connect(env.user).buyInternal(buyAmt, buyAmt, deadline, nonce, sig);
        expect(await env.internal.reserveUsdt()).to.equal(rUsdt0 + buyAmt);
        expect(await env.internal.reserveRace()).to.equal(rRace0 - buyAmt);

        await expect(env.controller.connect(env.user).buyPancake(E(1), E(1), deadline)).to.be.revertedWith(
            'RSC: pancake off',
        );
        await expect(env.controller.connect(env.user).sellPancake(E(1), E(1), deadline)).to.be.revertedWith(
            'RSC: pancake off',
        );

        const sellAmt = E(20);
        const sellNonce = await env.controller.authNonces(env.user.address);
        const sellSig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_SELL,
            sellAmt,
            E(19),
            sellNonce,
            deadline,
        );
        const rUsdt1 = await env.internal.reserveUsdt();
        await env.controller.connect(env.user).sellInternal(sellAmt, E(19), deadline, sellNonce, sellSig);
        // Internal SELL: gross 20, fee 2%, net 19.6 — reserves drop by gross USDT out+fee = 20
        expect(await env.internal.reserveUsdt()).to.equal(rUsdt1 - sellAmt);
        expect(await env.internal.SELL_FEE_BPS()).to.equal(200n);
    });

    it('4 DEX fee settings are Multisig-only; fee config does not enable pancake', async function () {
        const env = await deploy();
        await expect(env.controller.connect(env.user).setPancakeSellFeeBps(300)).to.be.revertedWith('RSC: not multisig');
        await expect(env.controller.connect(env.user).setFeeRecipient(env.otherFee.address)).to.be.revertedWith(
            'RSC: not multisig',
        );
        await expect(env.controller.connect(env.user).setPancakeEnabled(true)).to.be.revertedWith('RSC: not multisig');

        const ctl = await env.controller.getAddress();
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setPancakeSellFeeBps', [300]));
        expect(await env.controller.pancakeSellFeeBps()).to.equal(300n);
        expect(await env.controller.pancakeEnabled()).to.equal(false);

        await expect(
            throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setPancakeSellFeeBps', [1001])),
        ).to.be.reverted;

        // Internal fee unchanged
        expect(await env.internal.SELL_FEE_BPS()).to.equal(200n);
        expect(await env.internal.swapFeeBps()).to.equal(200n);
    });

    it('5-7 Future DEX fee in USDT to recipient; failed path reverts; internal unaffected', async function () {
        const env = await deploy();
        const ctl = await env.controller.getAddress();
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setPancakeSellFeeBps', [200]));
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setFeeRecipient', [env.otherFee.address]));
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setPancakeEnabled', [true]));

        const deadline = await dl();
        const feeBefore = await env.usdt.balanceOf(env.otherFee.address);
        const userBefore = await env.usdt.balanceOf(env.user.address);
        await env.controller.connect(env.user).sellPancake(E(1000), E(98), deadline);
        expect(await env.usdt.balanceOf(env.otherFee.address) - feeBefore).to.equal(E(2));
        expect(await env.usdt.balanceOf(env.user.address) - userBefore).to.equal(E(98));

        // Internal still 2% locked independently
        expect(await env.internal.SELL_FEE_BPS()).to.equal(200n);

        // Slippage / impossible min reverts entire pancake sell
        await expect(env.controller.connect(env.user).sellPancake(E(10), E(1000000), deadline)).to.be.reverted;
    });

    it('8 Direct pair/router bypass prevented when tradeGateway set', async function () {
        const env = await deploy();
        await expect(env.race.connect(env.user).transfer(await env.pair.getAddress(), E(1))).to.be.revertedWith(
            'R',
        );
    });

    it('9 Changing pancake fee does not alter InternalSwap reserves or fee', async function () {
        const env = await deploy();
        const ctl = await env.controller.getAddress();
        const r0 = await env.internal.getReserves();
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setPancakeSellFeeBps', [500]));
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('setPancakeEnabled', [false]));
        const r1 = await env.internal.getReserves();
        expect(r1[0]).to.equal(r0[0]);
        expect(r1[1]).to.equal(r0[1]);
        expect(await env.internal.SELL_FEE_BPS()).to.equal(200n);
        expect(await env.controller.pancakeEnabled()).to.equal(false);
    });

    it('unpause does not auto-enable Pancake', async function () {
        const env = await deploy();
        const ctl = await env.controller.getAddress();
        // V2: pause() must go through emergency submit, not timelocked call
        const pauseId = await env.ms.connect(env.voters[0]).submitEmergencyPause.staticCall(ctl);
        await env.ms.connect(env.voters[0]).submitEmergencyPause(ctl);
        for (const s of env.voters.slice(0, 3)) await env.ms.connect(s).confirmOperation(pauseId);
        await env.ms.connect(env.voters[0]).executeOperation(pauseId);
        expect(await env.controller.pancakeEnabled()).to.equal(false);

        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('unpause', []));
        expect(await env.race.tradingMode()).to.equal(0n);
        expect(await env.controller.pancakeEnabled()).to.equal(false);
    });
});

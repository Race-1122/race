const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceCoin anti-bot', function () {
    const E = (value) => ethers.parseEther(value);

    async function throughMultisig(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(signers[0]).executeOperation(id);
    }

    async function deploy() {
        const signers = await ethers.getSigners();
        const [s0, s1, s2, s3, s4, user, other, stranger] = signers;
        const voters = [s0, s1, s2, s3, s4];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((signer) => signer.address));
        const Race = await ethers.getContractFactory('RaceCoin');
        const race = await Race.deploy(await ms.getAddress());
        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const pair = await Pair.deploy(await race.getAddress(), await usdt.getAddress());
        await factory.setPair(await pair.getAddress());
        const token = await race.getAddress();
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address, other.address],
                [E('500000'), E('1000'), E('1000')],
            ]),
        );
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        const Gateway = await ethers.getContractFactory('RaceDirectSellGateway');
        const gateway = await Gateway.deploy();
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setTradeGateway', [await gateway.getAddress()]),
        );
        return { voters, user, other, stranger, race, usdt, pair, ms, gateway };
    }

    async function sellViaGateway(env, from, amount) {
        await env.race.connect(from).approve(await env.gateway.getAddress(), amount);
        await env.gateway.connect(from).sell(await env.race.getAddress(), await env.pair.getAddress(), amount);
    }

    async function enable(env, patch = {}) {
        const limits = {
            enabled: true,
            maxBuysPerBlock: 5,
            maxSellsPerBlock: 5,
            maxTradesPerWindow: 10,
            tradeWindow: 3600,
            maxBuyVolumePerWindow: E('1000000'),
            maxSellVolumePerWindow: E('1000000'),
            minBuyAmount: 0,
            maxBuyAmount: E('1000000'),
            minSellAmount: 0,
            maxSellAmount: E('1000000'),
            ...patch,
        };
        await throughMultisig(
            env.ms,
            env.voters,
            await env.race.getAddress(),
            env.race.interface.encodeFunctionData('setTradeLimits', [
                limits.enabled,
                limits.maxBuysPerBlock,
                limits.maxSellsPerBlock,
                limits.maxTradesPerWindow,
                limits.tradeWindow,
                limits.maxBuyVolumePerWindow,
                limits.maxSellVolumePerWindow,
                limits.minBuyAmount,
                limits.maxBuyAmount,
                limits.minSellAmount,
                limits.maxSellAmount,
            ]),
        );
    }

    it('1. a normal buy succeeds', async function () {
        const env = await deploy();
        await enable(env);
        const before = await env.race.balanceOf(env.user.address);
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('10'));
        expect(await env.race.balanceOf(env.user.address)).to.equal(before + E('10'));
    });

    it('2. a normal sell succeeds', async function () {
        const env = await deploy();
        await enable(env);
        const before = await env.race.balanceOf(await env.pair.getAddress());
        await sellViaGateway(env, env.user, E('10'));
        expect(await env.race.balanceOf(await env.pair.getAddress())).to.equal(before + E('10'));
    });

    it('2b. unset gateway blocks direct pair sell (fail-closed)', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((s) => s.address));
        const Race = await ethers.getContractFactory('RaceCoin');
        const race = await Race.deploy(await ms.getAddress());
        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const pair = await Pair.deploy(await race.getAddress(), await usdt.getAddress());
        await factory.setPair(await pair.getAddress());
        const token = await race.getAddress();
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [[user.address], [E('1000')]]),
        );
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await expect(race.connect(user).transfer(await pair.getAddress(), E('10'))).to.be.revertedWith(
            'R',
        );
    });

    it('3. excessive same-block buys revert and do not blacklist', async function () {
        const env = await deploy();
        await enable(env, { maxBuysPerBlock: 1 });
        await expect(env.pair.deliverTwice(await env.race.getAddress(), env.user.address, E('1'))).to.be.revertedWith(
            'R',
        );
        expect(await env.race.isBlackListed(env.user.address)).to.equal(false);
    });

    it('4. excessive rolling-window trades revert', async function () {
        const env = await deploy();
        await enable(env, { maxTradesPerWindow: 2, tradeWindow: 3600 });
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'));
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'));
        await expect(env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'))).to.be.revertedWith(
            'R',
        );
    });

    it('5. repeated small buys cannot bypass the volume limit', async function () {
        const env = await deploy();
        await enable(env, { maxBuyAmount: E('100'), maxBuyVolumePerWindow: E('25'), maxTradesPerWindow: 0 });
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('10'));
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('10'));
        await expect(env.pair.deliver(await env.race.getAddress(), env.user.address, E('10'))).to.be.revertedWith(
            'R',
        );
    });

    it('6. a buy above the configured maximum reverts', async function () {
        const env = await deploy();
        await enable(env, { maxBuyAmount: E('50') });
        await expect(env.pair.deliver(await env.race.getAddress(), env.user.address, E('51'))).to.be.revertedWith(
            'R',
        );
    });

    it('7. a sell above the configured maximum reverts', async function () {
        const env = await deploy();
        await enable(env, { maxSellAmount: E('50') });
        await env.race.connect(env.user).approve(await env.gateway.getAddress(), E('51'));
        await expect(
            env.gateway.connect(env.user).sell(await env.race.getAddress(), await env.pair.getAddress(), E('51')),
        ).to.be.revertedWith('R');
    });

    it('8. a rate-limited wallet can trade after the window', async function () {
        const env = await deploy();
        await enable(env, { maxTradesPerWindow: 1, tradeWindow: 3600 });
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'));
        await expect(env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'))).to.be.revertedWith(
            'R',
        );
        await time.increase(3601);
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'));
    });

    it('9. one wallet does not change another wallet counter', async function () {
        const env = await deploy();
        await enable(env, { maxTradesPerWindow: 1, tradeWindow: 3600 });
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('1'));
        await env.pair.deliver(await env.race.getAddress(), env.other.address, E('1'));
    });

    it('10. a random address cannot modify limits', async function () {
        const env = await deploy();
        await expect(
            env.race.connect(env.stranger).setTradeLimits(true, 1, 1, 1, 60, 1, 1, 0, 1, 0, 1),
        ).to.be.revertedWith('R');
        await expect(
            env.race.connect(env.voters[0]).setTradeLimits(true, 1, 1, 1, 60, 1, 1, 0, 1, 0, 1),
        ).to.be.revertedWith('R');
    });

    it('11. multisig can modify limits', async function () {
        const env = await deploy();
        await enable(env, { maxBuysPerBlock: 3, tradeWindow: 120 });
        expect(await env.race.antiBotEnabled()).to.equal(true);
        expect(await env.race.maxBuysPerBlock()).to.equal(3);
        expect(await env.race.tradeWindow()).to.equal(120);
    });

    it('12. wallet-to-wallet transfers stay open while trade limits are on', async function () {
        const env = await deploy();
        await enable(env, { maxBuysPerBlock: 1, maxSellsPerBlock: 1, maxTradesPerWindow: 1 });
        await expect(env.race.connect(env.user).transfer(env.other.address, E('5'))).to.emit(env.race, 'Transfer');
    });

    it('zero limits do not revert and an EOA cannot be the multisig', async function () {
        const env = await deploy();
        await throughMultisig(
            env.ms,
            env.voters,
            await env.race.getAddress(),
            env.race.interface.encodeFunctionData('setTradeLimits', [true, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
        );
        await env.pair.deliver(await env.race.getAddress(), env.user.address, E('10'));
        const Race = await ethers.getContractFactory('RaceCoin');
        await expect(Race.deploy(env.stranger.address)).to.be.revertedWith('R');
    });
});

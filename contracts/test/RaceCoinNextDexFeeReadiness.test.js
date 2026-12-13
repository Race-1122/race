const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceCoin future DEX fee readiness', function () {
    const E = (v) => ethers.parseEther(String(v));

    async function throughMs(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const s of signers.slice(0, 3)) await ms.connect(s).confirmOperation(id);
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(signers[0]).executeOperation(id);
    }

    async function deploy() {
        const accounts = await ethers.getSigners();
        const voters = accounts.slice(0, 5);
        const user = accounts[5];
        const treasury = accounts[6];
        const stranger = accounts[7];
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);
        const gateway = await (await ethers.getContractFactory('DexFeeGatewayStub')).deploy();
        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            voters[0].address,
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            E(1),
        );
        return { voters, user, treasury, stranger, ms, race, usdt, gateway, internal };
    }

    it('1 DEX fee defaults disabled; buy/sellFeeBps are pancake fee config slots', async function () {
        const env = await deploy();
        expect(await env.race.dexFeeEnabled()).to.equal(false);
        expect(await env.race.buyFeeBps()).to.equal(0n);
        expect(await env.race.sellFeeBps()).to.equal(0n);
        expect(await env.race.dexFeeRecipient()).to.equal(ethers.ZeroAddress);
        expect(await env.race.dexFeeGateway()).to.equal(ethers.ZeroAddress);
    });

    it('2-4 Only Multisig updates fees; invalid bps rejected; stranger blocked', async function () {
        const env = await deploy();
        const token = await env.race.getAddress();
        await expect(env.race.connect(env.stranger).setFutureFeeConfig(100, 200)).to.be.revertedWith(
            'R',
        );
        await expect(
            env.race.connect(env.stranger).setDexFeeConfig(true, env.treasury.address, ethers.ZeroAddress),
        ).to.be.revertedWith('R');
        await expect(
            throughMs(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setFutureFeeConfig', [1001, 0])),
        ).to.be.reverted;

        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFutureFeeConfig', [0, 200]),
        );
        expect(await env.race.sellFeeBps()).to.equal(200n);
        expect(await env.race.dexFeeEnabled()).to.equal(false);
    });

    it('5-7 Token can hold USDT; Multisig withdraws to dexFeeRecipient only; cannot over-withdraw', async function () {
        const env = await deploy();
        const token = await env.race.getAddress();
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setQuoteToken', [await env.usdt.getAddress()]),
        );
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setDexFeeConfig', [
                true,
                env.treasury.address,
                ethers.ZeroAddress,
            ]),
        );
        expect(await env.race.dexFeeEnabled()).to.equal(true);
        expect(await env.race.dexFeeRecipient()).to.equal(env.treasury.address);

        await env.usdt.mint(token, E(500));
        expect(await env.usdt.balanceOf(token)).to.equal(E(500));

        await expect(env.race.connect(env.stranger).withdrawDexFeeUsdt(E(1))).to.be.revertedWith('R');
        await expect(
            throughMs(env.ms, env.voters, token, env.race.interface.encodeFunctionData('withdrawDexFeeUsdt', [E(501)])),
        ).to.be.reverted;

        const before = await env.usdt.balanceOf(env.treasury.address);
        await throughMs(env.ms, env.voters, token, env.race.interface.encodeFunctionData('withdrawDexFeeUsdt', [E(200)]));
        expect(await env.usdt.balanceOf(env.treasury.address)).to.equal(before + E(200));
        expect(await env.usdt.balanceOf(token)).to.equal(E(300));
    });

    it('Gateway acknowledge records deposit; stranger cannot ack', async function () {
        const env = await deploy();
        const token = await env.race.getAddress();
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setQuoteToken', [await env.usdt.getAddress()]),
        );
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setDexFeeConfig', [
                false,
                env.treasury.address,
                await env.gateway.getAddress(),
            ]),
        );
        await env.usdt.mint(token, E(50));
        await expect(env.race.connect(env.stranger).acknowledgeDexFeeDeposit(E(50))).to.be.reverted;
        await expect(env.gateway.acknowledge(token, E(50)))
            .to.emit(env.race, 'DexFeeUsdtDeposited')
            .withArgs(await env.gateway.getAddress(), E(50));
    });

    it('8-9 Existing transfer fee defaults unchanged; InternalSwap 2% SELL fee unchanged', async function () {
        const env = await deploy();
        expect(await env.race.transferFeeBps()).to.equal(0n);
        expect(await env.internal.SELL_FEE_BPS()).to.equal(200n);
        expect(await env.internal.BUY_FEE_BPS()).to.equal(0n);

        const token = await env.race.getAddress();
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setQuoteToken', [await env.usdt.getAddress()]),
        );
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setDexFeeConfig', [
                true,
                env.treasury.address,
                ethers.ZeroAddress,
            ]),
        );
        await throughMs(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFutureFeeConfig', [0, 500]),
        );
        expect(await env.internal.SELL_FEE_BPS()).to.equal(200n);
        expect(await env.internal.swapFeeBps()).to.equal(200n);
    });
});

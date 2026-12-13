const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceInternalSwap liquidity — admin deposit / Multisig withdraw', function () {
    const E = (v) => ethers.parseEther(String(v));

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
        const voters = signers.slice(0, 5);
        const owner = signers[5]; // deploy-owner / admin
        const stranger = signers[6];
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(
            voters.map((s) => s.address),
        );
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);
        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            owner.address, // admin = deploy owner
            await ms.getAddress(), // withdraw = Multisig only
            await race.getAddress(),
            await usdt.getAddress(),
            E(1),
        );
        const token = await race.getAddress();
        const vault = await internal.getAddress();

        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transfer', [owner.address, E(50_000)]),
        );
        await usdt.mint(owner.address, E(50_000));
        await race.connect(owner).approve(vault, ethers.MaxUint256);
        await usdt.connect(owner).approve(vault, ethers.MaxUint256);

        return { voters, owner, stranger, ms, race, usdt, internal, vault };
    }

    it('addLiquidity: only deploy-owner; both sides required; unequal amounts OK', async function () {
        const env = await deploy();

        await expect(env.internal.connect(env.stranger).addLiquidity(E(100), E(200))).to.be.revertedWith(
            'RaceInternalSwap: not admin',
        );
        await expect(env.internal.connect(env.owner).addLiquidity(E(100), 0)).to.be.revertedWith(
            'RaceInternalSwap: zero amount',
        );

        await env.internal.connect(env.owner).addLiquidity(E(1000), E(2500));
        expect(await env.internal.reserveRace()).to.equal(E(1000));
        expect(await env.internal.reserveUsdt()).to.equal(E(2500));
    });

    it('stranger cannot deposit / depositBoth either', async function () {
        const env = await deploy();
        await expect(env.internal.connect(env.stranger).deposit(await env.usdt.getAddress(), E(1))).to.be.revertedWith(
            'RaceInternalSwap: not admin',
        );
        await expect(env.internal.connect(env.stranger).depositBoth(E(1), E(1))).to.be.revertedWith(
            'RaceInternalSwap: not admin',
        );
    });

    it('withdrawLiquidity: only Multisig after 3-of-5; owner cannot; can empty all', async function () {
        const env = await deploy();
        await env.internal.connect(env.owner).addLiquidity(E(1000), E(2000));

        await expect(
            env.internal.connect(env.owner).withdrawLiquidity(E(100), E(100), env.owner.address, 'owner-try'),
        ).to.be.revertedWith('RaceInternalSwap: not multisig');

        await expect(
            env.internal.connect(env.stranger).withdrawLiquidity(E(100), E(100), env.stranger.address, 'hack'),
        ).to.be.revertedWith('RaceInternalSwap: not multisig');

        const dest = env.voters[0].address;
        await throughMultisig(
            env.ms,
            env.voters,
            env.vault,
            env.internal.interface.encodeFunctionData('withdrawLiquidity', [
                ethers.MaxUint256,
                ethers.MaxUint256,
                dest,
                'empty-reserves',
            ]),
        );

        expect(await env.internal.reserveRace()).to.equal(0n);
        expect(await env.internal.reserveUsdt()).to.equal(0n);
        expect(await env.race.balanceOf(dest)).to.equal(E(1000));
        expect(await env.usdt.balanceOf(dest)).to.equal(E(2000));
    });
});

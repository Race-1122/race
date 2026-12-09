const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('Race bot protection — temp restrict + circuit (no balance freeze)', function () {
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
        const user = signers[5];
        const other = signers[6];
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);
        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            voters[0].address,
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            E(1),
        );
        const token = await race.getAddress();
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [user.address, other.address, await internal.getAddress()],
                [E(10000), E(10000), E(50000)],
            ]),
        );
        await usdt.mint(user.address, E(10000));
        await usdt.mint(other.address, E(10000));
        await usdt.mint(await internal.getAddress(), E(50000));
        await throughMultisig(
            ms,
            voters,
            await internal.getAddress(),
            internal.interface.encodeFunctionData('syncReservesFromBalances', []),
        );
        await throughMultisig(
            ms,
            voters,
            await internal.getAddress(),
            internal.interface.encodeFunctionData('setSystemUser', [user.address, true]),
        );
        await throughMultisig(
            ms,
            voters,
            await internal.getAddress(),
            internal.interface.encodeFunctionData('setSystemUser', [other.address, true]),
        );
        await usdt.connect(user).approve(await internal.getAddress(), ethers.MaxUint256);
        await usdt.connect(other).approve(await internal.getAddress(), ethers.MaxUint256);
        await race.connect(user).approve(await internal.getAddress(), ethers.MaxUint256);
        return { voters, ms, user, other, race, usdt, internal };
    }

    it('repeated swaps: temp restrict, no permanent auto-lock, no balance freeze', async function () {
        const env = await deploy();
        await env.internal.connect(env.user).swapBuy(E(1), E(1));
        const raceBal = await env.race.balanceOf(env.user.address);
        const usdtBal = await env.usdt.balanceOf(env.user.address);

        await expect(env.internal.connect(env.user).swapBuy(E(1), E(1))).to.be.revertedWith(
            'RaceInternalSwap: temp restricted',
        );
        expect(await env.internal.isAutoLocked(env.user.address)).to.equal(false);
        expect(await env.internal.isTemporarilyRestricted(env.user.address)).to.equal(true);
        expect(await env.race.balanceOf(env.user.address)).to.equal(raceBal);
        expect(await env.usdt.balanceOf(env.user.address)).to.equal(usdtBal);

        // Innocent other wallet still works (false-positive isolation)
        await env.internal.connect(env.other).swapBuy(E(1), E(1));
        expect(await env.race.balanceOf(env.other.address)).to.be.gt(E(10000));
    });

    it('restriction expires after configured duration', async function () {
        const env = await deploy();
        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('setTempRestrictSeconds', [60]),
        );
        await env.internal.connect(env.user).swapBuy(E(1), E(1));
        await expect(env.internal.connect(env.user).swapBuy(E(1), E(1))).to.be.reverted;
        expect(await env.internal.isTemporarilyRestricted(env.user.address)).to.equal(true);

        await time.increase(61);
        expect(await env.internal.isTemporarilyRestricted(env.user.address)).to.equal(false);
        await env.internal.connect(env.user).swapBuy(E(1), E(1));
    });

    it('circuit breaker trips and Multisig recovers without blacklisting', async function () {
        const env = await deploy();
        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('setAntiBotConfig', [1, 3600, 1, 5]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('setCircuitConfig', [3600, 1]),
        );
        await env.internal.connect(env.user).swapBuy(E(1), E(1)); // window max 1 → circuit
        expect(await env.internal.circuitBroken()).to.equal(true);

        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('clearCircuitBreaker', []),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('setPaused', [false]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('releaseTempRestriction', [env.user.address]),
        );
        expect(await env.internal.circuitBroken()).to.equal(false);
        await env.internal.connect(env.user).swapBuy(E(1), E(1));
        expect(await env.race.isBlackListed(env.user.address)).to.equal(false);
    });

    it('permanent blacklist remains Multisig-only', async function () {
        const env = await deploy();
        await expect(env.race.connect(env.user).addBlackList(env.other.address)).to.be.revertedWith(
            'R',
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.race.getAddress(),
            env.race.interface.encodeFunctionData('addBlackList', [env.other.address]),
        );
        expect(await env.race.isBlackListed(env.other.address)).to.equal(true);
    });
});

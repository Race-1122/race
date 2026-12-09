const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceIncomeModule', function () {
    const E = (value) => ethers.parseEther(String(value));

    async function throughMultisig(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(signers[0]).executeOperation(id);
        return id;
    }

    async function deploy() {
        const accounts = await ethers.getSigners();
        const voters = accounts.slice(0, 5);
        const poster = accounts[5];
        const user = accounts[6];
        const other = accounts[7];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((signer) => signer.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const module = await (await ethers.getContractFactory('RaceIncomeModule')).deploy(
            await ms.getAddress(),
            await race.getAddress(),
        );
        await throughMultisig(
            ms,
            voters,
            await race.getAddress(),
            race.interface.encodeFunctionData('setIncomeModule', [await module.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            await module.getAddress(),
            module.interface.encodeFunctionData('setPoster', [poster.address, true]),
        );
        return { voters, poster, user, other, ms, race, module };
    }

    it('credits several incomes on the same day and later days, then withdraws twice', async function () {
        const env = await deploy();
        const token = await env.race.getAddress();
        await env.module.connect(env.poster).creditIncome(env.user.address, 2, E(3), ethers.id('day1-ref'));
        await env.module.connect(env.poster).creditIncome(env.user.address, 1, E(4), ethers.id('day1-stake'));
        await env.module.connect(env.poster).creditIncome(env.user.address, 3, E(1), ethers.id('day1-roi'));
        expect(await env.module.availableBalance(env.user.address)).to.equal(E(8));

        await time.increase(24 * 60 * 60);
        await env.module.connect(env.poster).creditIncome(env.user.address, 4, E(2), ethers.id('day2-lead'));
        await env.module.connect(env.poster).creditIncome(env.user.address, 5, E(2), ethers.id('day2-royalty'));
        await env.module.connect(env.poster).creditIncome(env.user.address, 6, E(1), ethers.id('day2-other'));
        expect(await env.module.availableBalance(env.user.address)).to.equal(E(13));

        const before = await env.race.balanceOf(env.user.address);
        await expect(env.module.connect(env.user).withdraw(E(10), 1))
            .to.emit(env.module, 'IncomeWithdrawn')
            .and.to.emit(env.race, 'IncomeMinted');
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(E(10));
        expect(await env.module.availableBalance(env.user.address)).to.equal(E(3));
        expect(await env.module.withdrawn(env.user.address)).to.equal(E(10));
        expect(await env.race.incomeMinted()).to.equal(E(10));

        await env.module.connect(env.user).withdraw(E(3), 1);
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(E(13));
        expect(await env.module.availableBalance(env.user.address)).to.equal(0n);

        await env.module.connect(env.poster).creditIncome(env.user.address, 2, E(5), ethers.id('day3-ref'));
        await env.module.connect(env.user).withdraw(E(5), 2);
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(E(18));
        expect(await env.module.withdrawalNonce(env.user.address)).to.equal(3n);
        expect(await env.race.balanceOf(token)).to.equal(0n);
    });

    it('rejects duplicate credits, invalid kinds, unauthorized posters, and empty withdraw', async function () {
        const env = await deploy();
        await env.module.connect(env.poster).creditIncome(env.user.address, 2, E(1), ethers.id('once'));
        await expect(
            env.module.connect(env.poster).creditIncome(env.user.address, 2, E(1), ethers.id('once')),
        ).to.be.revertedWith('IncomeModule: duplicate credit');
        await expect(
            env.module.connect(env.poster).creditIncome(env.user.address, 0, E(1), ethers.id('bad-kind')),
        ).to.be.revertedWith('IncomeModule: kind');
        await expect(
            env.module.connect(env.poster).creditIncome(env.user.address, 7, E(1), ethers.id('bad-kind-7')),
        ).to.be.revertedWith('IncomeModule: kind');
        await expect(
            env.module.connect(env.other).creditIncome(env.user.address, 2, E(1), ethers.id('stranger')),
        ).to.be.revertedWith('IncomeModule: not poster');
        await expect(env.module.connect(env.other).withdraw(E(1), 1)).to.be.revertedWith('IncomeModule: balance');
        await expect(env.module.connect(env.user).withdraw(0, 1)).to.be.revertedWith('IncomeModule: amount');
        await expect(env.module.connect(env.user).withdraw(E(2), 1)).to.be.revertedWith('IncomeModule: balance');
        await expect(env.module.connect(env.poster).setPoster(env.other.address, true)).to.be.revertedWith(
            'IncomeModule: not multisig',
        );
        await expect(env.module.connect(env.voters[0]).setPoster(env.other.address, true)).to.be.revertedWith(
            'IncomeModule: not multisig',
        );
    });

    it('a failed mint restores the claimable balance', async function () {
        const accounts = await ethers.getSigners();
        const voters = accounts.slice(0, 5);
        const poster = accounts[5];
        const user = accounts[6];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((s) => s.address));
        const Token = await ethers.getContractFactory('RaceIncomeMintFail');
        const token = await Token.deploy(E(1000));
        const module = await (await ethers.getContractFactory('RaceIncomeModule')).deploy(
            await ms.getAddress(),
            await token.getAddress(),
        );
        await token.setIncomeModule(await module.getAddress());
        await throughMultisig(
            ms,
            voters,
            await module.getAddress(),
            module.interface.encodeFunctionData('setPoster', [poster.address, true]),
        );
        await envCredit(module, poster, user.address, E(9), ethers.id('fail-credit'));
        await token.setFailMint(true);
        await expect(module.connect(user).withdraw(E(9), 2)).to.be.revertedWith('RACE: income cap');
        expect(await module.availableBalance(user.address)).to.equal(E(9));
        expect(await module.withdrawn(user.address)).to.equal(0n);
        expect(await module.withdrawalNonce(user.address)).to.equal(0n);
    });

    it('reentrancy during mint cannot withdraw twice', async function () {
        const accounts = await ethers.getSigners();
        const voters = accounts.slice(0, 5);
        const poster = accounts[5];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((s) => s.address));
        const Attack = await ethers.getContractFactory('RaceIncomeReenter');
        const attacker = await Attack.deploy();
        const Token = await ethers.getContractFactory('RaceIncomeMintReenter');
        const token = await Token.deploy(E(1000), await attacker.getAddress());
        const module = await (await ethers.getContractFactory('RaceIncomeModule')).deploy(
            await ms.getAddress(),
            await token.getAddress(),
        );
        await token.setIncomeModule(await module.getAddress());
        await attacker.setModule(await module.getAddress());
        await throughMultisig(
            ms,
            voters,
            await module.getAddress(),
            module.interface.encodeFunctionData('setPoster', [poster.address, true]),
        );
        await module.connect(poster).creditIncome(await attacker.getAddress(), 6, E(4), ethers.id('reenter'));
        await attacker.pull();
        expect(await module.availableBalance(await attacker.getAddress())).to.equal(0n);
        expect(await module.withdrawn(await attacker.getAddress())).to.equal(E(4));
        expect(await module.withdrawalNonce(await attacker.getAddress())).to.equal(1n);
        expect(await attacker.reentered()).to.equal(true);
    });

    it('a second withdraw in the same call finds a zero balance', async function () {
        const env = await deploy();
        const Batch = await ethers.getContractFactory('RaceIncomeWithdrawTwice');
        const batch = await Batch.deploy(await env.module.getAddress());
        await env.module.connect(env.poster).creditIncome(await batch.getAddress(), 6, E(3), ethers.id('batch'));
        await batch.pullTwice();
        expect(await batch.secondFailed()).to.equal(true);
        expect(await env.module.availableBalance(await batch.getAddress())).to.equal(0n);
        expect(await env.race.balanceOf(await batch.getAddress())).to.equal(E(3));
        expect(await env.module.withdrawalNonce(await batch.getAddress())).to.equal(1n);
    });

    it('partial withdrawal leaves the remainder claimable', async function () {
        const env = await deploy();
        await env.module.connect(env.poster).creditIncome(env.user.address, 2, E(100), ethers.id('partial-src'));
        await env.module.connect(env.user).withdraw(E(35), 2);
        expect(await env.module.availableBalance(env.user.address)).to.equal(E(65));
        expect(await env.race.balanceOf(env.user.address)).to.equal(E(35));
        expect(await env.module.withdrawn(env.user.address)).to.equal(E(35));
    });

    it('full withdrawal clears claimable in one call', async function () {
        const env = await deploy();
        await env.module.connect(env.poster).creditIncome(env.user.address, 1, E(50), ethers.id('full-src'));
        await env.module.connect(env.user).withdraw(E(50), 1);
        expect(await env.module.availableBalance(env.user.address)).to.equal(0n);
        expect(await env.race.balanceOf(env.user.address)).to.equal(E(50));
    });

    it('allows many partial withdrawals while balance remains', async function () {
        const env = await deploy();
        await env.module.connect(env.poster).creditIncome(env.user.address, 3, E(9), ethers.id('repeat-src'));
        await env.module.connect(env.user).withdraw(E(2), 3);
        await env.module.connect(env.user).withdraw(E(3), 3);
        await env.module.connect(env.user).withdraw(E(4), 3);
        expect(await env.module.availableBalance(env.user.address)).to.equal(0n);
        expect(await env.race.balanceOf(env.user.address)).to.equal(E(9));
        expect(await env.module.withdrawalNonce(env.user.address)).to.equal(3n);
    });

    it('rejects credit to a blacklisted user', async function () {
        const env = await deploy();
        const token = await env.race.getAddress();
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('addBlackList', [env.user.address]),
        );
        await expect(
            env.module.connect(env.poster).creditIncome(env.user.address, 2, E(1), ethers.id('bl-credit')),
        ).to.be.revertedWith('IncomeModule: blacklisted');
    });

    it('rejects withdraw above claimable balance', async function () {
        const env = await deploy();
        await env.module.connect(env.poster).creditIncome(env.user.address, 6, E(7), ethers.id('over-src'));
        await expect(env.module.connect(env.user).withdraw(E(8), 6)).to.be.revertedWith('IncomeModule: balance');
        expect(await env.module.availableBalance(env.user.address)).to.equal(E(7));
    });

    it('credits cannot exceed remaining income allocation', async function () {
        const env = await deploy();
        const remaining = await env.race.remainingIncome();
        await env.module.connect(env.poster).creditIncome(env.user.address, 1, remaining, ethers.id('full'));
        await expect(
            env.module.connect(env.poster).creditIncome(env.user.address, 1, 1n, ethers.id('over')),
        ).to.be.revertedWith('IncomeModule: income cap');
        await env.module.connect(env.user).withdraw(remaining, 1);
        expect(await env.race.incomeMinted()).to.equal(remaining);
        expect(await env.race.totalSupply()).to.equal((await env.race.INITIAL_MINT()) + remaining);
        await expect(
            env.module.connect(env.poster).creditIncome(env.other.address, 1, 1n, ethers.id('after-full')),
        ).to.be.revertedWith('IncomeModule: income cap');
    });

    it('creditStakeUnlockRelease sums on-chain + internal, withdraw mints RACE', async function () {
        const env = await deploy();
        const stakeId = ethers.id('stake-lock-1');
        const onChain = E(40);
        const internalAmt = E(60);
        const total = onChain + internalAmt;

        await expect(
            env.module
                .connect(env.poster)
                .creditStakeUnlockRelease(env.user.address, onChain, internalAmt, stakeId, 0, ethers.id('unlock-0')),
        )
            .to.emit(env.module, 'StakeUnlockReleased')
            .and.to.emit(env.module, 'IncomeCredited');

        expect(await env.module.availableBalance(env.user.address)).to.equal(total);
        expect(await env.race.balanceOf(env.user.address)).to.equal(0n);

        await env.module.connect(env.user).withdraw(total, 1);
        expect(await env.race.balanceOf(env.user.address)).to.equal(total);
        expect(await env.module.availableBalance(env.user.address)).to.equal(0n);
    });

    it('creditStakeUnlockRelease rejects duplicate stake tranche and zero total', async function () {
        const env = await deploy();
        const stakeId = ethers.id('stake-dup');
        await env.module
            .connect(env.poster)
            .creditStakeUnlockRelease(env.user.address, E(10), 0n, stakeId, 1, ethers.id('u1'));
        await expect(
            env.module
                .connect(env.poster)
                .creditStakeUnlockRelease(env.user.address, E(5), E(5), stakeId, 1, ethers.id('u2')),
        ).to.be.revertedWith('IncomeModule: duplicate unlock');
        await expect(
            env.module
                .connect(env.poster)
                .creditStakeUnlockRelease(env.user.address, 0n, 0n, stakeId, 2, ethers.id('u3')),
        ).to.be.revertedWith('IncomeModule: amount');
    });

    it('batchCreditIncome credits many rows; Multisig reduceClaimable cannot seize withdrawn RACE', async function () {
        const env = await deploy();
        await env.module.connect(env.poster).batchCreditIncome(
            [env.user.address, env.other.address],
            [2, 3],
            [E(5), E(7)],
            [ethers.id('b1'), ethers.id('b2')],
        );
        expect(await env.module.availableBalance(env.user.address)).to.equal(E(5));
        expect(await env.module.availableBalance(env.other.address)).to.equal(E(7));
        expect(await env.module.isWired()).to.equal(true);

        await env.module.connect(env.user).withdraw(E(2), 2);
        const walletBefore = await env.race.balanceOf(env.user.address);
        expect(walletBefore).to.equal(E(2));

        await throughMultisig(
            env.ms,
            env.voters,
            await env.module.getAddress(),
            env.module.interface.encodeFunctionData('reduceClaimable', [
                env.user.address,
                E(3),
                ethers.id('fix-poster-error'),
            ]),
        );
        expect(await env.module.availableBalance(env.user.address)).to.equal(0n);
        expect(await env.race.balanceOf(env.user.address)).to.equal(E(2));
        expect(await env.module.totalReduced()).to.equal(E(3));

        await expect(
            env.module.connect(env.poster).reduceClaimable(env.other.address, E(1), ethers.id('x')),
        ).to.be.revertedWith('IncomeModule: not multisig');
    });

    it('settleTo credits and mints to user in one poster tx', async function () {
        const env = await deploy();
        await expect(
            env.module.connect(env.poster).settleTo(env.user.address, 2, E(9), ethers.id('settle-1')),
        )
            .to.emit(env.module, 'IncomeCredited')
            .and.to.emit(env.module, 'IncomeWithdrawn')
            .and.to.emit(env.race, 'IncomeMinted');
        expect(await env.race.balanceOf(env.user.address)).to.equal(E(9));
        expect(await env.module.availableBalance(env.user.address)).to.equal(0n);
        await expect(
            env.module.connect(env.other).settleTo(env.user.address, 2, E(1), ethers.id('settle-x')),
        ).to.be.revertedWith('IncomeModule: not poster');
    });

    it('Multisig setPosters + rescueERC20; non-wired withdraw blocked', async function () {
        const env = await deploy();
        const extra = (await ethers.getSigners())[8];
        await throughMultisig(
            env.ms,
            env.voters,
            await env.module.getAddress(),
            env.module.interface.encodeFunctionData('setPosters', [[extra.address], true]),
        );
        expect(await env.module.isPoster(extra.address)).to.equal(true);

        const Mock = await ethers.getContractFactory('MockERC20');
        const junk = await Mock.deploy('JUNK', 'JUNK', 18);
        await junk.mint(await env.module.getAddress(), E(1));
        await throughMultisig(
            env.ms,
            env.voters,
            await env.module.getAddress(),
            env.module.interface.encodeFunctionData('rescueERC20', [
                await junk.getAddress(),
                env.other.address,
                E(1),
            ]),
        );
        expect(await junk.balanceOf(env.other.address)).to.equal(E(1));

        const orphan = await (await ethers.getContractFactory('RaceIncomeModule')).deploy(
            await env.ms.getAddress(),
            await env.race.getAddress(),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await orphan.getAddress(),
            orphan.interface.encodeFunctionData('setPoster', [env.poster.address, true]),
        );
        await orphan.connect(env.poster).creditIncome(env.user.address, 1, E(1), ethers.id('orphan'));
        await expect(orphan.connect(env.user).withdraw(E(1), 1)).to.be.revertedWith('IncomeModule: not wired');
    });
});

async function envCredit(module, poster, user, amount, id) {
    await module.connect(poster).creditIncome(user, 2, amount, id);
}

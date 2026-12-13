const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceCoin fees and mint controls', function () {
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
        const user = accounts[5];
        const other = accounts[6];
        const admin = accounts[7];
        const feeWallet = accounts[8];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((signer) => signer.address));
        const Race = await ethers.getContractFactory('RaceCoin');
        const race = await Race.deploy(await ms.getAddress());
        const Module = await ethers.getContractFactory('RaceIncomeCaller');
        const income = await Module.deploy();
        return { voters, user, other, admin, feeWallet, ms, race, income };
    }

    async function configure(env) {
        const token = await env.race.getAddress();
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setIncomeModule', [await env.income.getAddress()]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setAdminWallet', [env.admin.address]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFeeRecipient', [env.feeWallet.address]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('transfer', [env.user.address, E(1000)]),
        );
    }

    it('starts at 0% and a zero fee sends the full amount', async function () {
        const env = await deploy();
        await configure(env);
        expect(await env.race.transferFeeBps()).to.equal(0n);
        expect(await env.race.MAX_TRANSFER_FEE_BPS()).to.equal(400n);
        await env.race.connect(env.user).transfer(env.other.address, E(100));
        expect(await env.race.balanceOf(env.other.address)).to.equal(E(100));
        expect(await env.race.balanceOf(env.feeWallet.address)).to.equal(0n);
    });

    it('lets the multisig enable 4%, disable it, and rejects 401 bps or a stranger', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        await expect(env.race.connect(env.user).setFeeBps(400)).to.be.revertedWith('R');
        await expect(env.race.connect(env.voters[0]).setFeeBps(400)).to.be.revertedWith('R');

        const data = env.race.interface.encodeFunctionData('setFeeBps', [401]);
        const id = await env.ms.connect(env.voters[0]).submitTimelockedTransaction.staticCall(token, 0, data);
        await env.ms.connect(env.voters[0]).submitTimelockedTransaction(token, 0, data);
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(id);
        }
        await time.increaseTo((await env.ms.getOperation(id)).eta);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('R');

        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setFeeBps', [400]));
        expect(await env.race.transferFeeBps()).to.equal(400n);

        await env.race.connect(env.user).transfer(env.other.address, E(100));
        expect(await env.race.balanceOf(env.other.address)).to.equal(E(96));
        expect(await env.race.balanceOf(env.feeWallet.address)).to.equal(E(4));

        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setFeeBps', [0]));
        await env.race.connect(env.user).transfer(env.other.address, E(50));
        expect(await env.race.balanceOf(env.other.address)).to.equal(E(146));
        expect(await env.race.balanceOf(env.feeWallet.address)).to.equal(E(4));
    });

    it('refuses a non-zero fee before a recipient exists', async function () {
        const env = await deploy();
        const token = await env.race.getAddress();
        const id = await env.ms.connect(env.voters[0]).submitTimelockedTransaction.staticCall(
            token,
            0,
            env.race.interface.encodeFunctionData('setFeeBps', [100]),
        );
        await env.ms.connect(env.voters[0]).submitTimelockedTransaction(
            token,
            0,
            env.race.interface.encodeFunctionData('setFeeBps', [100]),
        );
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(id);
        }
        await time.increaseTo((await env.ms.getOperation(id)).eta);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('R');
    });

    it('charges transferFrom and transferBatch, skips exempt wallets, and rounds dust down', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setFeeBps', [400]));

        await env.race.connect(env.user).approve(env.other.address, E(100));
        await env.race.connect(env.other).transferFrom(env.user.address, env.admin.address, E(100));
        expect(await env.race.balanceOf(env.admin.address)).to.equal(E(96));
        expect(await env.race.balanceOf(env.feeWallet.address)).to.equal(E(4));

        await env.race.connect(env.user).transferBatch([env.other.address], [E(100)]);
        expect(await env.race.balanceOf(env.other.address)).to.equal(E(96));

        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFeeExempt', [env.user.address, true]),
        );
        const before = await env.race.balanceOf(env.feeWallet.address);
        await env.race.connect(env.user).transfer(env.other.address, E(10));
        expect(await env.race.balanceOf(env.other.address)).to.equal(E(106));
        expect(await env.race.balanceOf(env.feeWallet.address)).to.equal(before);

        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('transfer', [env.user.address, 1n]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFeeExempt', [env.user.address, false]),
        );
        const otherBefore = await env.race.balanceOf(env.other.address);
        await env.race.connect(env.user).transfer(env.other.address, 1n);
        expect(await env.race.balanceOf(env.other.address) - otherBefore).to.equal(1n);
    });

    it('does not charge buys or sells against the official pair', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setFeeBps', [400]));

        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const pair = await Pair.deploy(token, await usdt.getAddress());
        await factory.setPair(await pair.getAddress());
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        const Gateway = await ethers.getContractFactory('RaceDirectSellGateway');
        const gateway = await Gateway.deploy();
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setTradeGateway', [await gateway.getAddress()]),
        );
        // Gateway must be fee-exempt so user→gateway hop does not skim wallet commission;
        // pair legs themselves stay fee-free via officialPair rules.
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFeeExempt', [await gateway.getAddress(), true]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('transfer', [await pair.getAddress(), E(100)]),
        );
        const before = await env.race.balanceOf(env.user.address);
        await pair.deliver(token, env.user.address, E(20));
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(E(20));
        const pairBefore = await env.race.balanceOf(await pair.getAddress());
        await env.race.connect(env.user).approve(await gateway.getAddress(), E(7));
        await gateway.connect(env.user).sell(token, await pair.getAddress(), E(7));
        expect(await env.race.balanceOf(await pair.getAddress()) - pairBefore).to.equal(E(7));
    });

    it('enforces the fee timelock and two-of-five cannot execute', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        const data = env.race.interface.encodeFunctionData('setFeeBps', [100]);
        const id = await env.ms.connect(env.voters[0]).submitTimelockedTransaction.staticCall(token, 0, data);
        await env.ms.connect(env.voters[0]).submitTimelockedTransaction(token, 0, data);
        await env.ms.connect(env.voters[0]).confirmOperation(id);
        await env.ms.connect(env.voters[1]).confirmOperation(id);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await env.ms.connect(env.voters[2]).confirmOperation(id);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: timelock');
    });

    it('rejects income and emergency mints that break the existing controls', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();

        await expect(
            env.race.connect(env.user).incomeMint(env.user.address, E(1), 1, ethers.id('direct')),
        ).to.be.revertedWith('R');
        await expect(env.income.pay(token, ethers.ZeroAddress, E(1), 1, ethers.id('zero'))).to.be.revertedWith(
            'R',
        );
        await expect(env.income.pay(token, env.user.address, 0, 1, ethers.id('zero-amt'))).to.be.revertedWith(
            'R',
        );

        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('addBlackList', [env.other.address]),
        );
        await expect(
            env.income.pay(token, env.other.address, E(1), 1, ethers.id('blocked')),
        ).to.be.revertedWith('R');

        await env.income.pay(token, env.user.address, E(5), 1, ethers.id('once'));
        await expect(env.income.pay(token, env.user.address, E(5), 1, ethers.id('once'))).to.be.revertedWith(
            'R',
        );
        const remaining = await env.race.remainingIncome();
        await env.race.connect(env.user).burn(E(1));
        expect(await env.race.remainingIncome()).to.equal(remaining);

        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('addBlackList', [env.admin.address]),
        );
        const id = await env.ms.connect(env.voters[0]).submitEmergencyMint.staticCall(
            token,
            ethers.id('blocked-admin'),
            env.admin.address,
            ethers.id('evidence'),
            E(1),
        );
        await env.ms.connect(env.voters[0]).submitEmergencyMint(
            token,
            ethers.id('blocked-admin'),
            env.admin.address,
            ethers.id('evidence'),
            E(1),
        );
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(id);
        }
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('R');
    });
});

const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceCoin', function () {
    const E = (value) => ethers.parseEther(String(value));
    const N = 0xfffffffffffffffffffffffffffffffebaaedce6af48a03bbfd25e8cd0364141n;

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
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((signer) => signer.address));
        const Race = await ethers.getContractFactory('RaceCoin');
        const race = await Race.deploy(await ms.getAddress());
        const Module = await ethers.getContractFactory('RaceIncomeCaller');
        const income = await Module.deploy();
        return { voters, user, other, admin, ms, race, income };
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
            env.race.interface.encodeFunctionData('transfer', [env.user.address, E(1000)]),
        );
    }

    it('rejects a contract that only pretends to be a 3-of-5 multisig', async function () {
        const Fake = await ethers.getContractFactory('FakeThreeOfFive');
        const fake = await Fake.deploy();
        const Race = await ethers.getContractFactory('RaceCoin');
        await expect(Race.deploy(await fake.getAddress())).to.be.revertedWith('R');

        const voters = (await ethers.getSigners()).slice(0, 5);
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((signer) => signer.address));
        const artifact = require('../artifacts/src/RaceMultiSigV2.sol/RaceMultiSigV2.json');
        expect(await ethers.provider.getCode(await ms.getAddress())).to.equal(artifact.deployedBytecode);
        const race = await Race.deploy(await ms.getAddress());
        expect(await race.multisig()).to.equal(await ms.getAddress());
    });

    it('1. mints exactly 1,000,000 RACE to the multisig', async function () {
        const { ms, race } = await deploy();
        expect(await race.balanceOf(await ms.getAddress())).to.equal(E(1_000_000));
        expect(await race.totalSupply()).to.equal(E(1_000_000));
        expect(await race.MAX_SUPPLY()).to.equal(E(150_000_000));
        expect(await race.INCOME_ALLOCATION()).to.equal(E(118_400_000));
    });

    it('2-3. income and emergency caps cannot pass their buckets or 150M', async function () {
        const env = await deploy();
        await configure(env);
        const overIncome = (await env.race.INCOME_ALLOCATION()) + 1n;
        await expect(
            env.income.pay(await env.race.getAddress(), env.user.address, overIncome, 1, ethers.id('too-big')),
        ).to.be.revertedWith('R');
        const id = await env.ms.connect(env.voters[0]).submitEmergencyMint.staticCall(
            await env.race.getAddress(),
            ethers.id('cap'),
            env.admin.address,
            ethers.id('reason'),
            (await env.race.EXPENSE_ALLOCATION()) + 1n,
        );
        await env.ms.connect(env.voters[0]).submitEmergencyMint(
            await env.race.getAddress(),
            ethers.id('cap'),
            env.admin.address,
            ethers.id('reason'),
            (await env.race.EXPENSE_ALLOCATION()) + 1n,
        );
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(id);
        }
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('R');

        const exactId = await env.ms.connect(env.voters[0]).submitEmergencyMint.staticCall(
            await env.race.getAddress(),
            ethers.id('exact-expense'),
            env.admin.address,
            ethers.id('reason'),
            await env.race.EXPENSE_ALLOCATION(),
        );
        await env.ms.connect(env.voters[0]).submitEmergencyMint(
            await env.race.getAddress(),
            ethers.id('exact-expense'),
            env.admin.address,
            ethers.id('reason'),
            await env.race.EXPENSE_ALLOCATION(),
        );
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(exactId);
        }
        expect((await env.ms.getOperation(exactId)).eta).to.equal(0n);
        await env.ms.connect(env.voters[0]).executeOperation(exactId);
        expect(await env.race.expenseMinted()).to.equal(await env.race.EXPENSE_ALLOCATION());
        expect(await env.race.balanceOf(env.admin.address)).to.equal(await env.race.EXPENSE_ALLOCATION());
        expect(await env.race.totalSupply()).to.equal((await env.race.INITIAL_MINT()) + (await env.race.EXPENSE_ALLOCATION()));

        const incomeCap = await env.race.INCOME_ALLOCATION();
        await env.income.pay(await env.race.getAddress(), env.user.address, incomeCap, 1, ethers.id('full-income'));
        expect(await env.race.totalSupply()).to.equal((await env.race.MAX_SUPPLY()) - (await env.race.ICO_ALLOCATION()));
        await expect(
            env.income.pay(await env.race.getAddress(), env.user.address, 1n, 1, ethers.id('beyond-150m')),
        ).to.be.revertedWith('R');
    });

    it('4-7. emergency mint is immediate after three approvals and rejects one signer', async function () {
        const env = await deploy();
        await configure(env);
        const requestId = ethers.id('expense-ok');
        const id = await env.ms.connect(env.voters[0]).submitEmergencyMint.staticCall(
            await env.race.getAddress(),
            requestId,
            env.admin.address,
            ethers.id('evidence'),
            E(1000),
        );
        await env.ms.connect(env.voters[0]).submitEmergencyMint(
            await env.race.getAddress(),
            requestId,
            env.admin.address,
            ethers.id('evidence'),
            E(1000),
        );
        await env.ms.connect(env.voters[0]).confirmOperation(id);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await env.ms.connect(env.voters[1]).confirmOperation(id);
        await env.ms.connect(env.voters[2]).confirmOperation(id);
        expect((await env.ms.getOperation(id)).eta).to.equal(0n);
        await env.ms.connect(env.voters[0]).executeOperation(id);
        expect(await env.race.balanceOf(env.admin.address)).to.equal(E(1000));
        expect(await env.race.expenseMinted()).to.equal(E(1000));
        await expect(
            env.ms.connect(env.voters[0]).submitEmergencyMint(
                await env.race.getAddress(),
                requestId,
                env.admin.address,
                ethers.id('evidence'),
                E(1),
            ),
        ).to.be.revertedWith('RaceMultiSigV2: request used');
        await expect(
            env.race.connect(env.user).emergencyMint(ethers.id('direct'), env.admin.address, ethers.id('evidence'), 1n),
        ).to.be.revertedWith('R');
    });

    it('rejects an emergency beneficiary that is not the configured admin wallet', async function () {
        const env = await deploy();
        await configure(env);
        const id = await env.ms.connect(env.voters[0]).submitEmergencyMint.staticCall(
            await env.race.getAddress(),
            ethers.id('wrong-wallet'),
            env.user.address,
            ethers.id('evidence'),
            E(1),
        );
        await env.ms.connect(env.voters[0]).submitEmergencyMint(
            await env.race.getAddress(),
            ethers.id('wrong-wallet'),
            env.user.address,
            ethers.id('evidence'),
            E(1),
        );
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(id);
        }
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('R');
        expect((await env.ms.getOperation(id)).executed).to.equal(false);
    });

    it('8-11. only the income module can mint the six categories once each', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        for (let kind = 1; kind <= 6; kind++) {
            await env.income.pay(token, env.user.address, E(kind), kind, ethers.id(`kind-${kind}`));
            expect(await env.race.incomeMintedByKind(kind)).to.equal(E(kind));
        }
        await expect(
            env.income.pay(token, env.user.address, E(1), 1, ethers.id('kind-1')),
        ).to.be.revertedWith('R');
        await expect(env.income.pay(token, env.user.address, E(1), 0, ethers.id('bad-0'))).to.be.revertedWith(
            'R',
        );
        await expect(env.income.pay(token, env.user.address, E(1), 7, ethers.id('bad-7'))).to.be.revertedWith(
            'R',
        );
        await expect(
            env.race.connect(env.user).incomeMint(env.user.address, E(1), 1, ethers.id('user')),
        ).to.be.revertedWith('R');
        const names = env.race.interface.fragments.filter((item) => item.type === 'function').map((item) => item.name);
        expect(names).to.not.include('mint');
        expect(names).to.not.include('governanceMint');
        expect(names).to.not.include('icoMint');
        expect(names).to.not.include('destroyBlackFunds');
    });

    it('12-15. transfer, transferFrom, transferBatch, buy and sell move the full RACE amount', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setFutureFeeConfig', [500, 500]),
        );
        expect(await env.race.buyFeeBps()).to.equal(500n);
        await expect(env.race.connect(env.user).transfer(env.other.address, E(100)))
            .to.emit(env.race, 'Transfer')
            .withArgs(env.user.address, env.other.address, E(100));
        expect(await env.race.balanceOf(env.other.address)).to.equal(E(100));

        await env.race.connect(env.other).approve(env.user.address, E(40));
        await env.race.connect(env.user).transferFrom(env.other.address, env.user.address, E(40));
        expect(await env.race.balanceOf(env.user.address)).to.equal(E(940));

        await env.race.connect(env.user).transferBatch([env.other.address, env.admin.address], [E(10), E(15)]);
        expect(await env.race.balanceOf(env.admin.address)).to.equal(E(15));

        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const pair = await Pair.deploy(token, await usdt.getAddress());
        await factory.setPair(await pair.getAddress());
        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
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

    it('16-19. blacklist, freeze, pause, and no admin confiscation', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('addBlackList', [env.user.address]),
        );
        await expect(env.race.connect(env.user).transfer(env.other.address, E(1))).to.be.revertedWith(
            'R',
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('transfer', [env.other.address, E(50)]),
        );
        await expect(env.race.connect(env.other).transfer(env.user.address, E(1))).to.be.revertedWith(
            'R',
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('removeBlackList', [env.user.address]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('freeze', [env.user.address, E(900)]),
        );
        await expect(env.race.connect(env.user).transfer(env.other.address, E(200))).to.be.revertedWith(
            'R',
        );
        await env.race.connect(env.user).transfer(env.other.address, E(100));
        await expect(env.race.connect(env.user).burn(E(1000))).to.be.reverted;

        const pauseId = await env.ms.connect(env.voters[0]).submitEmergencyPause.staticCall(token);
        await env.ms.connect(env.voters[0]).submitEmergencyPause(token);
        await env.ms.connect(env.voters[0]).confirmOperation(pauseId);
        await expect(env.ms.connect(env.voters[0]).executeOperation(pauseId)).to.be.revertedWith(
            'RaceMultiSigV2: need 3',
        );
        await env.ms.connect(env.voters[1]).confirmOperation(pauseId);
        await env.ms.connect(env.voters[2]).confirmOperation(pauseId);
        await env.ms.connect(env.voters[0]).executeOperation(pauseId);
        await expect(env.race.connect(env.other).transfer(env.admin.address, E(1))).to.be.revertedWith('R');
        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('unpause'));
        await env.race.connect(env.other).transfer(env.admin.address, E(1));

        const many = Array.from({ length: 201 }, () => env.other.address);
        const batchId = await env.ms.connect(env.voters[0]).submitTimelockedTransaction.staticCall(
            token,
            0,
            env.race.interface.encodeFunctionData('setBlackListBatch', [many, true]),
        );
        await env.ms.connect(env.voters[0]).submitTimelockedTransaction(
            token,
            0,
            env.race.interface.encodeFunctionData('setBlackListBatch', [many, true]),
        );
        for (const signer of env.voters.slice(0, 3)) {
            await env.ms.connect(signer).confirmOperation(batchId);
        }
        await time.increaseTo((await env.ms.getOperation(batchId)).eta);
        await expect(env.ms.connect(env.voters[0]).executeOperation(batchId)).to.be.revertedWith('R');
    });

    it('20-21. anti-bot enforces a configured limit and ignores zeros', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const pair = await Pair.deploy(token, await usdt.getAddress());
        await factory.setPair(await pair.getAddress());
        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('transfer', [await pair.getAddress(), E(100)]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setTradeLimits', [true, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
        );
        await pair.deliver(token, env.user.address, E(5));
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setTradeLimits', [true, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0]),
        );
        await expect(pair.deliverTwice(token, env.user.address, E(1))).to.be.revertedWith('R');
        expect(await env.race.isBlackListed(env.user.address)).to.equal(false);
    });

    it('22. permit accepts one signature, rejects replay, and rejects a malleable signature', async function () {
        const env = await deploy();
        await configure(env);
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        const domain = {
            name: 'Race Coin',
            version: '1',
            chainId: 31337,
            verifyingContract: await env.race.getAddress(),
        };
        const types = {
            Permit: [
                { name: 'owner', type: 'address' },
                { name: 'spender', type: 'address' },
                { name: 'value', type: 'uint256' },
                { name: 'nonce', type: 'uint256' },
                { name: 'deadline', type: 'uint256' },
            ],
        };
        const value = E(25);
        const signature = await env.user.signTypedData(domain, types, {
            owner: env.user.address,
            spender: env.other.address,
            value,
            nonce: 0,
            deadline,
        });
        const parsed = ethers.Signature.from(signature);
        const badS = N - BigInt(parsed.s);
        const badV = parsed.v === 27 ? 28 : 27;
        await expect(
            env.race.permit(env.user.address, env.other.address, value, deadline, badV, parsed.r, ethers.toBeHex(badS, 32)),
        ).to.be.reverted;
        expect(await env.race.nonces(env.user.address)).to.equal(0n);
        await env.race.permit(env.user.address, env.other.address, value, deadline, parsed.v, parsed.r, parsed.s);
        expect(await env.race.allowance(env.user.address, env.other.address)).to.equal(value);
        expect(await env.race.nonces(env.user.address)).to.equal(1n);
        await expect(
            env.race.permit(env.user.address, env.other.address, value, deadline, parsed.v, parsed.r, parsed.s),
        ).to.be.revertedWith('R');
    });

    it('23. rescue cannot take RACE out of a user wallet', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        const before = await env.race.balanceOf(env.user.address);
        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        await usdt.mint(token, E(5));
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('rescueERC20', [await usdt.getAddress(), env.admin.address, E(5)]),
        );
        expect(await usdt.balanceOf(env.admin.address)).to.equal(E(5));
        expect(await env.race.balanceOf(env.user.address)).to.equal(before);
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                token,
                env.race.interface.encodeFunctionData('rescueERC20', [token, env.admin.address, E(1)]),
            ),
        ).to.be.revertedWith('R');
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                token,
                env.race.interface.encodeFunctionData('rescueOwnTokens', [env.admin.address, E(1)]),
            ),
        ).to.be.revertedWith('R');
        await env.user.sendTransaction({ to: token, value: E(1) });
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('rescueNative', [env.admin.address, E(1)]),
        );
        expect(await ethers.provider.getBalance(token)).to.equal(0n);
    });

    it('24. an incorrect pair is rejected and attribution cannot be spoofed or reused', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        const Race = await ethers.getContractFactory('RaceCoin');
        await expect(Race.deploy(env.user.address)).to.be.revertedWith('R');
        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const bad = await Pair.deploy(await usdt.getAddress(), await usdt.getAddress());
        await factory.setPair(await bad.getAddress());
        await throughMultisig(env.ms, env.voters, token, env.race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                token,
                env.race.interface.encodeFunctionData('setOfficialPair', [await bad.getAddress(), await factory.getAddress()]),
            ),
        ).to.be.revertedWith('R');
        expect(await env.race.officialPair()).to.equal(ethers.ZeroAddress);

        const good = await Pair.deploy(token, await usdt.getAddress());
        await factory.setPair(await good.getAddress());
        const Probe = await ethers.getContractFactory('RaceGatewayProbe');
        const probe = await Probe.deploy();
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setOfficialPair', [await good.getAddress(), await factory.getAddress()]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setTradeGateway', [await probe.getAddress()]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('setTradeLimits', [true, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('transfer', [await probe.getAddress(), E(30)]),
        );
        await expect(env.race.connect(env.user).attributeSell(env.user.address, E(10))).to.be.revertedWith(
            'R',
        );
        await expect(
            probe.poke(token, env.user.address, E(10), await good.getAddress(), E(11)),
        ).to.be.revertedWith('R');
        expect((await env.race.pendingSellAttribution()).seller).to.equal(ethers.ZeroAddress);
        await probe.poke(token, env.user.address, E(10), await good.getAddress(), E(10));
        await expect(probe.send(token, await good.getAddress(), E(10))).to.be.revertedWith('R');
        expect((await env.race.pendingSellAttribution()).seller).to.equal(ethers.ZeroAddress);
    });

    it('25. rescue reentrancy and a direct admin call are rejected', async function () {
        const env = await deploy();
        await configure(env);
        const token = await env.race.getAddress();
        const Attack = await ethers.getContractFactory('RaceRescueReenter');
        const attack = await Attack.deploy(token);
        await throughMultisig(
            env.ms,
            env.voters,
            token,
            env.race.interface.encodeFunctionData('rescueERC20', [await attack.getAddress(), env.admin.address, 1n]),
        );
        expect(await attack.reentered()).to.equal(false);
        await expect(env.race.connect(env.voters[0]).pause()).to.be.revertedWith('R');
        await expect(env.race.connect(env.voters[0]).setFutureFeeConfig(10_001, 0)).to.be.revertedWith(
            'R',
        );
    });
});

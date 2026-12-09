const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceSwapGatewayDirect', function () {
    const E = (value) => ethers.parseEther(String(value));
    const INIT_BPS = [5000, 2000, 800, 700, 1000, 500];
    const FORBIDDEN_FNS = ['upgradeTo', 'upgradeToAndCall', 'proxiableUUID', 'initialize'];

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

    async function pauseNow(ms, signers, target) {
        const id = await ms.connect(signers[0]).submitEmergencyPause.staticCall(target);
        await ms.connect(signers[0]).submitEmergencyPause(target);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await ms.connect(signers[0]).executeOperation(id);
    }

    async function deployGateway(ms, race, usdt, router) {
        return (await ethers.getContractFactory('RaceSwapGatewayDirect')).deploy(
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            await router.getAddress(),
        );
    }

    async function deploy() {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const wallets = signers.slice(6, 12);
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);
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
        const gateway = await deployGateway(ms, race, usdt, router);

        const token = await race.getAddress();
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setTradeGateway', [await gateway.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setFeeExempt', [await gateway.getAddress(), true]),
        );
        await throughMultisig(
            ms,
            voters,
            await gateway.getAddress(),
            gateway.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address],
                [E(500000), E(10000)],
            ]),
        );
        await usdt.mint(await pair.getAddress(), E(1000000));
        await usdt.mint(user.address, E(10000));
        await usdt.connect(user).approve(await gateway.getAddress(), ethers.MaxUint256);
        await race.connect(user).approve(await gateway.getAddress(), ethers.MaxUint256);
        return { voters, user, wallets, ms, race, usdt, factory, pair, router, gateway };
    }

    function addrs(wallets) {
        return wallets.map((w) => w.address);
    }

    function functionNames(contract) {
        return contract.interface.fragments.filter((f) => f.type === 'function').map((f) => f.name);
    }

    it('deploys directly with independent zeroed distribution and initial category weights', async function () {
        const env = await deploy();
        expect(await env.gateway.multisig()).to.equal(await env.ms.getAddress());
        expect(await env.gateway.race()).to.equal(await env.race.getAddress());
        expect(await env.gateway.usdt()).to.equal(await env.usdt.getAddress());
        expect(await env.gateway.router()).to.equal(await env.router.getAddress());
        const buy = await env.gateway.buyConfig();
        const sell = await env.gateway.sellConfig();
        expect(buy.enabled).to.equal(false);
        expect(sell.enabled).to.equal(false);
        expect(buy.bps.map(Number)).to.deep.equal(INIT_BPS);
        expect(sell.bps.map(Number)).to.deep.equal(INIT_BPS);
        expect(buy.bps.reduce((a, b) => a + Number(b), 0)).to.equal(10000);
        const names = functionNames(env.gateway);
        for (const name of FORBIDDEN_FNS) {
            expect(names).to.not.include(name);
        }
    });

    it('lets Multisig set BUY and SELL independently and rejects a stranger', async function () {
        const env = await deploy();
        const buyWallets = addrs(env.wallets);
        const sellWallets = [...buyWallets.slice(1), env.voters[4].address];
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setBuyConfig', [buyWallets, INIT_BPS, true, 2000]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setSellConfig', [sellWallets, INIT_BPS, true, 10000]),
        );
        const buy = await env.gateway.buyConfig();
        const sell = await env.gateway.sellConfig();
        expect(buy.wallets[0]).to.equal(buyWallets[0]);
        expect(sell.wallets[0]).to.equal(sellWallets[0]);
        expect(buy.distributionBps).to.equal(2000n);
        expect(sell.distributionBps).to.equal(10000n);
        await expect(
            env.gateway.connect(env.user).setBuyConfig(buyWallets, INIT_BPS, true, 2000),
        ).to.be.revertedWith('RSGD: not multisig');
        await expect(env.gateway.connect(env.voters[0]).setRouter(env.user.address)).to.be.revertedWith(
            'RSGD: not multisig',
        );
    });

    it('rejects two Multisig approvals and enforces the 48-hour timelock on config', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        const data = env.gateway.interface.encodeFunctionData('setBuyConfig', [wallets, INIT_BPS, true, 2000]);
        const id = await env.ms.connect(env.voters[0]).submitTimelockedTransaction.staticCall(
            await env.gateway.getAddress(),
            0,
            data,
        );
        await env.ms.connect(env.voters[0]).submitTimelockedTransaction(await env.gateway.getAddress(), 0, data);
        await env.ms.connect(env.voters[0]).confirmOperation(id);
        await env.ms.connect(env.voters[1]).confirmOperation(id);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await env.ms.connect(env.voters[2]).confirmOperation(id);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: timelock');
        await time.increaseTo((await env.ms.getOperation(id)).eta);
        await env.ms.connect(env.voters[0]).executeOperation(id);
        expect((await env.gateway.buyConfig()).enabled).to.equal(true);
    });

    it('rejects invalid totals, zero wallets, duplicates, and a 100% BUY slice', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        const badBps = [5000, 2000, 800, 700, 1000, 501];
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                await env.gateway.getAddress(),
                env.gateway.interface.encodeFunctionData('setBuyConfig', [wallets, badBps, true, 2000]),
            ),
        ).to.be.revertedWith('RSGD: bps total');
        const zero = [...wallets];
        zero[0] = ethers.ZeroAddress;
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                await env.gateway.getAddress(),
                env.gateway.interface.encodeFunctionData('setBuyConfig', [zero, INIT_BPS, true, 2000]),
            ),
        ).to.be.revertedWith('RSGD: wallet');
        const dup = [...wallets];
        dup[5] = dup[0];
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                await env.gateway.getAddress(),
                env.gateway.interface.encodeFunctionData('setBuyConfig', [dup, INIT_BPS, true, 2000]),
            ),
        ).to.be.revertedWith('RSGD: duplicate wallet');
        await expect(
            throughMultisig(
                env.ms,
                env.voters,
                await env.gateway.getAddress(),
                env.gateway.interface.encodeFunctionData('setBuyConfig', [wallets, INIT_BPS, true, 10000]),
            ),
        ).to.be.revertedWith('RSGD: buy leaves no swap');
    });

    it('buys with 20% distribution, swaps the rest, and pays six wallets', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setBuyConfig', [wallets, INIT_BPS, true, 2000]),
        );
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        const before = await env.race.balanceOf(env.user.address);
        await env.gateway.connect(env.user).buy(E(100), E(800), deadline);
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(E(800));
        expect(await env.usdt.balanceOf(wallets[0])).to.equal(E(10));
        expect(await env.usdt.balanceOf(wallets[1])).to.equal(E(4));
        expect(await env.usdt.balanceOf(wallets[2])).to.equal(E('1.6'));
        expect(await env.usdt.balanceOf(wallets[3])).to.equal(E('1.4'));
        expect(await env.usdt.balanceOf(wallets[4])).to.equal(E(2));
        expect(await env.usdt.balanceOf(wallets[5])).to.equal(E(1));
        expect((await env.gateway.sellConfig()).wallets[0]).to.equal(ethers.ZeroAddress);
    });

    it('sells, attributes the user, distributes 100% of USDT, and sends nothing extra as a hidden 2% fee', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setSellConfig', [wallets, INIT_BPS, true, 10000]),
        );
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        const userUsdt = await env.usdt.balanceOf(env.user.address);
        await env.gateway.connect(env.user).sell(E(1000), E(100), deadline);
        expect(await env.usdt.balanceOf(env.user.address)).to.equal(userUsdt);
        expect(await env.usdt.balanceOf(wallets[0])).to.equal(E(50));
        expect(await env.usdt.balanceOf(wallets[1])).to.equal(E(20));
        expect(await env.usdt.balanceOf(wallets[5])).to.equal(E(5));
        const paid = INIT_BPS.map(() => 0n);
        for (let i = 0; i < 6; i++) {
            paid[i] = await env.usdt.balanceOf(wallets[i]);
        }
        expect(paid.reduce((a, b) => a + b, 0n)).to.equal(E(100));
    });

    it('pays undistributed sell proceeds to the user when the slice is under 100%', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setSellConfig', [wallets, INIT_BPS, true, 2000]),
        );
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        const before = await env.usdt.balanceOf(env.user.address);
        await env.gateway.connect(env.user).sell(E(1000), E(80), deadline);
        expect(await env.usdt.balanceOf(env.user.address) - before).to.equal(E(80));
        expect(await env.usdt.balanceOf(wallets[0])).to.equal(E(10));
    });

    it('reverts a failed router swap without paying distribution', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setBuyConfig', [wallets, INIT_BPS, true, 2000]),
        );
        await env.router.setFailNext(true);
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        await expect(env.gateway.connect(env.user).buy(E(100), E(1), deadline)).to.be.revertedWith('MockRouter: fail');
        expect(await env.usdt.balanceOf(wallets[0])).to.equal(0n);
    });

    it('reverts when a distribution wallet cannot receive USDT', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const dest = signers.slice(6, 12);
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('RaceSwapRejectUsdt')).deploy();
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
        const gateway = await deployGateway(ms, race, usdt, router);
        await throughMultisig(
            ms,
            voters,
            await race.getAddress(),
            race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            await race.getAddress(),
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            await race.getAddress(),
            race.interface.encodeFunctionData('setTradeGateway', [await gateway.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            await race.getAddress(),
            race.interface.encodeFunctionData('setFeeExempt', [await gateway.getAddress(), true]),
        );
        await throughMultisig(
            ms,
            voters,
            await gateway.getAddress(),
            gateway.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress()]),
        );
        const wallets = dest.map((w) => w.address);
        await usdt.setBlocked(wallets[0], true);
        await throughMultisig(
            ms,
            voters,
            await gateway.getAddress(),
            gateway.interface.encodeFunctionData('setSellConfig', [wallets, INIT_BPS, true, 10000]),
        );
        await throughMultisig(
            ms,
            voters,
            await race.getAddress(),
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address],
                [E(500000), E(10000)],
            ]),
        );
        await usdt.mint(await pair.getAddress(), E(1000000));
        await race.connect(user).approve(await gateway.getAddress(), ethers.MaxUint256);
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        await expect(gateway.connect(user).sell(E(1000), E(1), deadline)).to.be.revertedWith('RejectUsdt: transfer');
        expect(await usdt.balanceOf(wallets[1])).to.equal(0n);
    });

    it('rejects a stranger attribution and an expired deadline', async function () {
        const env = await deploy();
        await expect(env.race.connect(env.user).attributeSell(env.user.address, 1n)).to.be.revertedWith(
            'R',
        );
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) - 1n;
        await expect(env.gateway.connect(env.user).buy(E(1), E(1), deadline)).to.be.revertedWith('RSGD: deadline');
    });

    it('pauses immediately through three Multisig approvals and blocks buy/sell', async function () {
        const env = await deploy();
        await pauseNow(env.ms, env.voters, await env.gateway.getAddress());
        expect(await env.gateway.paused()).to.equal(true);
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        await expect(env.gateway.connect(env.user).buy(E(1), E(1), deadline)).to.be.revertedWith('RSGD: paused');
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('unpause', []),
        );
        expect(await env.gateway.paused()).to.equal(false);
    });

    it('lets Multisig replace one wallet, router, limits, and rescue tokens', async function () {
        const env = await deploy();
        const wallets = addrs(env.wallets);
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setBuyConfig', [wallets, INIT_BPS, true, 2000]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setBuyWallet', [1, env.voters[4].address]),
        );
        expect((await env.gateway.buyConfig()).wallets[1]).to.equal(env.voters[4].address);

        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setTradeLimits', [E(1), E(1000), E(1), E(5000)]),
        );
        expect(await env.gateway.minBuyUsdt()).to.equal(E(1));
        expect(await env.gateway.maxSellRace()).to.equal(E(5000));

        const extra = await (await ethers.getContractFactory('MockERC20')).deploy('Dust', 'DST', 18);
        await extra.mint(await env.gateway.getAddress(), E(3));
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('rescueToken', [
                await extra.getAddress(),
                env.user.address,
                E(3),
            ]),
        );
        expect(await extra.balanceOf(env.user.address)).to.equal(E(3));

        const nextRouter = await (await ethers.getContractFactory('RaceGatewayMockRouter')).deploy(
            await env.factory.getAddress(),
            await env.pair.getAddress(),
            await env.race.getAddress(),
            await env.usdt.getAddress(),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.gateway.getAddress(),
            env.gateway.interface.encodeFunctionData('setRouter', [await nextRouter.getAddress()]),
        );
        expect(await env.gateway.router()).to.equal(await nextRouter.getAddress());
        expect(await env.gateway.officialPair()).to.equal(ethers.ZeroAddress);
    });

    it('a router reentrancy cannot open a second buy', async function () {
        const env = await deploy();
        await env.router.setAttackGateway(await env.gateway.getAddress());
        const deadline = BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
        await env.gateway.connect(env.user).buy(E(10), E(100), deadline);
        expect(await env.router.reentered()).to.equal(false);
    });
});

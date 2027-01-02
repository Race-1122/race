const { expect } = require('chai');
const { ethers, network } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceUSDTGateway', function () {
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
        const [s0, s1, s2, s3, s4, user, stranger, feeWallet] = signers;
        const voters = [s0, s1, s2, s3, s4];
        const multisig = s0;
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
        const Router = await ethers.getContractFactory('RaceGatewayMockRouter');
        const router = await Router.deploy(
            await factory.getAddress(),
            await pair.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
        );
        const Gateway = await ethers.getContractFactory('RaceUSDTGateway');
        const gateway = await Gateway.deploy(
            multisig.address,
            await race.getAddress(),
            await usdt.getAddress(),
            await router.getAddress(),
        );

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
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address],
                [E('500000'), E('10000')],
            ]),
        );
        await gateway.connect(multisig).setMaxFeeBps(1000);
        await gateway.connect(multisig).setFeeBps(100);
        await gateway.connect(multisig).setFeeRecipient(feeWallet.address);
        await gateway.connect(multisig).setOfficialPair(await pair.getAddress());

        await usdt.mint(await pair.getAddress(), E('1000000'));
        await usdt.mint(user.address, E('10000'));
        await usdt.connect(user).approve(await gateway.getAddress(), ethers.MaxUint256);
        await race.connect(user).approve(await gateway.getAddress(), ethers.MaxUint256);

        return { multisig, user, stranger, feeWallet, race, usdt, factory, pair, router, gateway };
    }

    async function deadline() {
        const latest = await ethers.provider.getBlock('latest');
        return BigInt(latest.timestamp) + 3600n;
    }

    it('1. buys RACE with USDT', async function () {
        const { gateway, user, race } = await deploy();
        const before = await race.balanceOf(user.address);
        await gateway.connect(user).buy(E('100'), E('990'), await deadline());
        expect(await race.balanceOf(user.address) - before).to.equal(E('990'));
    });

    it('2. sells RACE for USDT', async function () {
        const { gateway, user, usdt } = await deploy();
        const before = await usdt.balanceOf(user.address);
        await gateway.connect(user).sell(E('1000'), E('99'), await deadline());
        expect(await usdt.balanceOf(user.address) - before).to.equal(E('99'));
    });

    it('3-5. fee is one percent and the user keeps the rest', async function () {
        const { gateway, user, usdt, feeWallet } = await deploy();
        const feeBefore = await usdt.balanceOf(feeWallet.address);
        const userBefore = await usdt.balanceOf(user.address);
        await gateway.connect(user).buy(E('100'), E('990'), await deadline());
        expect(await usdt.balanceOf(feeWallet.address) - feeBefore).to.equal(E('1'));
        expect(userBefore - (await usdt.balanceOf(user.address))).to.equal(E('100'));

        const feeAfterBuy = await usdt.balanceOf(feeWallet.address);
        await gateway.connect(user).sell(E('1000'), E('99'), await deadline());
        expect(await usdt.balanceOf(feeWallet.address) - feeAfterBuy).to.equal(E('1'));
        expect(await usdt.balanceOf(user.address)).to.equal(userBefore - E('100') + E('99'));
    });

    it('6. an incorrect token address cannot be configured', async function () {
        const { multisig, usdt, router, stranger } = await deploy();
        const Gateway = await ethers.getContractFactory('RaceUSDTGateway');
        await expect(
            Gateway.deploy(multisig.address, stranger.address, await usdt.getAddress(), await router.getAddress()),
        ).to.be.revertedWith('GW: not a contract');
    });

    it('7. an incorrect router address cannot be configured', async function () {
        const { multisig, race, usdt, stranger } = await deploy();
        const Gateway = await ethers.getContractFactory('RaceUSDTGateway');
        await expect(
            Gateway.deploy(multisig.address, await race.getAddress(), await usdt.getAddress(), stranger.address),
        ).to.be.revertedWith('GW: not a contract');
    });

    it('8. zero addresses are rejected', async function () {
        const { multisig, race, usdt, router, gateway } = await deploy();
        const Gateway = await ethers.getContractFactory('RaceUSDTGateway');
        await expect(
            Gateway.deploy(ethers.ZeroAddress, await race.getAddress(), await usdt.getAddress(), await router.getAddress()),
        ).to.be.revertedWith('GW: zero address');
        await expect(gateway.connect(multisig).setFeeRecipient(ethers.ZeroAddress)).to.be.revertedWith(
            'GW: zero address',
        );
    });

    it('8b. multisig cannot set a zero fee wallet', async function () {
        const { gateway, multisig } = await deploy();
        await expect(gateway.connect(multisig).setFeeRecipient(ethers.ZeroAddress)).to.be.revertedWith(
            'GW: zero address',
        );
    });

    it('9. slippage protection reverts the whole buy', async function () {
        const { gateway, user, usdt } = await deploy();
        const before = await usdt.balanceOf(user.address);
        await expect(gateway.connect(user).buy(E('100'), E('991'), await deadline())).to.be.revertedWith(
            'MockRouter: slippage',
        );
        expect(await usdt.balanceOf(user.address)).to.equal(before);
    });

    it('10. insufficient allowance reverts', async function () {
        const { gateway, user, usdt } = await deploy();
        await usdt.connect(user).approve(await gateway.getAddress(), 0);
        await expect(gateway.connect(user).buy(E('100'), E('1'), await deadline())).to.be.reverted;
    });

    it('11. insufficient balance reverts', async function () {
        const { gateway, stranger, usdt } = await deploy();
        await usdt.connect(stranger).approve(await gateway.getAddress(), ethers.MaxUint256);
        await expect(gateway.connect(stranger).buy(E('100'), E('1'), await deadline())).to.be.reverted;
    });

    it('12. a failed swap restores every balance', async function () {
        const { gateway, user, usdt, router, feeWallet } = await deploy();
        const userBefore = await usdt.balanceOf(user.address);
        const feeBefore = await usdt.balanceOf(feeWallet.address);
        await router.setFailNext(true);
        await expect(gateway.connect(user).buy(E('100'), E('1'), await deadline())).to.be.revertedWith(
            'MockRouter: fail',
        );
        expect(await usdt.balanceOf(user.address)).to.equal(userBefore);
        expect(await usdt.balanceOf(feeWallet.address)).to.equal(feeBefore);
    });

    it('13-14. a random user cannot change the fee or the fee wallet', async function () {
        const { gateway, stranger, feeWallet } = await deploy();
        await expect(gateway.connect(stranger).setFeeBps(1)).to.be.revertedWith('GW: not multisig');
        await expect(gateway.connect(stranger).setFeeRecipient(stranger.address)).to.be.revertedWith(
            'GW: not multisig',
        );
        expect(await gateway.feeRecipient()).to.equal(feeWallet.address);
    });

    it('15. the gateway cannot mint RACE', async function () {
        const { gateway, race, user } = await deploy();
        const names = gateway.interface.fragments.filter((item) => item.type === 'function').map((item) => item.name);
        expect(names).to.not.include('mint');
        const gatewayAddress = await gateway.getAddress();
        await network.provider.request({ method: 'hardhat_impersonateAccount', params: [gatewayAddress] });
        await network.provider.send('hardhat_setBalance', [gatewayAddress, '0x1000000000000000000']);
        const asGateway = await ethers.getSigner(gatewayAddress);
        const data = ethers.concat([
            '0x40c10f19',
            ethers.AbiCoder.defaultAbiCoder().encode(['address', 'uint256'], [user.address, 1n]),
        ]);
        await expect(asGateway.sendTransaction({ to: await race.getAddress(), data })).to.be.reverted;
    });

    it('16. a router reentrancy does not open a second buy', async function () {
        const { gateway, user, race, router, usdt } = await deploy();
        await usdt.mint(await router.getAddress(), E('10'));
        await router.approveToken(await usdt.getAddress(), await gateway.getAddress(), ethers.MaxUint256);
        await router.setAttackGateway(await gateway.getAddress());
        const before = await race.balanceOf(user.address);
        await gateway.connect(user).buy(E('100'), E('990'), await deadline());
        expect(await router.reentered()).to.equal(false);
        expect(await race.balanceOf(user.address) - before).to.equal(E('990'));
    });

    it('17. the fee cannot exceed the configured maximum', async function () {
        const { gateway, multisig } = await deploy();
        await expect(gateway.connect(multisig).setMaxFeeBps(10_001)).to.be.revertedWith('GW: fee ceiling');
        await gateway.connect(multisig).setMaxFeeBps(300);
        await expect(gateway.connect(multisig).setFeeBps(301)).to.be.revertedWith('GW: fee too high');
        expect(await gateway.feeBps()).to.equal(100n);
    });

    it('18. a direct router swap does not pay the gateway fee', async function () {
        const { user, usdt, race, router, pair, feeWallet } = await deploy();
        const feeBefore = await usdt.balanceOf(feeWallet.address);
        await usdt.connect(user).approve(await router.getAddress(), E('100'));
        const data = router.interface.encodeFunctionData('swapExactTokensForTokensSupportingFeeOnTransferTokens', [
            E('100'),
            E('1000'),
            [await usdt.getAddress(), await race.getAddress()],
            user.address,
            await deadline(),
        ]);
        await user.sendTransaction({ to: await router.getAddress(), data });
        expect(await usdt.balanceOf(feeWallet.address)).to.equal(feeBefore);
        expect(await race.balanceOf(await pair.getAddress())).to.be.gt(0n);
    });

    it('a pair that is not the factory pair is rejected', async function () {
        const { gateway, multisig, race, usdt } = await deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const bad = await Pair.deploy(await usdt.getAddress(), await usdt.getAddress());
        await expect(gateway.connect(multisig).setOfficialPair(await bad.getAddress())).to.be.revertedWith(
            'GW: unofficial pair',
        );
    });
});

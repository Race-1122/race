const { expect } = require('chai');
const { ethers, network } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceCoin integration', function () {
    const E = (value) => ethers.parseEther(String(value));

    async function throughMultisig(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(signers[0]).executeOperation(id);
    }

    it('gateway buys share the token anti-bot counter', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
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
            voters[0].address,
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
            race.interface.encodeFunctionData('setTradeLimits', [true, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0]),
        );
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transfer', [await pair.getAddress(), E(100000)]),
        );
        await gateway.connect(voters[0]).setOfficialPair(await pair.getAddress());
        await usdt.mint(user.address, E(1000));
        const Batch = await ethers.getContractFactory('RaceGatewayBatch');
        const batch = await Batch.deploy();
        await usdt.connect(user).transfer(await batch.getAddress(), E(200));
        await network.provider.request({ method: 'hardhat_impersonateAccount', params: [await batch.getAddress()] });
        await network.provider.send('hardhat_setBalance', [await batch.getAddress(), '0x1000000000000000000']);
        await usdt.connect(await ethers.getSigner(await batch.getAddress())).approve(await gateway.getAddress(), ethers.MaxUint256);
        const latest = await ethers.provider.getBlock('latest');
        await expect(
            batch.buyTwice(await gateway.getAddress(), E(100), E(1000), BigInt(latest.timestamp) + 3600n),
        ).to.be.revertedWith('R');
    });

    it('emergency mint executes immediately after three multisig approvals', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const admin = signers[7];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((signer) => signer.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const token = await race.getAddress();
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setAdminWallet', [admin.address]));
        const id = await ms.connect(voters[0]).submitEmergencyMint.staticCall(
            token,
            ethers.id('now'),
            admin.address,
            ethers.id('reason'),
            E(10),
        );
        await ms.connect(voters[0]).submitEmergencyMint(token, ethers.id('now'), admin.address, ethers.id('reason'), E(10));
        for (const signer of voters.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        expect((await ms.getOperation(id)).eta).to.equal(0n);
        await ms.connect(voters[1]).executeOperation(id);
        expect(await race.balanceOf(admin.address)).to.equal(E(10));
        expect(await race.totalSupply()).to.be.lte(await race.MAX_SUPPLY());
        expect(await race.expenseMinted()).to.be.lte(await race.EXPENSE_ALLOCATION());
    });
});

const { expect } = require('chai');
const { ethers } = require('hardhat');

describe('BUY distribution — full gross RACE to user', function () {
    const E = (v) => ethers.parseEther(String(v));
    const PRICE = E('0.4');
    const ROUTE_INTERNAL = 1;
    const SIDE_BUY = 1;

    async function throughMs(ms, voters, target, data) {
        const id = await ms.connect(voters[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(voters[0]).submitTimelockedTransaction(target, 0, data);
        for (const s of voters.slice(0, 3)) {
            await ms.connect(s).confirmOperation(id);
        }
        await ms.connect(voters[0]).executeOperation(id);
    }

    async function signAuth(controller, signer, user, amount, minOut, nonce, deadline) {
        const epoch = await controller.authEpoch();
        return signer.signTypedData(
            {
                name: 'RaceSwapController',
                version: '1',
                chainId: (await ethers.provider.getNetwork()).chainId,
                verifyingContract: await controller.getAddress(),
            },
            {
                SwapAuthorization: [
                    { name: 'user', type: 'address' },
                    { name: 'route', type: 'uint8' },
                    { name: 'side', type: 'uint8' },
                    { name: 'amount', type: 'uint256' },
                    { name: 'minOut', type: 'uint256' },
                    { name: 'nonce', type: 'uint256' },
                    { name: 'deadline', type: 'uint256' },
                    { name: 'authEpoch', type: 'uint256' },
                ],
            },
            {
                user: user.address,
                route: ROUTE_INTERNAL,
                side: SIDE_BUY,
                amount,
                minOut,
                nonce,
                deadline,
                authEpoch: epoch,
            },
        );
    }

    it('1 USDT @ 0.4 → user gets 2.5 RACE; vault only +0.55 USDT', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const admin = signers[9];
        const user = signers[8];
        const authSigner = signers[7];
        const feeWallet = signers[6];
        const wallets = [
            ethers.ZeroAddress,
            signers[10].address,
            signers[11].address,
            signers[12].address,
            signers[13].address,
        ];
        const bps = [5500, 2000, 1000, 1000, 500];

        const ms = await (await ethers.getContractFactory('RaceMultiSigV3')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('MockRaceTradingToken')).deploy();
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

        const vault = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            admin.address,
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            PRICE,
        );
        const ctrl = await (await ethers.getContractFactory('RaceSwapController')).deploy(
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            await vault.getAddress(),
            await router.getAddress(),
            feeWallet.address,
            authSigner.address,
        );

        await throughMs(
            ms,
            voters,
            await vault.getAddress(),
            vault.interface.encodeFunctionData('setExecutor', [await ctrl.getAddress()]),
        );
        await throughMs(
            ms,
            voters,
            await ctrl.getAddress(),
            ctrl.interface.encodeFunctionData('setDistributionConfig', [bps, wallets]),
        );
        await throughMs(
            ms,
            voters,
            await ctrl.getAddress(),
            ctrl.interface.encodeFunctionData('setDistributionEnabled', [true]),
        );

        await race.mint(admin.address, E(100));
        await usdt.mint(admin.address, E(100));
        await race.connect(admin).approve(await vault.getAddress(), E(25));
        await usdt.connect(admin).approve(await vault.getAddress(), E(10));
        await vault.connect(admin).addLiquidity(E(25), E(10));

        await usdt.mint(user.address, E(10));
        await usdt.connect(user).approve(await ctrl.getAddress(), E(10));

        const gross = E(1);
        const expectedRace = E('2.5');
        const [quoted] = await ctrl.quoteInternalBuy(gross);
        expect(quoted).to.equal(expectedRace);

        const dl = BigInt((await ethers.provider.getBlock('latest')).timestamp + 3600);
        const nonce = await ctrl.authNonces(user.address);
        const sig = await signAuth(ctrl, authSigner, user, gross, expectedRace, nonce, dl);

        const raceBefore = await race.balanceOf(user.address);
        const w1Before = await usdt.balanceOf(wallets[1]);
        const reserveUsdtBefore = await vault.reserveUsdt();

        await ctrl.connect(user).buyInternal(gross, expectedRace, dl, nonce, sig);

        expect(await race.balanceOf(user.address)).to.equal(raceBefore + expectedRace);
        expect(await vault.reserveUsdt()).to.equal(reserveUsdtBefore + E('0.55'));
        expect(await usdt.balanceOf(wallets[1])).to.equal(w1Before + E('0.2'));
    });
});

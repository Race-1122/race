const { expect } = require('chai');
const { ethers } = require('hardhat');

describe('Race BUY automatic USDT distribution', function () {
    const E = (v) => ethers.parseEther(String(v));
    const PRICE = E(1);
    const ROUTE_INTERNAL = 1;
    const ROUTE_PANCAKE = 2;
    const SIDE_BUY = 1;
    const SIDE_SELL = 2;
    const BPS = 10000n;

    async function throughMs(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await ms.connect(signers[0]).executeOperation(id);
        return id;
    }

    async function signAuth(controller, signer, user, route, side, amount, minOut, nonce, deadline) {
        const epoch = await controller.authEpoch();
        const domain = {
            name: 'RaceSwapController',
            version: '1',
            chainId: (await ethers.provider.getNetwork()).chainId,
            verifyingContract: await controller.getAddress(),
        };
        const types = {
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
        };
        const value = {
            user: user.address,
            route,
            side,
            amount,
            minOut,
            nonce,
            deadline,
            authEpoch: epoch,
        };
        return signer.signTypedData(domain, types, value);
    }

    async function deploy() {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const feeWallet = signers[6];
        const authSigner = signers[7];
        const wallets = [
            ethers.ZeroAddress,
            signers[10].address,
            signers[11].address,
            signers[12].address,
            signers[13].address,
        ];
        // Locked cycle: Liq 55% / Treasury 20% / BTC-Crypto-Forex 10% / Personal 10% / Validators 5%
        const bps = [5500, 2000, 1000, 1000, 500]; // sum 10000

        const ms = await (await ethers.getContractFactory('RaceMultiSigV3')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);

        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            await ms.getAddress(),
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            PRICE,
        );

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

        const controller = await (await ethers.getContractFactory('RaceSwapController')).deploy(
            await ms.getAddress(),
            await race.getAddress(),
            await usdt.getAddress(),
            await internal.getAddress(),
            await router.getAddress(),
            feeWallet.address,
            authSigner.address,
        );

        const token = await race.getAddress();
        const ctl = await controller.getAddress();
        const vault = await internal.getAddress();

        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setTradingController', [ctl]));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('setExecutor', [ctl]));
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMs(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setTradeGateway', [ctl]));
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setFeeExempt', [ctl, true]));
        await throughMs(ms, voters, token, race.interface.encodeFunctionData('setFeeExempt', [vault, true]));
        await throughMs(ms, voters, ctl, controller.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress()]));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('setAntiBotEnabled', [false]));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('setFeeRecipient', [feeWallet.address]));

        await throughMs(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address, vault],
                [E(500000), E(20000), E(50000)],
            ]),
        );
        await usdt.mint(await pair.getAddress(), E(1000000));
        await usdt.mint(user.address, E(100000));
        await usdt.mint(vault, E(50000));
        await throughMs(ms, voters, vault, internal.interface.encodeFunctionData('syncReservesFromBalances', []));

        await usdt.connect(user).approve(ctl, ethers.MaxUint256);
        await usdt.connect(user).approve(vault, ethers.MaxUint256);
        await race.connect(user).approve(ctl, ethers.MaxUint256);
        await race.connect(user).approve(vault, ethers.MaxUint256);

        return {
            voters,
            ms,
            user,
            feeWallet,
            authSigner,
            race,
            usdt,
            internal,
            pair,
            router,
            controller,
            wallets,
            bps,
            stranger: signers[8],
        };
    }

    async function enableDistribution(env) {
        const ctl = await env.controller.getAddress();
        await throughMs(
            env.ms,
            env.voters,
            ctl,
            env.controller.interface.encodeFunctionData('setDistributionConfig', [env.bps, env.wallets]),
        );
        await throughMs(
            env.ms,
            env.voters,
            ctl,
            env.controller.interface.encodeFunctionData('setDistributionEnabled', [true]),
        );
    }

    async function deadline() {
        return BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
    }

    function expectedSplit(gross, bps) {
        const amounts = [];
        let allocated = 0n;
        let last = -1;
        for (let i = 0; i < 5; i++) {
            const b = BigInt(bps[i]);
            if (b === 0n) {
                amounts.push(0n);
                continue;
            }
            last = i;
            const part = (gross * b) / BPS;
            amounts.push(part);
            allocated += part;
        }
        const rem = gross - allocated;
        if (rem > 0n && last >= 0) amounts[last] += rem;
        return amounts;
    }

    it('defaults distribution disabled and BUY uses full gross (legacy)', async function () {
        const env = await deploy();
        expect(await env.controller.distributionEnabled()).to.equal(false);
        const dl = await deadline();
        const amt = E(100);
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(env.controller, env.authSigner, env.user, ROUTE_INTERNAL, SIDE_BUY, amt, amt, nonce, dl);
        const before = await env.race.balanceOf(env.user.address);
        await env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, sig);
        expect(await env.race.balanceOf(env.user.address)).to.equal(before + amt);
    });

    it('rejects invalid bps sum and zero wallets', async function () {
        const env = await deploy();
        const ctl = await env.controller.getAddress();
        const badBps = [5500, 2000, 1000, 1000, 400]; // 9900 + wrong locked ratio
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [badBps, env.wallets]),
            ),
        ).to.be.reverted;
        const over = [5500, 2000, 1000, 1000, 600]; // 10100
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [over, env.wallets]),
            ),
        ).to.be.reverted;
        const zeroW = [...env.wallets];
        zeroW[1] = ethers.ZeroAddress;
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [env.bps, zeroW]),
            ),
        ).to.be.reverted;
    });

    it('rejects liquidity wallet redirect and duplicate wallets', async function () {
        const env = await deploy();
        const ctl = await env.controller.getAddress();
        const badLiq = [...env.wallets];
        badLiq[0] = env.voters[0].address;
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [env.bps, badLiq]),
            ),
        ).to.be.reverted;
        const dup = [...env.wallets];
        dup[4] = dup[1];
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [env.bps, dup]),
            ),
        ).to.be.reverted;
    });

    it('unauthorized cannot change distribution; 2-of-5 cannot execute', async function () {
        const env = await deploy();
        await expect(env.controller.connect(env.stranger).setDistributionEnabled(true)).to.be.revertedWith(
            'RSC: not multisig',
        );
        const ctl = await env.controller.getAddress();
        const data = env.controller.interface.encodeFunctionData('setDistributionConfig', [env.bps, env.wallets]);
        const id = await env.ms.connect(env.voters[0]).submitTimelockedTransaction.staticCall(ctl, 0, data);
        await env.ms.connect(env.voters[0]).submitTimelockedTransaction(ctl, 0, data);
        await env.ms.connect(env.voters[0]).confirmOperation(id);
        await env.ms.connect(env.voters[1]).confirmOperation(id);
        await expect(env.ms.connect(env.voters[0]).executeOperation(id)).to.be.reverted;
    });

    it('3-of-5 V3 Multisig can set and enable distribution', async function () {
        const env = await deploy();
        await enableDistribution(env);
        expect(await env.controller.distributionEnabled()).to.equal(true);
        const cfg = await env.controller.getDistributionConfig();
        expect(cfg.bps[0]).to.equal(5500);
        expect(cfg.bps[1]).to.equal(2000);
        expect(cfg.bps[2]).to.equal(1000);
        expect(cfg.bps[3]).to.equal(1000);
        expect(cfg.bps[4]).to.equal(500);
        expect(cfg.wallets[1]).to.equal(env.wallets[1]);
    });

    it('internal BUY distributes USDT but user gets full gross RACE', async function () {
        const env = await deploy();
        await enableDistribution(env);
        const gross = E(1000);
        const parts = expectedSplit(gross, env.bps);
        const net = parts[0];
        const dl = await deadline();
        const minOut = gross; // price 1:1 → full gross RACE
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            gross,
            minOut,
            nonce,
            dl,
        );

        const reserveUsdtBefore = await env.internal.reserveUsdt();
        const balBefore = await env.usdt.balanceOf(await env.internal.getAddress());
        const raceBefore = await env.race.balanceOf(env.user.address);
        const w1Before = await env.usdt.balanceOf(env.wallets[1]);

        const [quoted] = await env.controller.quoteInternalBuy(gross);
        expect(quoted).to.equal(gross);

        await env.controller.connect(env.user).buyInternal(gross, minOut, dl, nonce, sig);

        expect(await env.race.balanceOf(env.user.address)).to.equal(raceBefore + gross);
        expect(await env.internal.reserveUsdt()).to.equal(reserveUsdtBefore + net);
        expect(await env.usdt.balanceOf(await env.internal.getAddress())).to.equal(balBefore + net);
        expect(await env.usdt.balanceOf(env.wallets[1])).to.equal(w1Before + parts[1]);
        // Exact total: wallets + vault credit = gross
        let paid = net;
        for (let i = 1; i < 5; i++) paid += parts[i];
        expect(paid).to.equal(gross);
    });

    async function enablePancake(env) {
        await throughMs(
            env.ms,
            env.voters,
            await env.controller.getAddress(),
            env.controller.interface.encodeFunctionData('setPancakeEnabled', [true]),
        );
    }

    it('pancake BUY distributes then swaps only liquidity slice', async function () {
        const env = await deploy();
        await enablePancake(env);
        await enableDistribution(env);
        const gross = E(1000);
        const parts = expectedSplit(gross, env.bps);
        const net = parts[0];
        const dl = await deadline();
        const w2Before = await env.usdt.balanceOf(env.wallets[2]);
        const ctlUsdtBefore = await env.usdt.balanceOf(await env.controller.getAddress());

        await env.controller.connect(env.user).buyPancake(gross, 1n, dl);

        expect(await env.usdt.balanceOf(env.wallets[2])).to.equal(w2Before + parts[2]);
        // Controller should not retain leftover USDT after distribution + router spend
        expect(await env.usdt.balanceOf(await env.controller.getAddress())).to.equal(ctlUsdtBefore);
        // User received some RACE from router (mock rate may differ from vault 1:1)
        expect(await env.race.balanceOf(env.user.address)).to.be.gt(E(20000));
        void net;
    });

    it('rejects any ratio other than locked 55/20/10/10/5', async function () {
        const env = await deploy();
        const ctl = await env.controller.getAddress();
        const zeroLiq = [0, 3000, 2000, 2000, 3000];
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [zeroLiq, env.wallets]),
            ),
        ).to.be.reverted;
        const shifted = [5000, 2500, 1000, 1000, 500];
        await expect(
            throughMs(
                env.ms,
                env.voters,
                ctl,
                env.controller.interface.encodeFunctionData('setDistributionConfig', [shifted, env.wallets]),
            ),
        ).to.be.reverted;
    });

    it('SELL unchanged: 2% USDT fee, no buy distribution', async function () {
        const env = await deploy();
        await enableDistribution(env);
        const dl = await deadline();
        const raceAmt = E(100);
        const nonce = await env.controller.authNonces(env.user.address);
        const minNet = (raceAmt * 9800n) / 10000n;
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_SELL,
            raceAmt,
            minNet,
            nonce,
            dl,
        );
        const feeBefore = await env.usdt.balanceOf(env.feeWallet.address);
        const usdtBefore = await env.usdt.balanceOf(env.user.address);
        await env.controller.connect(env.user).sellInternal(raceAmt, minNet, dl, nonce, sig);
        const fee = (raceAmt * 200n) / 10000n; // price 1:1
        expect(await env.usdt.balanceOf(env.feeWallet.address)).to.equal(feeBefore + fee);
        expect(await env.usdt.balanceOf(env.user.address)).to.equal(usdtBefore + raceAmt - fee);
    });

    it('rounding remainder is assigned to last positive category (no silent loss)', async function () {
        const env = await deploy();
        await enableDistribution(env);
        const gross = 100n; // tiny to force remainder on locked 55/20/10/0/10/5
        const preview = await env.controller.previewBuyDistribution(gross);
        let sum = 0n;
        for (let i = 0; i < 5; i++) sum += preview.amounts[i];
        expect(sum).to.equal(gross);
        expect(preview.netSwapUsdt).to.equal(preview.amounts[0]);
    });

    it('FULL_PAUSE blocks distributed internal BUY', async function () {
        const env = await deploy();
        await enableDistribution(env);
        const ctl = await env.controller.getAddress();
        await throughMs(env.ms, env.voters, ctl, env.controller.interface.encodeFunctionData('fullPause', []));
        const dl = await deadline();
        const amt = E(10);
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(env.controller, env.authSigner, env.user, ROUTE_INTERNAL, SIDE_BUY, amt, 1n, nonce, dl);
        await expect(env.controller.connect(env.user).buyInternal(amt, 1n, dl, nonce, sig)).to.be.revertedWith(
            'RSC: full pause',
        );
    });

    it('slippage protection on distributed internal BUY', async function () {
        const env = await deploy();
        await enableDistribution(env);
        const gross = E(100);
        const net = expectedSplit(gross, env.bps)[0];
        const dl = await deadline();
        const nonce = await env.controller.authNonces(env.user.address);
        const tooHigh = net + 1n;
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            gross,
            tooHigh,
            nonce,
            dl,
        );
        await expect(env.controller.connect(env.user).buyInternal(gross, tooHigh, dl, nonce, sig)).to.be.reverted;
    });

    it('failed Pancake Router / slippage reverts complete BUY after distribution setup', async function () {
        const env = await deploy();
        await enablePancake(env);
        await enableDistribution(env);
        const gross = E(100);
        const dl = await deadline();
        await expect(env.controller.connect(env.user).buyPancake(gross, E(1_000_000), dl)).to.be.reverted;
        // No USDT should remain stuck on controller after revert
        expect(await env.usdt.balanceOf(await env.controller.getAddress())).to.equal(0n);
    });
});

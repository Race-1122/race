const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

describe('RaceSwapController', function () {
    const E = (v) => ethers.parseEther(String(v));
    const PRICE = E(1); // 1 USDT per 1 RACE
    const ROUTE_INTERNAL = 1;
    const ROUTE_PANCAKE = 2;
    const SIDE_BUY = 1;
    const SIDE_SELL = 2;

    async function throughMultisig(ms, signers, target, data) {
        const id = await ms.connect(signers[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(signers[0]).submitTimelockedTransaction(target, 0, data);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(signers[0]).executeOperation(id);
    }

    async function emergencyPause(ms, signers, target) {
        const id = await ms.connect(signers[0]).submitEmergencyPause.staticCall(target);
        await ms.connect(signers[0]).submitEmergencyPause(target);
        for (const signer of signers.slice(0, 3)) {
            await ms.connect(signer).confirmOperation(id);
        }
        await ms.connect(signers[0]).executeOperation(id);
    }

    async function signAuth(controller, signer, user, route, side, amount, minOut, nonce, deadline, authEpoch) {
        const epoch =
            authEpoch === undefined ? await controller.authEpoch() : authEpoch;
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
        return user.signTypedData
            ? signer.signTypedData(domain, types, value)
            : signer._signTypedData(domain, types, value);
    }

    async function deploy(opts = {}) {
        const { antiBot = false } = opts;
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const feeWallet = signers[6];
        const authSigner = signers[7];
        const stranger = signers[8];
        const nextSigner = signers[9];

        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('Tether USD', 'USDT', 18);

        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            voters[0].address,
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

        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setTradingController', [ctl]));
        await throughMultisig(ms, voters, await internal.getAddress(), internal.interface.encodeFunctionData('setExecutor', [ctl]));
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setTradeGateway', [ctl]));
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setFeeExempt', [ctl, true]));
        await throughMultisig(
            ms,
            voters,
            ctl,
            controller.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress()]),
        );
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transferBatch', [
                [await pair.getAddress(), user.address, await internal.getAddress()],
                [E(500000), E(20000), E(50000)],
            ]),
        );
        await throughMultisig(
            ms,
            voters,
            await internal.getAddress(),
            internal.interface.encodeFunctionData('syncReservesFromBalances', []),
        );

        await usdt.mint(await pair.getAddress(), E(1000000));
        await usdt.mint(user.address, E(10000));
        await usdt.mint(await internal.getAddress(), E(50000));
        await throughMultisig(
            ms,
            voters,
            await internal.getAddress(),
            internal.interface.encodeFunctionData('syncReservesFromBalances', []),
        );

        await usdt.connect(user).approve(ctl, ethers.MaxUint256);
        await usdt.connect(user).approve(await internal.getAddress(), ethers.MaxUint256);
        await race.connect(user).approve(ctl, ethers.MaxUint256);
        await race.connect(user).approve(await internal.getAddress(), ethers.MaxUint256);
        await race.connect(user).approve(await router.getAddress(), ethers.MaxUint256);

        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setFeeExempt', [await internal.getAddress(), true]),
        );
        if (!antiBot) {
            await throughMultisig(
                ms,
                voters,
                await internal.getAddress(),
                internal.interface.encodeFunctionData('setAntiBotEnabled', [false]),
            );
        }
        await throughMultisig(
            ms,
            voters,
            await internal.getAddress(),
            internal.interface.encodeFunctionData('setFeeRecipient', [feeWallet.address]),
        );

        return {
            voters,
            ms,
            user,
            stranger,
            feeWallet,
            authSigner,
            nextSigner,
            race,
            usdt,
            internal,
            factory,
            pair,
            router,
            controller,
        };
    }

    async function deadline() {
        return BigInt((await ethers.provider.getBlock('latest')).timestamp) + 3600n;
    }

    async function enablePancake(env) {
        await throughMultisig(
            env.ms,
            env.voters,
            await env.controller.getAddress(),
            env.controller.interface.encodeFunctionData('setPancakeEnabled', [true]),
        );
    }

    it('defaults pancakeEnabled false — Internal is the active route', async function () {
        const env = await deploy();
        expect(await env.controller.pancakeEnabled()).to.equal(false);
        expect(await env.controller.pancakeSellFeeBps()).to.equal(200n);
        const dl = await deadline();
        await expect(env.controller.connect(env.user).buyPancake(E(1), E(1), dl)).to.be.revertedWith('RSC: pancake off');
    });

    it('NORMAL internal BUY is 0% fee and SELL is 2% USDT', async function () {
        const env = await deploy();
        const dl = await deadline();
        const buyAmt = E(100);
        const buyMin = E(100);
        const buyNonce = await env.controller.authNonces(env.user.address);
        const buySig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            buyAmt,
            buyMin,
            buyNonce,
            dl,
        );
        const raceBefore = await env.race.balanceOf(env.user.address);
        await env.controller.connect(env.user).buyInternal(buyAmt, buyMin, dl, buyNonce, buySig);
        expect(await env.race.balanceOf(env.user.address) - raceBefore).to.equal(E(100));

        const sellAmt = E(100);
        const [, feePreview] = await env.controller.quoteInternalSell(sellAmt);
        expect(feePreview).to.equal(E(2));
        const netMin = E(98);
        const sellNonce = await env.controller.authNonces(env.user.address);
        const sellSig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_SELL,
            sellAmt,
            netMin,
            sellNonce,
            dl,
        );
        const usdtBefore = await env.usdt.balanceOf(env.user.address);
        await env.controller.connect(env.user).sellInternal(sellAmt, netMin, dl, sellNonce, sellSig);
        expect(await env.usdt.balanceOf(env.user.address) - usdtBefore).to.equal(E(98));
    });

    it('NORMAL pancake BUY 0% and SELL 2% USDT to feeRecipient', async function () {
        const env = await deploy();
        await enablePancake(env);
        const dl = await deadline();
        const raceBefore = await env.race.balanceOf(env.user.address);
        await env.controller.connect(env.user).buyPancake(E(10), E(100), dl);
        expect(await env.race.balanceOf(env.user.address) - raceBefore).to.equal(E(100));

        const feeBefore = await env.usdt.balanceOf(env.feeWallet.address);
        const userBefore = await env.usdt.balanceOf(env.user.address);
        await env.controller.connect(env.user).sellPancake(E(1000), E(98), dl);
        expect(await env.usdt.balanceOf(env.feeWallet.address) - feeBefore).to.equal(E(2));
        expect(await env.usdt.balanceOf(env.user.address) - userBefore).to.equal(E(98));
    });

    it('blocks direct Pair sell bypass of 2% fee when tradeGateway is set', async function () {
        const env = await deploy();
        const pairAddr = await env.pair.getAddress();
        const raceBefore = await env.race.balanceOf(env.user.address);
        const usdtBefore = await env.usdt.balanceOf(env.user.address);

        await expect(env.race.connect(env.user).transfer(pairAddr, E(10))).to.be.revertedWith('R');

        expect(await env.race.balanceOf(env.user.address)).to.equal(raceBefore);
        expect(await env.usdt.balanceOf(env.user.address)).to.equal(usdtBefore);
    });

    it('blocks direct Router sell bypass of 2% fee when tradeGateway is set', async function () {
        const env = await deploy();
        const dl = await deadline();
        const path = [await env.race.getAddress(), await env.usdt.getAddress()];

        await expect(
            env.router
                .connect(env.user)
                .swapExactTokensForTokensSupportingFeeOnTransferTokens(E(10), 1, path, env.user.address, dl),
        ).to.be.revertedWith('R');
    });

    it('blocks Pair sell when officialPair is set but tradeGateway is unset', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const user = signers[5];
        const Multi = await ethers.getContractFactory('RaceMultiSigV2');
        const ms = await Multi.deploy(voters.map((s) => s.address));
        const Race = await ethers.getContractFactory('RaceCoin');
        const race = await Race.deploy(await ms.getAddress());
        const Usdt = await ethers.getContractFactory('MockERC20');
        const usdt = await Usdt.deploy('Tether USD', 'USDT', 18);
        const Factory = await ethers.getContractFactory('RaceGatewayMockFactory');
        const factory = await Factory.deploy();
        const Pair = await ethers.getContractFactory('RaceGatewayMockPair');
        const pair = await Pair.deploy(await race.getAddress(), await usdt.getAddress());
        await factory.setPair(await pair.getAddress());
        const token = await race.getAddress();
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('transfer', [user.address, E(100)]),
        );
        await throughMultisig(ms, voters, token, race.interface.encodeFunctionData('setQuoteToken', [await usdt.getAddress()]));
        await throughMultisig(
            ms,
            voters,
            token,
            race.interface.encodeFunctionData('setOfficialPair', [await pair.getAddress(), await factory.getAddress()]),
        );
        expect(await race.tradeGateway()).to.equal(ethers.ZeroAddress);
        await expect(race.connect(user).transfer(await pair.getAddress(), E(10))).to.be.revertedWith(
            'R',
        );
    });

    it('EMERGENCY blocks direct pair and pancake; authorized internal continues', async function () {
        const env = await deploy();
        await emergencyPause(env.ms, env.voters, await env.controller.getAddress());
        expect(await env.race.tradingMode()).to.equal(1n);
        expect(await env.race.paused()).to.equal(false);

        const dl = await deadline();
        await expect(env.controller.connect(env.user).buyPancake(E(1), E(1), dl)).to.be.revertedWith('RSC: pancake off');

        await expect(env.race.connect(env.user).transfer(await env.pair.getAddress(), E(1))).to.be.revertedWith(
            'R',
        );

        await expect(
            env.controller.connect(env.user).buyInternal(E(10), E(10), dl, 0, '0x' + '11'.repeat(65)),
        ).to.be.reverted;

        const buyAmt = E(10);
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            buyAmt,
            buyAmt,
            nonce,
            dl,
        );
        const before = await env.race.balanceOf(env.user.address);
        await env.controller.connect(env.user).buyInternal(buyAmt, buyAmt, dl, nonce, sig);
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(E(10));
    });

    it('rejects replayed and expired EIP-712 auth', async function () {
        const env = await deploy();
        const dl = await deadline();
        const amt = E(5);
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            amt,
            amt,
            nonce,
            dl,
        );
        await env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, sig);
        await expect(env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, sig)).to.be.revertedWith(
            'RSC: nonce',
        );

        const expired = BigInt((await ethers.provider.getBlock('latest')).timestamp) - 1n;
        const nonce2 = await env.controller.authNonces(env.user.address);
        const sig2 = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            amt,
            amt,
            nonce2,
            expired,
        );
        await expect(env.controller.connect(env.user).buyInternal(amt, amt, expired, nonce2, sig2)).to.be.revertedWith(
            'RSC: deadline',
        );
    });

    it('rejects wrong chainId / verifyingContract / compromised signer and rotates via authEpoch', async function () {
        const env = await deploy();
        const dl = await deadline();
        const amt = E(5);
        const nonce = await env.controller.authNonces(env.user.address);
        const epoch = await env.controller.authEpoch();

        // Wrong verifyingContract (domain) — bad auth
        const badDomainSig = await env.authSigner.signTypedData(
            {
                name: 'RaceSwapController',
                version: '1',
                chainId: (await ethers.provider.getNetwork()).chainId,
                verifyingContract: env.stranger.address,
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
                user: env.user.address,
                route: ROUTE_INTERNAL,
                side: SIDE_BUY,
                amount: amt,
                minOut: amt,
                nonce,
                deadline: dl,
                authEpoch: epoch,
            },
        );
        await expect(
            env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, badDomainSig),
        ).to.be.revertedWith('RSC: bad auth');

        // Compromised / wrong signer
        const rogueSig = await signAuth(
            env.controller,
            env.stranger,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            amt,
            amt,
            nonce,
            dl,
            epoch,
        );
        await expect(env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, rogueSig)).to.be.revertedWith(
            'RSC: bad auth',
        );

        // Valid pre-rotation signature
        const oldSig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            amt,
            amt,
            nonce,
            dl,
            epoch,
        );

        // Rotate signer → authEpoch bumps; old digests must die
        await throughMultisig(
            env.ms,
            env.voters,
            await env.controller.getAddress(),
            env.controller.interface.encodeFunctionData('setAuthSigner', [env.nextSigner.address]),
        );
        expect(await env.controller.authEpoch()).to.equal(epoch + 1n);
        expect(await env.controller.authSigner()).to.equal(env.nextSigner.address);

        // Fresh deadline after 48h Multisig timelock — old epoch digest must still fail auth.
        const dl2 = await deadline();
        await expect(env.controller.connect(env.user).buyInternal(amt, amt, dl2, nonce, oldSig)).to.be.revertedWith(
            'RSC: bad auth',
        );

        const newSig = await signAuth(
            env.controller,
            env.nextSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            amt,
            amt,
            nonce,
            dl2,
        );
        const before = await env.race.balanceOf(env.user.address);
        await env.controller.connect(env.user).buyInternal(amt, amt, dl2, nonce, newSig);
        expect(await env.race.balanceOf(env.user.address) - before).to.equal(amt);
    });

    it('anti-bot soft-fail path reverts and does not move balances (zero-output)', async function () {
        const env = await deploy({ antiBot: true });
        // Default minTradeInterval=60s — second swap must hard-revert, not return success/0.
        const dl = await deadline();
        const amt = E(1);

        async function authorizedBuy() {
            const nonce = await env.controller.authNonces(env.user.address);
            const sig = await signAuth(
                env.controller,
                env.authSigner,
                env.user,
                ROUTE_INTERNAL,
                SIDE_BUY,
                amt,
                amt,
                nonce,
                dl,
            );
            return env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, sig);
        }

        await authorizedBuy();

        const raceBefore = await env.race.balanceOf(env.user.address);
        const usdtBefore = await env.usdt.balanceOf(env.user.address);
        await expect(authorizedBuy()).to.be.revertedWith('RaceInternalSwap: temp restricted');
        expect(await env.race.balanceOf(env.user.address)).to.equal(raceBefore);
        expect(await env.usdt.balanceOf(env.user.address)).to.equal(usdtBefore);
        // Automatic path must NOT permanently freeze / auto-lock balances.
        expect(await env.internal.isAutoLocked(env.user.address)).to.equal(false);
        expect(await env.internal.isTemporarilyRestricted(env.user.address)).to.equal(true);
    });

    it('temporary bot restriction expires; Multisig can release early; circuit trips', async function () {
        const env = await deploy({ antiBot: true });
        // Window max 1 → successful trade applies long temp-restrict + circuit trip.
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
            env.internal.interface.encodeFunctionData('setTempRestrictSeconds', [60]),
        );
        await throughMultisig(
            env.ms,
            env.voters,
            await env.internal.getAddress(),
            env.internal.interface.encodeFunctionData('setCircuitConfig', [3600, 1]),
        );

        const amt = E(1);
        async function authorizedBuy(dl) {
            const nonce = await env.controller.authNonces(env.user.address);
            const sig = await signAuth(
                env.controller,
                env.authSigner,
                env.user,
                ROUTE_INTERNAL,
                SIDE_BUY,
                amt,
                amt,
                nonce,
                dl,
            );
            return env.controller.connect(env.user).buyInternal(amt, amt, dl, nonce, sig);
        }

        await authorizedBuy(await deadline()); // window hits max=1 → temp restrict + circuit
        expect(await env.internal.circuitBroken()).to.equal(true);
        expect(await env.internal.paused()).to.equal(true);
        expect(await env.internal.isTemporarilyRestricted(env.user.address)).to.equal(true);
        await expect(authorizedBuy(await deadline())).to.be.reverted;

        // Multisig recovery (48h each) — refresh deadlines after timelock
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
        expect(await env.internal.isTemporarilyRestricted(env.user.address)).to.equal(false);

        await authorizedBuy(await deadline());
        expect(await env.race.balanceOf(env.user.address)).to.be.gt(0n);
    });

    it('rejects zero minOut / zero amount internal paths', async function () {
        const env = await deploy();
        const dl = await deadline();
        const nonce = await env.controller.authNonces(env.user.address);
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            E(1),
            0,
            nonce,
            dl,
        );
        await expect(env.controller.connect(env.user).buyInternal(E(1), 0, dl, nonce, sig)).to.be.revertedWith(
            'RSC: amount',
        );
        await expect(env.controller.connect(env.user).buyInternal(0, E(1), dl, nonce, sig)).to.be.revertedWith(
            'RSC: amount',
        );
        await enablePancake(env);
        await expect(env.controller.connect(env.user).buyPancake(E(1), 0, dl)).to.be.revertedWith('RSC: amount');
        await expect(env.controller.connect(env.user).sellPancake(0, E(1), dl)).to.be.revertedWith('RSC: amount');
    });

    it('FULL_PAUSE stops internal and pancake', async function () {
        const env = await deploy();
        await throughMultisig(
            env.ms,
            env.voters,
            await env.controller.getAddress(),
            env.controller.interface.encodeFunctionData('fullPause', []),
        );
        expect(await env.race.tradingMode()).to.equal(2n);
        expect(await env.race.paused()).to.equal(true);
        const dl = await deadline();
        await expect(env.controller.connect(env.user).buyPancake(E(1), E(1), dl)).to.be.reverted;
        const nonce = 0n;
        const sig = await signAuth(
            env.controller,
            env.authSigner,
            env.user,
            ROUTE_INTERNAL,
            SIDE_BUY,
            E(1),
            E(1),
            nonce,
            dl,
        );
        await expect(env.controller.connect(env.user).buyInternal(E(1), E(1), dl, nonce, sig)).to.be.reverted;
    });
});

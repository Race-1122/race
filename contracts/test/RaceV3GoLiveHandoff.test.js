const { expect } = require('chai');
const { ethers } = require('hardhat');

/**
 * Local-only Final Go-Live verification for V3 stack wiring.
 * No Testnet broadcast. Does not touch live V2 ops.
 */
describe('RACE V3 Final Go-Live Verification (local)', function () {
    const E = (v) => ethers.parseEther(String(v));

    async function deployV3Stack() {
        const accounts = await ethers.getSigners();
        const voters = accounts.slice(0, 5);
        const deployer = accounts[0];
        const feeWallet = accounts[6];
        const authSigner = accounts[7];
        const settlement = accounts[8];
        const pool = accounts[9];

        const ms = await (await ethers.getContractFactory('RaceMultiSigV3')).deploy(voters.map((s) => s.address));
        const v3 = await ms.getAddress();
        expect(await ms.TIMELOCK()).to.equal(0n);
        expect(await ms.REQUIRED()).to.equal(3n);

        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(v3);
        const usdt = await (await ethers.getContractFactory('MockERC20')).deploy('USDT', 'USDT', 18);

        const internal = await (await ethers.getContractFactory('RaceInternalSwap')).deploy(
            v3, // admin = V3
            v3, // multisig = V3
            await race.getAddress(),
            await usdt.getAddress(),
            E(1),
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
            v3,
            await race.getAddress(),
            await usdt.getAddress(),
            await internal.getAddress(),
            await router.getAddress(),
            feeWallet.address,
            authSigner.address,
        );

        const vault = await (await ethers.getContractFactory('RaceIncomeVault')).deploy(
            deployer.address,
            await usdt.getAddress(),
            settlement.address,
            feeWallet.address,
            pool.address,
        );

        return {
            voters,
            deployer,
            feeWallet,
            ms,
            v3,
            race,
            usdt,
            internal,
            controller,
            vault,
            pair,
            router,
            factory,
        };
    }

    async function v3Exec(ms, voters, target, data) {
        const id = await ms.connect(voters[0]).submitTimelockedTransaction.staticCall(target, 0, data);
        await ms.connect(voters[0]).submitTimelockedTransaction(target, 0, data);
        for (const v of voters.slice(0, 3)) {
            await ms.connect(v).confirmOperation(id);
        }
        // TIMELOCK=0 — no time increase
        await ms.connect(voters[0]).executeOperation(id);
        return id;
    }

    it('1. IncomeVault Ownable2Step: V3 acceptOwnership → owner=V3, pendingOwner=0', async function () {
        const { voters, deployer, ms, v3, vault } = await deployV3Stack();

        expect(await vault.owner()).to.equal(deployer.address);
        expect(await vault.pendingOwner()).to.equal(ethers.ZeroAddress);

        await vault.connect(deployer).transferOwnership(v3);
        expect(await vault.pendingOwner()).to.equal(v3);
        expect(await vault.owner()).to.equal(deployer.address);

        // Two approvals cannot accept
        const data = vault.interface.encodeFunctionData('acceptOwnership', []);
        const id = await ms.connect(voters[0]).submitTimelockedTransaction.staticCall(await vault.getAddress(), 0, data);
        await ms.connect(voters[0]).submitTimelockedTransaction(await vault.getAddress(), 0, data);
        await ms.connect(voters[0]).confirmOperation(id);
        await ms.connect(voters[1]).confirmOperation(id);
        await expect(ms.connect(voters[0]).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: need 3');

        await ms.connect(voters[2]).confirmOperation(id);
        await ms.connect(voters[0]).executeOperation(id);

        expect(await vault.owner()).to.equal(v3);
        expect(await vault.pendingOwner()).to.equal(ethers.ZeroAddress);

        // Deployer lost onlyOwner
        await expect(vault.connect(deployer).pause()).to.be.revertedWithCustomError(vault, 'OwnableUnauthorizedAccount');
    });

    it('2. InternalSwap admin and multisig are both V3; deployer has no admin', async function () {
        const { deployer, v3, internal } = await deployV3Stack();
        expect(await internal.admin()).to.equal(v3);
        expect(await internal.multisig()).to.equal(v3);
        await expect(internal.connect(deployer).rescueStuck(await internal.usdtToken(), deployer.address, 1n)).to.be.revertedWith(
            'RaceInternalSwap: not admin',
        );
        await expect(internal.connect(deployer).setExecutor(deployer.address)).to.be.revertedWith(
            'RaceInternalSwap: not multisig',
        );
    });

    it('3. BUY 0% / SELL 2% USDT / transferFee default 0%', async function () {
        const { race, internal, controller } = await deployV3Stack();
        expect(await internal.BUY_FEE_BPS()).to.equal(0n);
        expect(await internal.SELL_FEE_BPS()).to.equal(200n);
        expect(await controller.BUY_FEE_BPS()).to.equal(0n);
        expect(await controller.SELL_FEE_BPS()).to.equal(200n);
        expect(await race.transferFeeBps()).to.equal(0n);
        expect(await race.MAX_TRANSFER_FEE_BPS()).to.equal(400n);

        const [raceOut, buyFee] = await internal.quoteBuyRaceOut(E(100));
        expect(buyFee).to.equal(0n);
        expect(raceOut).to.equal(E(100));
        const [usdtOut, sellFee] = await internal.quoteSellUsdtOut(E(100));
        expect(sellFee).to.equal(E(2)); // 2% of 100
        expect(usdtOut).to.equal(E(98));
    });

    it('4. Internal reserves and Pancake pair balances stay separate after seed', async function () {
        const { voters, ms, v3, race, usdt, internal, pair, controller } = await deployV3Stack();

        // admin=multisig=V3 → addLiquidity / depositBoth only via 3-of-5 Multisig (not random EOA).
        const seed = E(1000);
        const vault = await internal.getAddress();
        await usdt.mint(v3, seed);
        await v3Exec(ms, voters, await race.getAddress(), race.interface.encodeFunctionData('approve', [vault, seed]));
        await v3Exec(ms, voters, await usdt.getAddress(), usdt.interface.encodeFunctionData('approve', [vault, seed]));
        await v3Exec(
            ms,
            voters,
            vault,
            internal.interface.encodeFunctionData('addLiquidity', [seed, seed]),
        );

        const [rRace, rUsdt] = await internal.getReserves();
        expect(rRace).to.equal(seed);
        expect(rUsdt).to.equal(seed);

        // Pancake mock pair still empty — separate accounting
        expect(await race.balanceOf(await pair.getAddress())).to.equal(0n);
        expect(await usdt.balanceOf(await pair.getAddress())).to.equal(0n);

        // Fund pair separately (simulate LP add)
        const lp = E(50);
        await v3Exec(ms, voters, await race.getAddress(), race.interface.encodeFunctionData('transfer', [await pair.getAddress(), lp]));
        await usdt.mint(await pair.getAddress(), lp);

        expect(await race.balanceOf(await pair.getAddress())).to.equal(lp);
        expect(await usdt.balanceOf(await pair.getAddress())).to.equal(lp);
        // Internal unchanged
        expect((await internal.getReserves())[0]).to.equal(seed);
        expect((await internal.getReserves())[1]).to.equal(seed);

        // Controller multisig is V3
        expect(await controller.multisig()).to.equal(v3);
        expect(await race.multisig()).to.equal(v3);
    });

    it('5. Constructor-shaped config calldata matches intended selectors (static encode audit)', async function () {
        const { race, internal, controller, vault, v3, usdt } = await deployV3Stack();
        const ctl = await controller.getAddress();
        const internalAddr = await internal.getAddress();
        const usdtAddr = await usdt.getAddress();
        const feeRecipient = await controller.feeRecipient();

        const calls = [
            { fn: 'setQuoteToken', data: race.interface.encodeFunctionData('setQuoteToken', [usdtAddr]) },
            { fn: 'setFeeExempt', data: race.interface.encodeFunctionData('setFeeExempt', [ctl, true]) },
            { fn: 'setTradeGateway', data: race.interface.encodeFunctionData('setTradeGateway', [ctl]) },
            { fn: 'setTradingController', data: race.interface.encodeFunctionData('setTradingController', [ctl]) },
            { fn: 'setExecutor', data: internal.interface.encodeFunctionData('setExecutor', [ctl]) },
            { fn: 'setFeeRecipient', data: internal.interface.encodeFunctionData('setFeeRecipient', [feeRecipient]) },
            { fn: 'acceptOwnership', data: vault.interface.encodeFunctionData('acceptOwnership', []) },
        ];
        for (const c of calls) {
            expect(c.data.slice(0, 10).length).to.equal(10);
            const parsed =
                c.fn === 'setExecutor' || c.fn === 'setFeeRecipient'
                    ? internal.interface.parseTransaction({ data: c.data })
                    : c.fn === 'acceptOwnership'
                      ? vault.interface.parseTransaction({ data: c.data })
                      : race.interface.parseTransaction({ data: c.data });
            expect(parsed.name).to.equal(c.fn);
        }
        expect(await internal.admin()).to.equal(v3);
        expect(await internal.multisig()).to.equal(v3);
        expect(await controller.multisig()).to.equal(v3);
        expect(await race.multisig()).to.equal(v3);
    });
});

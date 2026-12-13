const { expect } = require('chai');
const { ethers } = require('hardhat');

describe('RaceCoin + RaceMultiSigV3 binding', function () {
    it('accepts V3 as immutable multisig with locked tokenomics', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const ms = await (await ethers.getContractFactory('RaceMultiSigV3')).deploy(voters.map((s) => s.address));
        expect(await ms.TIMELOCK()).to.equal(0n);
        expect(await ms.REQUIRED()).to.equal(3n);

        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        expect(await race.multisig()).to.equal(await ms.getAddress());
        expect(await race.MAX_SUPPLY()).to.equal(ethers.parseEther('150000000'));
        expect(await race.totalSupply()).to.equal(ethers.parseEther('1000000'));
        expect(await race.balanceOf(await ms.getAddress())).to.equal(ethers.parseEther('1000000'));
        expect(await race.transferFeeBps()).to.equal(0n);
        expect(await race.MAX_TRANSFER_FEE_BPS()).to.equal(400n);
    });

    it('still accepts V2 multisig (legacy stacks)', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const ms = await (await ethers.getContractFactory('RaceMultiSigV2')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        expect(await race.multisig()).to.equal(await ms.getAddress());
    });

    it('V3 config call executes immediately after 3 approvals (setFeeBps)', async function () {
        const signers = await ethers.getSigners();
        const voters = signers.slice(0, 5);
        const feeWallet = signers[6];
        const ms = await (await ethers.getContractFactory('RaceMultiSigV3')).deploy(voters.map((s) => s.address));
        const race = await (await ethers.getContractFactory('RaceCoin')).deploy(await ms.getAddress());
        const token = await race.getAddress();

        const setRecipient = race.interface.encodeFunctionData('setFeeRecipient', [feeWallet.address]);
        let id = await ms.connect(voters[0]).submitTimelockedTransaction.staticCall(token, 0, setRecipient);
        await ms.connect(voters[0]).submitTimelockedTransaction(token, 0, setRecipient);
        for (const v of voters.slice(0, 3)) await ms.connect(v).confirmOperation(id);
        await ms.connect(voters[0]).executeOperation(id);

        const setFee = race.interface.encodeFunctionData('setFeeBps', [100n]);
        id = await ms.connect(voters[0]).submitTimelockedTransaction.staticCall(token, 0, setFee);
        await ms.connect(voters[0]).submitTimelockedTransaction(token, 0, setFee);
        for (const v of voters.slice(0, 3)) await ms.connect(v).confirmOperation(id);
        // No time.increaseTo — V3 immediate
        await ms.connect(voters[0]).executeOperation(id);
        expect(await race.transferFeeBps()).to.equal(100n);
    });
});

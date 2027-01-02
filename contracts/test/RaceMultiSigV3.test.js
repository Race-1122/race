const { expect } = require('chai');
const { ethers } = require('hardhat');

/**
 * RaceMultiSigV3 — zero timelock after 3-of-5.
 * Reuses V2 test mocks. Does not modify RaceMultiSigV2 tests.
 */
describe('RaceMultiSigV3', function () {
    async function deploy() {
        const accounts = await ethers.getSigners();
        const [s0, s1, s2, s3, s4, stranger, replacement, beneficiary] = accounts;
        const signers = [s0, s1, s2, s3, s4];

        const MultiSig = await ethers.getContractFactory('RaceMultiSigV3');
        const ms = await MultiSig.deploy(signers.map((s) => s.address));

        const Recorder = await ethers.getContractFactory('RaceMultiSigV2Recorder');
        const recorder = await Recorder.deploy();

        const RevertTarget = await ethers.getContractFactory('RaceMultiSigV2RevertTarget');
        const revertTarget = await RevertTarget.deploy();

        const Reenter = await ethers.getContractFactory('RaceMultiSigV2Reenter');
        const reenter = await Reenter.deploy();

        const Pausable = await ethers.getContractFactory('RaceMultiSigV2Pausable');
        const pausable = await Pausable.deploy();

        const MintMock = await ethers.getContractFactory('RaceMultiSigV2MintMock');
        const mintMock = await MintMock.deploy();

        return {
            signers,
            s0,
            s1,
            s2,
            s3,
            s4,
            stranger,
            replacement,
            beneficiary,
            ms,
            recorder,
            revertTarget,
            reenter,
            pausable,
            mintMock,
        };
    }

    async function confirm(ms, id, approvers) {
        for (const signer of approvers) {
            await ms.connect(signer).confirmOperation(id);
        }
    }

    it('1. deploys with TIMELOCK 0 and fixed 3-of-5', async function () {
        const { ms, signers } = await deploy();
        expect(await ms.getSigners()).to.deep.equal(signers.map((s) => s.address));
        expect(await ms.threshold()).to.equal(3n);
        expect(await ms.REQUIRED()).to.equal(3n);
        expect(await ms.SIGNER_COUNT()).to.equal(5n);
        expect(await ms.timelock()).to.equal(0n);
        expect(await ms.TIMELOCK()).to.equal(0n);
    });

    it('2. unauthorized stranger cannot confirm or execute', async function () {
        const { ms, s0, stranger, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await expect(ms.connect(stranger).confirmOperation(id)).to.be.revertedWith('RaceMultiSigV3: not signer');
        await expect(ms.connect(stranger).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: not signer');
    });

    it('3. one signer cannot execute', async function () {
        const { ms, s0, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await ms.connect(s0).confirmOperation(id);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: need 3');
    });

    it('4. two signers cannot execute', async function () {
        const { ms, s0, s1, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1]);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: need 3');
        expect(await recorder.hits()).to.equal(0n);
    });

    it('5. three approvals execute immediately with no time increase', async function () {
        const { ms, s0, s1, s2, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        const op = await ms.getOperation(id);
        expect(op.confirmations).to.equal(3n);
        expect(op.eta).to.be.greaterThan(0n);
        await ms.connect(s0).executeOperation(id);
        expect(await recorder.hits()).to.equal(1n);
        expect(await recorder.lastCaller()).to.equal(await ms.getAddress());
        expect((await ms.getOperation(id)).executed).to.equal(true);
    });

    it('6. rejects duplicate confirmation', async function () {
        const { ms, s0, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await ms.connect(s0).confirmOperation(id);
        await expect(ms.connect(s0).confirmOperation(id)).to.be.revertedWith('RaceMultiSigV3: confirmed');
    });

    it('7. revoke drops below 3 then re-confirm executes', async function () {
        const { ms, s0, s1, s2, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        expect((await ms.getOperation(id)).eta).to.be.greaterThan(0n);
        await ms.connect(s2).revokeConfirmation(id);
        expect(await ms.approvalCount(id)).to.equal(2n);
        expect((await ms.getOperation(id)).eta).to.equal(0n);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: need 3');
        await ms.connect(s2).confirmOperation(id);
        await ms.connect(s1).executeOperation(id);
        expect(await recorder.hits()).to.equal(1n);
    });

    it('8. signer rotation executable immediately after 3 approvals', async function () {
        const { ms, s0, s1, s2, replacement } = await deploy();
        const id = await ms.connect(s0).submitSignerRotation.staticCall(s0.address, replacement.address);
        await ms.connect(s0).submitSignerRotation(s0.address, replacement.address);
        await confirm(ms, id, [s0, s1]);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: need 3');
        await ms.connect(s2).confirmOperation(id);
        await ms.connect(s1).executeOperation(id);
        expect(await ms.isSigner(s0.address)).to.equal(false);
        expect(await ms.isSigner(replacement.address)).to.equal(true);
        expect(await ms.threshold()).to.equal(3n);
    });

    it('9. emergency pause and unpause-style config both immediate after 3', async function () {
        const { ms, s0, s1, s2, pausable, recorder } = await deploy();

        const pauseId = await ms.connect(s0).submitEmergencyPause.staticCall(await pausable.getAddress());
        await ms.connect(s0).submitEmergencyPause(await pausable.getAddress());
        await confirm(ms, pauseId, [s0, s1, s2]);
        await ms.connect(s0).executeOperation(pauseId);
        expect(await pausable.paused()).to.equal(true);

        const data = recorder.interface.encodeFunctionData('ping');
        const cfgId = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, cfgId, [s0, s1, s2]);
        await ms.connect(s2).executeOperation(cfgId);
        expect(await recorder.hits()).to.equal(1n);
    });

    it('10. rejects replay of executed operation', async function () {
        const { ms, s0, s1, s2, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        await ms.connect(s0).executeOperation(id);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV3: executed');
    });

    it('11. threshold / timelock cannot be mutated via ABI', async function () {
        const names = (await ethers.getContractFactory('RaceMultiSigV3')).interface.fragments
            .filter((f) => f.type === 'function')
            .map((f) => f.name);
        expect(names).to.not.include('setThreshold');
        expect(names).to.not.include('setRequired');
        expect(names).to.not.include('setTimelock');
        expect(names).to.not.include('changeThreshold');
    });

    it('12. failed external call is not marked executed; reentrancy blocked', async function () {
        const { ms, s0, s1, s2, revertTarget, reenter } = await deploy();
        const failData = revertTarget.interface.encodeFunctionData('fail');
        const failId = await ms
            .connect(s0)
            .submitTimelockedTransaction.staticCall(await revertTarget.getAddress(), 0, failData);
        await ms.connect(s0).submitTimelockedTransaction(await revertTarget.getAddress(), 0, failData);
        await confirm(ms, failId, [s0, s1, s2]);
        await expect(ms.connect(s0).executeOperation(failId)).to.be.revertedWith('nope');
        expect((await ms.getOperation(failId)).executed).to.equal(false);

        const reId = await ms.operationCount();
        const reData = reenter.interface.encodeFunctionData('ping', [await ms.getAddress(), reId]);
        await ms.connect(s0).submitTimelockedTransaction(await reenter.getAddress(), 0, reData);
        await confirm(ms, reId, [s0, s1, s2]);
        await ms.connect(s1).executeOperation(reId);
        expect(await reenter.reentered()).to.equal(false);
        expect((await ms.getOperation(reId)).executed).to.equal(true);
    });

    it('13. emits Submission Confirmation TimelockStarted Execution', async function () {
        const { ms, s0, s1, s2, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const target = await recorder.getAddress();
        await expect(ms.connect(s0).submitTimelockedTransaction(target, 0, data))
            .to.emit(ms, 'Submission')
            .withArgs(0n, 1n, target);
        await expect(ms.connect(s0).confirmOperation(0)).to.emit(ms, 'Confirmation').withArgs(s0.address, 0n);
        await ms.connect(s1).confirmOperation(0);
        await expect(ms.connect(s2).confirmOperation(0)).to.emit(ms, 'TimelockStarted');
        await expect(ms.connect(s0).executeOperation(0)).to.emit(ms, 'Execution').withArgs(0n);
    });
});

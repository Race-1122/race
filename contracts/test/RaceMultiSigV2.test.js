const { expect } = require('chai');
const { ethers } = require('hardhat');
const { time } = require('@nomicfoundation/hardhat-network-helpers');

/**
 * Dedicated suite for the new RaceMultiSigV2.
 * The original RaceMultiSig tests are not modified.
 */
describe('RaceMultiSigV2', function () {
    async function deploy() {
        const accounts = await ethers.getSigners();
        const [s0, s1, s2, s3, s4, stranger, replacement, beneficiary] = accounts;
        const signers = [s0, s1, s2, s3, s4];

        const MultiSig = await ethers.getContractFactory('RaceMultiSigV2');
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

    it('1. deploys with five unique signers and a fixed threshold of 3', async function () {
        const { ms, signers } = await deploy();
        const stored = await ms.getSigners();
        expect(stored).to.deep.equal(signers.map((s) => s.address));
        for (const signer of signers) {
            expect(await ms.isSigner(signer.address)).to.equal(true);
        }
        expect(await ms.threshold()).to.equal(3n);
        expect(await ms.REQUIRED()).to.equal(3n);
        expect(await ms.SIGNER_COUNT()).to.equal(5n);
        expect(await ms.timelock()).to.equal(48n * 60n * 60n);
    });

    it('2. rejects a zero signer', async function () {
        const { signers } = await deploy();
        const MultiSig = await ethers.getContractFactory('RaceMultiSigV2');
        const bad = signers.map((s) => s.address);
        bad[4] = ethers.ZeroAddress;
        await expect(MultiSig.deploy(bad)).to.be.revertedWith('RaceMultiSigV2: zero signer');
    });

    it('3. rejects a duplicate signer', async function () {
        const { signers } = await deploy();
        const MultiSig = await ethers.getContractFactory('RaceMultiSigV2');
        const bad = signers.map((s) => s.address);
        bad[4] = bad[0];
        await expect(MultiSig.deploy(bad)).to.be.revertedWith('RaceMultiSigV2: duplicate');
    });

    it('4. one signer cannot execute', async function () {
        const { ms, s0, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await ms.connect(s0).confirmOperation(id);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
    });

    it('5. two signers cannot execute', async function () {
        const { ms, s0, s1, pausable } = await deploy();
        const id = await ms.connect(s0).submitEmergencyPause.staticCall(await pausable.getAddress());
        await ms.connect(s0).submitEmergencyPause(await pausable.getAddress());
        await confirm(ms, id, [s0, s1]);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        expect(await pausable.paused()).to.equal(false);
    });

    it('6. three signers can approve', async function () {
        const { ms, s0, s1, s2, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        expect(await ms.approvalCount(id)).to.equal(3n);
        expect(await ms.hasApproved(id, s0.address)).to.equal(true);
        expect(await ms.hasApproved(id, s1.address)).to.equal(true);
        expect(await ms.hasApproved(id, s2.address)).to.equal(true);
        const op = await ms.getOperation(id);
        expect(op.executed).to.equal(false);
        expect(op.eta).to.be.greaterThan(0n);
    });

    it('7. rejects a duplicate confirmation', async function () {
        const { ms, s0, recorder } = await deploy();
        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await ms.connect(s0).confirmOperation(id);
        await expect(ms.connect(s0).confirmOperation(id)).to.be.revertedWith('RaceMultiSigV2: confirmed');
    });

    it('8. a signer can revoke a confirmation before execution', async function () {
        const { ms, s0, s1, s2, pausable } = await deploy();
        const id = await ms.connect(s0).submitEmergencyPause.staticCall(await pausable.getAddress());
        await ms.connect(s0).submitEmergencyPause(await pausable.getAddress());
        await confirm(ms, id, [s0, s1, s2]);
        await ms.connect(s2).revokeConfirmation(id);
        expect(await ms.approvalCount(id)).to.equal(2n);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await ms.connect(s2).confirmOperation(id);
        await ms.connect(s0).executeOperation(id);
        expect(await pausable.paused()).to.equal(true);
    });

    it('9. signer rotation requires three approvals', async function () {
        const { ms, s0, s1, s2, replacement } = await deploy();
        const id = await ms.connect(s0).submitSignerRotation.staticCall(s0.address, replacement.address);
        await ms.connect(s0).submitSignerRotation(s0.address, replacement.address);
        await confirm(ms, id, [s0, s1]);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await ms.connect(s2).confirmOperation(id);
        expect(await ms.approvalCount(id)).to.equal(3n);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: timelock');
    });

    it('10. signer rotation fails before 48 hours', async function () {
        const { ms, s0, s1, s2, replacement } = await deploy();
        const id = await ms.connect(s0).submitSignerRotation.staticCall(s0.address, replacement.address);
        await ms.connect(s0).submitSignerRotation(s0.address, replacement.address);
        await confirm(ms, id, [s0, s1, s2]);
        const eta = (await ms.getOperation(id)).eta;
        await time.setNextBlockTimestamp(eta - 1n);
        await expect(ms.connect(s1).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: timelock');
        expect(await ms.isSigner(s0.address)).to.equal(true);
        expect(await ms.isSigner(replacement.address)).to.equal(false);
    });

    it('11. signer rotation succeeds after 48 hours and clears the removed signer approvals', async function () {
        const { ms, s0, s1, s2, s3, replacement, recorder } = await deploy();
        const ping = recorder.interface.encodeFunctionData('ping');
        const pendingId = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, ping);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, ping);
        await confirm(ms, pendingId, [s0, s1, s2]);
        expect((await ms.getOperation(pendingId)).eta).to.be.greaterThan(0n);

        const id = await ms.connect(s3).submitSignerRotation.staticCall(s0.address, replacement.address);
        await ms.connect(s3).submitSignerRotation(s0.address, replacement.address);
        await confirm(ms, id, [s0, s1, s2]);
        const eta = (await ms.getOperation(id)).eta;
        await time.increaseTo(eta);
        await ms.connect(s1).executeOperation(id);

        expect(await ms.isSigner(s0.address)).to.equal(false);
        expect(await ms.isSigner(replacement.address)).to.equal(true);
        expect(await ms.approvalCount(pendingId)).to.equal(2n);
        expect((await ms.getOperation(pendingId)).eta).to.equal(0n);
        await expect(ms.connect(s0).confirmOperation(pendingId)).to.be.revertedWith('RaceMultiSigV2: not signer');
        await expect(ms.connect(s1).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: executed');
    });

    it('12. rejects a zero or existing replacement signer', async function () {
        const { ms, s0, s1 } = await deploy();
        await expect(ms.connect(s0).submitSignerRotation(s0.address, ethers.ZeroAddress)).to.be.revertedWith(
            'RaceMultiSigV2: zero replacement',
        );
        await expect(ms.connect(s0).submitSignerRotation(s0.address, s1.address)).to.be.revertedWith(
            'RaceMultiSigV2: duplicate replacement',
        );
    });

    it('13. threshold cannot be lowered', async function () {
        const { ms, s0, s1, s2, replacement } = await deploy();
        const names = (await ethers.getContractFactory('RaceMultiSigV2')).interface.fragments
            .filter((fragment) => fragment.type === 'function')
            .map((fragment) => fragment.name);
        expect(names).to.not.include('setThreshold');
        expect(names).to.not.include('setRequired');
        expect(names).to.not.include('changeThreshold');

        const id = await ms.connect(s0).submitSignerRotation.staticCall(s0.address, replacement.address);
        await ms.connect(s0).submitSignerRotation(s0.address, replacement.address);
        await confirm(ms, id, [s0, s1, s2]);
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(s1).executeOperation(id);

        expect(await ms.threshold()).to.equal(3n);
        expect(await ms.REQUIRED()).to.equal(3n);
        expect((await ms.getSigners()).length).to.equal(5);
    });

    it('14. timelock cannot be bypassed or set to zero', async function () {
        const { ms, s0, s1, s2, recorder, pausable, mintMock, beneficiary } = await deploy();
        const names = (await ethers.getContractFactory('RaceMultiSigV2')).interface.fragments
            .filter((fragment) => fragment.type === 'function')
            .map((fragment) => fragment.name);
        expect(names).to.not.include('setTimelock');
        expect(await ms.TIMELOCK()).to.equal(48n * 60n * 60n);

        const data = recorder.interface.encodeFunctionData('ping');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await recorder.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await recorder.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: timelock');

        const pauseData = pausable.interface.encodeFunctionData('pause');
        await expect(
            ms.connect(s0).submitTimelockedTransaction(await pausable.getAddress(), 0, pauseData),
        ).to.be.revertedWith('RaceMultiSigV2: restricted selector');

        const requestId = ethers.id('bypass-mint');
        const mintData = mintMock.interface.encodeFunctionData('emergencyMint', [
            requestId,
            beneficiary.address,
            ethers.id('reason'),
            1n,
        ]);
        await expect(
            ms.connect(s0).submitTimelockedTransaction(await mintMock.getAddress(), 0, mintData),
        ).to.be.revertedWith('RaceMultiSigV2: restricted selector');

        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(s2).executeOperation(id);
        expect(await recorder.hits()).to.equal(1n);
        expect(await recorder.lastCaller()).to.equal(await ms.getAddress());
    });

    it('15. emergency pause requires three approvals and does not wait 48 hours', async function () {
        const { ms, s0, s1, s2, pausable } = await deploy();
        const started = await time.latest();
        const id = await ms.connect(s0).submitEmergencyPause.staticCall(await pausable.getAddress());
        await ms.connect(s0).submitEmergencyPause(await pausable.getAddress());
        await confirm(ms, id, [s0, s1]);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await ms.connect(s2).confirmOperation(id);
        expect((await ms.getOperation(id)).eta).to.equal(0n);
        await ms.connect(s1).executeOperation(id);
        expect(BigInt(await time.latest())).to.be.lessThan(BigInt(started) + 48n * 60n * 60n);
        expect(await pausable.paused()).to.equal(true);
        expect(await pausable.lastCaller()).to.equal(await ms.getAddress());
    });

    it('16. emergency mint requires three approvals and a unique request id', async function () {
        const { ms, s0, s1, s2, mintMock, beneficiary } = await deploy();
        const requestId = ethers.id('mint-1');
        const reason = ethers.id('lost-liquidity-evidence');
        const amount = 1000n;

        const id = await ms
            .connect(s0)
            .submitEmergencyMint.staticCall(await mintMock.getAddress(), requestId, beneficiary.address, reason, amount);
        await ms
            .connect(s0)
            .submitEmergencyMint(await mintMock.getAddress(), requestId, beneficiary.address, reason, amount);

        await expect(
            ms.connect(s1).submitEmergencyMint(await mintMock.getAddress(), requestId, beneficiary.address, reason, amount),
        ).to.be.revertedWith('RaceMultiSigV2: request used');

        await ms.connect(s0).confirmOperation(id);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await ms.connect(s1).confirmOperation(id);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');
        await ms.connect(s2).confirmOperation(id);
        expect((await ms.getOperation(id)).eta).to.equal(0n);
        await ms.connect(s2).executeOperation(id);

        expect(await mintMock.lastCaller()).to.equal(await ms.getAddress());
        expect(await mintMock.lastBeneficiary()).to.equal(beneficiary.address);
        expect(await mintMock.lastRequestId()).to.equal(requestId);
        expect(await mintMock.lastReason()).to.equal(reason);
        expect(await mintMock.lastAmount()).to.equal(amount);
        expect((await ms.getOperation(id)).executed).to.equal(true);

        await mintMock.setCap(0);
        const secondId = ethers.id('mint-over-cap');
        const overId = await ms
            .connect(s0)
            .submitEmergencyMint.staticCall(await mintMock.getAddress(), secondId, beneficiary.address, reason, 1n);
        await ms.connect(s0).submitEmergencyMint(await mintMock.getAddress(), secondId, beneficiary.address, reason, 1n);
        await confirm(ms, overId, [s0, s1, s2]);
        await expect(ms.connect(s0).executeOperation(overId)).to.be.revertedWith('cap');
        expect((await ms.getOperation(overId)).executed).to.equal(false);
        expect(await ms.emergencyMintOperation(secondId)).to.equal(overId + 1n);

        await mintMock.setCap(ethers.MaxUint256);
        await ms.connect(s1).executeOperation(overId);
        expect((await ms.getOperation(overId)).executed).to.equal(true);
        expect(await mintMock.lastRequestId()).to.equal(secondId);
        expect(await mintMock.lastAmount()).to.equal(1n);
    });

    it('17. rejects a replayed transaction and a reused emergency request', async function () {
        const { ms, s0, s1, s2, mintMock, beneficiary } = await deploy();
        const requestId = ethers.id('mint-replay');
        const reason = ethers.id('reason');
        const id = await ms
            .connect(s0)
            .submitEmergencyMint.staticCall(
                await mintMock.getAddress(),
                requestId,
                beneficiary.address,
                reason,
                5n,
            );
        await ms.connect(s0).submitEmergencyMint(await mintMock.getAddress(), requestId, beneficiary.address, reason, 5n);
        await confirm(ms, id, [s0, s1, s2]);
        await ms.connect(s0).executeOperation(id);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: executed');
        await expect(
            ms.connect(s0).submitEmergencyMint(await mintMock.getAddress(), requestId, beneficiary.address, reason, 5n),
        ).to.be.revertedWith('RaceMultiSigV2: request used');
    });

    it('16b. revoking an emergency mint approval blocks execution until three approvals return', async function () {
        const { ms, s0, s1, s2, mintMock, beneficiary } = await deploy();
        const requestId = ethers.id('mint-revoke');
        const reason = ethers.id('reason');
        const id = await ms
            .connect(s0)
            .submitEmergencyMint.staticCall(await mintMock.getAddress(), requestId, beneficiary.address, reason, 7n);
        await ms.connect(s0).submitEmergencyMint(await mintMock.getAddress(), requestId, beneficiary.address, reason, 7n);
        await confirm(ms, id, [s0, s1, s2]);
        expect((await ms.getOperation(id)).eta).to.equal(0n);

        await ms.connect(s2).revokeConfirmation(id);
        expect(await ms.approvalCount(id)).to.equal(2n);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: need 3');

        await ms.connect(s2).confirmOperation(id);
        await ms.connect(s1).executeOperation(id);
        expect(await mintMock.lastRequestId()).to.equal(requestId);
        expect((await ms.getOperation(id)).executed).to.equal(true);
    });

    it('18. a failed external call is not marked successful', async function () {
        const { ms, s0, s1, s2, revertTarget } = await deploy();
        const data = revertTarget.interface.encodeFunctionData('fail');
        const id = await ms.connect(s0).submitTimelockedTransaction.staticCall(await revertTarget.getAddress(), 0, data);
        await ms.connect(s0).submitTimelockedTransaction(await revertTarget.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        await time.increaseTo((await ms.getOperation(id)).eta);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('nope');
        expect((await ms.getOperation(id)).executed).to.equal(false);
        await expect(ms.connect(s0).executeOperation(id)).to.be.revertedWith('nope');
        expect((await ms.getOperation(id)).executed).to.equal(false);
    });

    it('19. a callee cannot reenter execution', async function () {
        const { ms, s0, s1, s2, reenter } = await deploy();
        const id = await ms.operationCount();
        const data = reenter.interface.encodeFunctionData('ping', [await ms.getAddress(), id]);
        await ms.connect(s0).submitTimelockedTransaction(await reenter.getAddress(), 0, data);
        await confirm(ms, id, [s0, s1, s2]);
        await time.increaseTo((await ms.getOperation(id)).eta);
        await ms.connect(s1).executeOperation(id);
        expect(await reenter.reentered()).to.equal(false);
        expect((await ms.getOperation(id)).executed).to.equal(true);
        await expect(ms.connect(s1).executeOperation(id)).to.be.revertedWith('RaceMultiSigV2: executed');
    });

    it('20. the original RaceMultiSig still deploys with an immutable 3-of-5', async function () {
        const { signers } = await deploy();
        const Old = await ethers.getContractFactory('RaceMultiSig');
        const old = await Old.deploy(signers.map((s) => s.address));
        expect(await old.threshold()).to.equal(3n);
        expect(await old.REQUIRED()).to.equal(3n);
        expect(await old.SIGNER_COUNT()).to.equal(5n);
        const bad = signers.map((s) => s.address);
        bad[1] = ethers.ZeroAddress;
        await expect(Old.deploy(bad)).to.be.revertedWith('RaceMultiSig: zero signer');
    });
});

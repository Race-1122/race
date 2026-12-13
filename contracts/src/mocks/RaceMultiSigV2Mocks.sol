// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

/// @notice Test doubles for RaceMultiSigV2. They hold no production authority.
contract RaceMultiSigV2Recorder {
    uint256 public hits;
    address public lastCaller;

    function ping() external payable {
        hits += 1;
        lastCaller = msg.sender;
    }
}

contract RaceMultiSigV2RevertTarget {
    function fail() external pure {
        revert("nope");
    }
}

interface IRaceMultiSigV2Execute {
    function executeOperation(uint256 txId) external;
}

contract RaceMultiSigV2Reenter {
    bool public reentered;

    function ping(address multisig, uint256 txId) external {
        try IRaceMultiSigV2Execute(multisig).executeOperation(txId) {
            reentered = true;
        } catch {}
    }
}

contract RaceMultiSigV2Pausable {
    bool public paused;
    address public lastCaller;

    function pause() external {
        paused = true;
        lastCaller = msg.sender;
    }
}

contract RaceMultiSigV2MintMock {
    uint256 public cap = type(uint256).max;
    address public lastCaller;
    address public lastBeneficiary;
    bytes32 public lastRequestId;
    bytes32 public lastReason;
    uint256 public lastAmount;

    function setCap(uint256 cap_) external {
        cap = cap_;
    }

    function emergencyMint(bytes32 requestId, address beneficiary, bytes32 reasonHash, uint256 amount) external {
        require(amount <= cap, "cap");
        lastCaller = msg.sender;
        lastBeneficiary = beneficiary;
        lastRequestId = requestId;
        lastReason = reasonHash;
        lastAmount = amount;
    }
}

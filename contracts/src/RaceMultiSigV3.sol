// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {ReentrancyGuard} from "@openzeppelin/contracts/utils/ReentrancyGuard.sol";

/**
 * @title IRaceEmergencyMintV3
 * @notice Same emergency-mint hook as V2. Supply caps are enforced by the token.
 */
interface IRaceEmergencyMintV3 {
    function emergencyMint(bytes32 requestId, address beneficiary, bytes32 reasonHash, uint256 amount) external;
}

/**
 * @title RaceMultiSigV3
 * @notice 3-of-5 governance wallet with zero delay after the third unique approval.
 * @dev Separate from RaceMultiSigV2 (which keeps a 48-hour delay on ordinary config).
 *      There is no owner. There is no delegatecall.
 *      Threshold cannot change. TIMELOCK is permanently 0.
 *      After three unique approvals, config / rotation / fee / gateway / vault / bot /
 *      pause-unpause style calls are immediately executable (eta = block.timestamp).
 *      Emergency pause and emergency mint stay immediate (no eta) after three approvals.
 *      Name submitTimelockedTransaction is retained for ABI familiarity; delay is zero.
 */
contract RaceMultiSigV3 is ReentrancyGuard {
    uint256 public constant REQUIRED = 3;
    uint256 public constant SIGNER_COUNT = 5;
    /// @notice Zero delay: third approval makes eta = now; execute is allowed immediately.
    uint256 public constant TIMELOCK = 0;

    bytes4 public constant PAUSE_SELECTOR = bytes4(keccak256("pause()"));
    bytes4 public constant EMERGENCY_MINT_SELECTOR =
        bytes4(keccak256("emergencyMint(bytes32,address,bytes32,uint256)"));

    uint8 public constant KIND_TIMELOCKED_CALL = 1;
    uint8 public constant KIND_SIGNER_ROTATION = 2;
    uint8 public constant KIND_EMERGENCY_PAUSE = 3;
    uint8 public constant KIND_EMERGENCY_MINT = 4;

    address[5] public signers;
    mapping(address => bool) public isSigner;

    struct Operation {
        uint8 kind;
        address target;
        uint256 value;
        bytes data;
        address oldSigner;
        address newSigner;
        bytes32 requestId;
        address beneficiary;
        bytes32 reasonHash;
        uint256 amount;
        bool executed;
        uint64 eta;
        mapping(address => bool) approved;
    }

    Operation[] private _ops;

    /// @dev requestId => operationId + 1. Zero means the id has not been used.
    mapping(bytes32 => uint256) public emergencyMintOperation;

    event Deposit(address indexed sender, uint256 amount);
    event Submission(uint256 indexed txId, uint8 indexed kind, address indexed target);
    event Confirmation(address indexed signer, uint256 indexed txId);
    event Revocation(address indexed signer, uint256 indexed txId);
    event Execution(uint256 indexed txId);
    event ExecutionFailure(uint256 indexed txId);
    event SignerRotationProposed(uint256 indexed txId, address indexed oldSigner, address indexed newSigner);
    event SignerRotated(uint256 indexed txId, address indexed oldSigner, address indexed newSigner);
    event TimelockStarted(uint256 indexed txId, uint64 eta);
    event TimelockCleared(uint256 indexed txId);
    event EmergencyPauseExecuted(uint256 indexed txId, address indexed target);
    event EmergencyMintProposed(
        uint256 indexed txId,
        bytes32 indexed requestId,
        address beneficiary,
        bytes32 reasonHash,
        uint256 amount
    );
    event EmergencyMintExecuted(
        uint256 indexed txId,
        bytes32 indexed requestId,
        address beneficiary,
        uint256 amount
    );

    modifier onlySigner() {
        require(isSigner[msg.sender], "RaceMultiSigV3: not signer");
        _;
    }

    constructor(address[5] memory signers_) {
        for (uint256 i = 0; i < SIGNER_COUNT; i++) {
            address signer = signers_[i];
            require(signer != address(0), "RaceMultiSigV3: zero signer");
            require(!isSigner[signer], "RaceMultiSigV3: duplicate");
            signers[i] = signer;
            isSigner[signer] = true;
        }
    }

    function threshold() external pure returns (uint256) {
        return REQUIRED;
    }

    function timelock() external pure returns (uint256) {
        return TIMELOCK;
    }

    function getSigners() external view returns (address[5] memory) {
        return signers;
    }

    function operationCount() external view returns (uint256) {
        return _ops.length;
    }

    function hasApproved(uint256 txId, address signer) external view returns (bool) {
        require(txId < _ops.length, "RaceMultiSigV3: bad id");
        return _ops[txId].approved[signer];
    }

    function approvalCount(uint256 txId) external view returns (uint256) {
        require(txId < _ops.length, "RaceMultiSigV3: bad id");
        return _approvalCount(_ops[txId]);
    }

    function getOperation(uint256 txId)
        external
        view
        returns (
            uint8 kind,
            address target,
            uint256 value,
            bytes memory data,
            address oldSigner,
            address newSigner,
            bytes32 requestId,
            address beneficiary,
            bytes32 reasonHash,
            uint256 amount,
            bool executed,
            uint256 confirmations,
            uint64 eta
        )
    {
        require(txId < _ops.length, "RaceMultiSigV3: bad id");
        Operation storage op = _ops[txId];
        kind = op.kind;
        target = op.target;
        value = op.value;
        data = op.data;
        oldSigner = op.oldSigner;
        newSigner = op.newSigner;
        requestId = op.requestId;
        beneficiary = op.beneficiary;
        reasonHash = op.reasonHash;
        amount = op.amount;
        executed = op.executed;
        confirmations = _approvalCount(op);
        eta = op.eta;
    }

    receive() external payable {
        emit Deposit(msg.sender, msg.value);
    }

    /// @notice Admin call. After the third unique approval, executable immediately (TIMELOCK = 0).
    /// @dev ABI name kept for familiarity. Use for gateway, pair, fees, vault, bot, unpause, etc.
    function submitTimelockedTransaction(address target, uint256 value, bytes calldata data)
        external
        onlySigner
        nonReentrant
        returns (uint256 txId)
    {
        require(target != address(0) && target != address(this), "RaceMultiSigV3: bad target");
        require(value > 0 || data.length > 0, "RaceMultiSigV3: empty tx");
        if (data.length > 0) {
            require(data.length >= 4, "RaceMultiSigV3: bad calldata");
            require(target.code.length > 0, "RaceMultiSigV3: bad target");
            bytes4 selector = _selector(data);
            require(
                selector != PAUSE_SELECTOR && selector != EMERGENCY_MINT_SELECTOR,
                "RaceMultiSigV3: restricted selector"
            );
        }

        txId = _create(KIND_TIMELOCKED_CALL, target);
        Operation storage op = _ops[txId];
        op.value = value;
        op.data = data;
    }

    /// @notice Replace exactly one signer. Executable immediately after three unique approvals.
    function submitSignerRotation(address oldSigner, address newSigner)
        external
        onlySigner
        nonReentrant
        returns (uint256 txId)
    {
        require(isSigner[oldSigner], "RaceMultiSigV3: not a signer");
        _validateReplacement(newSigner);

        txId = _create(KIND_SIGNER_ROTATION, newSigner);
        Operation storage op = _ops[txId];
        op.oldSigner = oldSigner;
        op.newSigner = newSigner;
        emit SignerRotationProposed(txId, oldSigner, newSigner);
    }

    /// @notice Call pause() on one target. Three approvals, immediate execution path.
    function submitEmergencyPause(address target) external onlySigner nonReentrant returns (uint256 txId) {
        require(target != address(0) && target != address(this), "RaceMultiSigV3: bad target");
        require(target.code.length > 0, "RaceMultiSigV3: bad target");
        txId = _create(KIND_EMERGENCY_PAUSE, target);
    }

    /// @notice Ask a token to emergency-mint. Three approvals, then immediate execution.
    function submitEmergencyMint(
        address token,
        bytes32 requestId,
        address beneficiary,
        bytes32 reasonHash,
        uint256 amount
    ) external onlySigner nonReentrant returns (uint256 txId) {
        require(token != address(0) && token != address(this), "RaceMultiSigV3: bad target");
        require(token.code.length > 0, "RaceMultiSigV3: bad target");
        require(requestId != bytes32(0), "RaceMultiSigV3: bad request");
        require(beneficiary != address(0), "RaceMultiSigV3: bad target");
        require(reasonHash != bytes32(0), "RaceMultiSigV3: bad request");
        require(amount > 0, "RaceMultiSigV3: bad request");
        require(emergencyMintOperation[requestId] == 0, "RaceMultiSigV3: request used");

        txId = _create(KIND_EMERGENCY_MINT, token);
        Operation storage op = _ops[txId];
        op.requestId = requestId;
        op.beneficiary = beneficiary;
        op.reasonHash = reasonHash;
        op.amount = amount;
        emergencyMintOperation[requestId] = txId + 1;
        emit EmergencyMintProposed(txId, requestId, beneficiary, reasonHash, amount);
    }

    function confirmOperation(uint256 txId) external onlySigner nonReentrant {
        Operation storage op = _loadPending(txId);
        require(!op.approved[msg.sender], "RaceMultiSigV3: confirmed");

        op.approved[msg.sender] = true;
        emit Confirmation(msg.sender, txId);

        if (!_isImmediate(op.kind) && op.eta == 0 && _approvalCount(op) >= REQUIRED) {
            // TIMELOCK = 0 → ready immediately
            uint256 readyAt = block.timestamp + TIMELOCK;
            require(readyAt <= type(uint64).max, "RaceMultiSigV3: eta");
            op.eta = uint64(readyAt);
            emit TimelockStarted(txId, op.eta);
        }
    }

    function revokeConfirmation(uint256 txId) external onlySigner nonReentrant {
        Operation storage op = _loadPending(txId);
        require(op.approved[msg.sender], "RaceMultiSigV3: not approved");

        op.approved[msg.sender] = false;
        emit Revocation(msg.sender, txId);

        if (op.eta != 0 && _approvalCount(op) < REQUIRED) {
            op.eta = 0;
            emit TimelockCleared(txId);
        }
    }

    function executeOperation(uint256 txId) external onlySigner nonReentrant {
        require(txId < _ops.length, "RaceMultiSigV3: bad id");
        Operation storage op = _ops[txId];
        require(!op.executed, "RaceMultiSigV3: executed");
        require(_approvalCount(op) >= REQUIRED, "RaceMultiSigV3: need 3");

        if (!_isImmediate(op.kind)) {
            require(op.eta != 0 && block.timestamp >= op.eta, "RaceMultiSigV3: timelock");
        }

        if (op.kind == KIND_SIGNER_ROTATION) {
            _executeSignerRotation(txId, op);
            return;
        }

        if (op.kind == KIND_EMERGENCY_PAUSE) {
            _executePause(txId, op);
            return;
        }

        if (op.kind == KIND_EMERGENCY_MINT) {
            _executeEmergencyMint(txId, op);
            return;
        }

        require(op.kind == KIND_TIMELOCKED_CALL, "RaceMultiSigV3: bad kind");
        _executeCall(txId, op);
    }

    function _create(uint8 kind, address target) internal returns (uint256 txId) {
        txId = _ops.length;
        _ops.push();
        Operation storage op = _ops[txId];
        op.kind = kind;
        op.target = target;
        emit Submission(txId, kind, target);
    }

    function _loadPending(uint256 txId) internal view returns (Operation storage op) {
        require(txId < _ops.length, "RaceMultiSigV3: bad id");
        op = _ops[txId];
        require(!op.executed, "RaceMultiSigV3: executed");
    }

    function _isImmediate(uint8 kind) internal pure returns (bool) {
        return kind == KIND_EMERGENCY_PAUSE || kind == KIND_EMERGENCY_MINT;
    }

    function _approvalCount(Operation storage op) internal view returns (uint256 count) {
        for (uint256 i = 0; i < SIGNER_COUNT; i++) {
            if (op.approved[signers[i]]) {
                unchecked {
                    ++count;
                }
            }
        }
    }

    function _validateReplacement(address newSigner) internal view {
        require(newSigner != address(0), "RaceMultiSigV3: zero replacement");
        require(!isSigner[newSigner], "RaceMultiSigV3: duplicate replacement");
    }

    function _executeSignerRotation(uint256 txId, Operation storage op) internal {
        address oldSigner = op.oldSigner;
        address newSigner = op.newSigner;
        require(isSigner[oldSigner], "RaceMultiSigV3: not a signer");
        _validateReplacement(newSigner);

        uint256 index = SIGNER_COUNT;
        for (uint256 i = 0; i < SIGNER_COUNT; i++) {
            if (signers[i] == oldSigner) {
                index = i;
                break;
            }
        }
        require(index < SIGNER_COUNT, "RaceMultiSigV3: not a signer");

        op.executed = true;
        isSigner[oldSigner] = false;
        signers[index] = newSigner;
        isSigner[newSigner] = true;
        _assertSignerInvariant();
        _clearRemovedSigner(oldSigner);

        emit SignerRotated(txId, oldSigner, newSigner);
        emit Execution(txId);
    }

    function _clearRemovedSigner(address removed) internal {
        uint256 count = _ops.length;
        for (uint256 id = 0; id < count; id++) {
            Operation storage op = _ops[id];
            if (op.executed || !op.approved[removed]) {
                continue;
            }
            op.approved[removed] = false;
            emit Revocation(removed, id);
            if (op.eta != 0 && _approvalCount(op) < REQUIRED) {
                op.eta = 0;
                emit TimelockCleared(id);
            }
        }
    }

    function _assertSignerInvariant() internal view {
        for (uint256 i = 0; i < SIGNER_COUNT; i++) {
            require(signers[i] != address(0), "RaceMultiSigV3: zero signer");
            require(isSigner[signers[i]], "RaceMultiSigV3: invariant");
            for (uint256 j = i + 1; j < SIGNER_COUNT; j++) {
                require(signers[i] != signers[j], "RaceMultiSigV3: duplicate");
            }
        }
    }

    function _executePause(uint256 txId, Operation storage op) internal {
        address target = op.target;
        require(target.code.length > 0, "RaceMultiSigV3: bad target");
        op.executed = true;

        (bool ok, bytes memory returndata) = target.call(abi.encodeWithSelector(PAUSE_SELECTOR));
        _requireCall(txId, ok, returndata);
        emit EmergencyPauseExecuted(txId, target);
        emit Execution(txId);
    }

    function _executeEmergencyMint(uint256 txId, Operation storage op) internal {
        address token = op.target;
        require(token.code.length > 0, "RaceMultiSigV3: bad target");
        require(emergencyMintOperation[op.requestId] == txId + 1, "RaceMultiSigV3: request used");
        require(op.beneficiary != address(0) && op.amount > 0, "RaceMultiSigV3: bad request");
        require(op.requestId != bytes32(0) && op.reasonHash != bytes32(0), "RaceMultiSigV3: bad request");

        op.executed = true;
        (bool ok, bytes memory returndata) = token.call(
            abi.encodeCall(
                IRaceEmergencyMintV3.emergencyMint,
                (op.requestId, op.beneficiary, op.reasonHash, op.amount)
            )
        );
        _requireCall(txId, ok, returndata);
        emit EmergencyMintExecuted(txId, op.requestId, op.beneficiary, op.amount);
        emit Execution(txId);
    }

    function _executeCall(uint256 txId, Operation storage op) internal {
        address target = op.target;
        uint256 value = op.value;
        bytes memory data = op.data;
        require(target != address(0) && target != address(this), "RaceMultiSigV3: bad target");
        if (data.length > 0) {
            require(data.length >= 4 && target.code.length > 0, "RaceMultiSigV3: bad calldata");
            bytes4 selector = _selector(data);
            require(
                selector != PAUSE_SELECTOR && selector != EMERGENCY_MINT_SELECTOR,
                "RaceMultiSigV3: restricted selector"
            );
        }

        op.executed = true;
        (bool ok, bytes memory returndata) = target.call{value: value}(data);
        _requireCall(txId, ok, returndata);
        emit Execution(txId);
    }

    function _requireCall(uint256 txId, bool ok, bytes memory returndata) internal {
        if (ok) {
            return;
        }
        emit ExecutionFailure(txId);
        if (returndata.length > 0) {
            assembly {
                revert(add(returndata, 32), mload(returndata))
            }
        }
        revert("RaceMultiSigV3: call failed");
    }

    function _selector(bytes memory data) internal pure returns (bytes4 selector) {
        assembly {
            selector := mload(add(data, 32))
        }
    }
}

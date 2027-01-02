// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

/**
 * @title RaceMultiSigV3GovernanceProbe
 * @notice Disposable Testnet-only probe for V3 governance calls (fee/gateway/vault-style).
 * @dev Not used by production Token/Controller/Vault. Multisig is the only admin.
 */
contract RaceMultiSigV3GovernanceProbe {
    address public immutable multisig;

    uint256 public feeBps;
    address public gateway;
    address public vaultOwner;
    bool public emergencyFlag;

    event FeeSet(uint256 feeBps);
    event GatewaySet(address gateway);
    event VaultOwnerAccepted(address owner);
    event Unpaused();

    modifier onlyMultisig() {
        require(msg.sender == multisig, "probe: not multisig");
        _;
    }

    constructor(address multisig_) {
        require(multisig_ != address(0) && multisig_.code.length > 0, "probe: multisig");
        multisig = multisig_;
    }

    function setFeeBps(uint256 feeBps_) external onlyMultisig {
        require(feeBps_ <= 400, "probe: fee cap");
        feeBps = feeBps_;
        emit FeeSet(feeBps_);
    }

    function setTradeGateway(address gateway_) external onlyMultisig {
        require(gateway_ != address(0), "probe: gateway");
        gateway = gateway_;
        emit GatewaySet(gateway_);
    }

    function acceptOwnership() external onlyMultisig {
        vaultOwner = msg.sender;
        emit VaultOwnerAccepted(msg.sender);
    }

    function unpause() external onlyMultisig {
        emergencyFlag = false;
        emit Unpaused();
    }

    function markEmergency() external onlyMultisig {
        emergencyFlag = true;
    }
}

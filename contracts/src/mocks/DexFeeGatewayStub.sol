// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

interface IRaceDexFeeAck {
    function acknowledgeDexFeeDeposit(uint256 amount) external;
}

/// @dev Test-only stub for future DEX Gateway acknowledgeDexFeeDeposit calls.
contract DexFeeGatewayStub {
    function acknowledge(address race, uint256 amount) external {
        IRaceDexFeeAck(race).acknowledgeDexFeeDeposit(amount);
    }
}

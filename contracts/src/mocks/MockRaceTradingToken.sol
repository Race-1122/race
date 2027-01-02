// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {ERC20} from "@openzeppelin/contracts/token/ERC20/ERC20.sol";

/// @dev Minimal RACE stand-in for InternalSwap / SwapController buy tests.
contract MockRaceTradingToken is ERC20 {
    uint8 public constant MODE_NORMAL = 0;
    uint8 public constant MODE_EMERGENCY = 1;
    uint8 public constant MODE_FULL_PAUSE = 2;

    constructor() ERC20("Mock Race", "RACE") {}

    function mint(address to, uint256 amount) external {
        _mint(to, amount);
    }

    function tradingMode() external pure returns (uint8) {
        return MODE_NORMAL;
    }

    function isSellBurnMarket(address) external pure returns (bool) {
        return false;
    }

    function sellBurnPreview(uint256) external pure returns (uint256) {
        return 0;
    }
}

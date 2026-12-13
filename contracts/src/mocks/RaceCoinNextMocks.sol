// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";

interface IRaceIncomeMint {
    function incomeMint(address to, uint256 amount, uint8 kind, bytes32 recordId) external;
}

interface IRaceAttribute {
    function attributeSell(address seller, uint256 amount) external;
}

interface IRaceRescue {
    function rescueERC20(address token, address to, uint256 amount) external;
}

contract FakeThreeOfFive {
    function REQUIRED() external pure returns (uint256) {
        return 3;
    }

    function SIGNER_COUNT() external pure returns (uint256) {
        return 5;
    }
}

contract RaceIncomeCaller {
    function pay(address token, address to, uint256 amount, uint8 kind, bytes32 recordId) external {
        IRaceIncomeMint(token).incomeMint(to, amount, kind, recordId);
    }
}

contract RaceGatewayProbe {
    function poke(address token, address seller, uint256 attributed, address pair, uint256 sent) external {
        IRaceAttribute(token).attributeSell(seller, attributed);
        IERC20(token).transfer(pair, sent);
    }

    function send(address token, address to, uint256 amount) external {
        IERC20(token).transfer(to, amount);
    }
}

/// @dev Test helper: user → gateway → officialPair with attribution (production path shape).
contract RaceDirectSellGateway {
    function sell(address token, address pair, uint256 amount) external {
        uint256 before = IERC20(token).balanceOf(address(this));
        IERC20(token).transferFrom(msg.sender, address(this), amount);
        uint256 got = IERC20(token).balanceOf(address(this)) - before;
        require(got > 0, "DirectSell: zero");
        IRaceAttribute(token).attributeSell(msg.sender, got);
        IERC20(token).transfer(pair, got);
    }
}

interface IRaceIncomeWithdraw {
    function withdraw(uint256 amount, uint8 kind) external;
}

contract RaceIncomeMintFail {
    uint256 public remaining;
    bool public paused;
    bool public failMint;
    address public incomeModule;
    uint8 public constant INCOME_STAKING = 1;
    uint8 public constant INCOME_KIND_MAX = 6;

    constructor(uint256 remaining_) {
        remaining = remaining_;
    }

    function remainingIncome() external view returns (uint256) {
        return remaining;
    }

    function setIncomeModule(address module_) external {
        incomeModule = module_;
    }

    function setFailMint(bool fail_) external {
        failMint = fail_;
    }

    function incomeMint(address, uint256, uint8, bytes32) external {
        require(!failMint, "RACE: income cap");
    }

    function getBlackListStatus(address) external pure returns (bool) {
        return false;
    }
}

contract RaceIncomeReenter {
    address public module;
    bool public reentered;

    function setModule(address module_) external {
        module = module_;
    }

    function pull() external {
        IRaceIncomeWithdraw(module).withdraw(4 ether, 1);
    }

    function onTokenMint() external {
        if (!reentered) {
            reentered = true;
            try IRaceIncomeWithdraw(module).withdraw(4 ether, 1) {} catch {}
        }
    }
}

contract RaceIncomeMintReenter {
    uint256 public remaining;
    bool public paused;
    address public incomeModule;
    uint8 public constant INCOME_STAKING = 1;
    uint8 public constant INCOME_KIND_MAX = 6;
    RaceIncomeReenter public attacker;

    constructor(uint256 remaining_, address attacker_) {
        remaining = remaining_;
        attacker = RaceIncomeReenter(attacker_);
    }

    function remainingIncome() external view returns (uint256) {
        return remaining;
    }

    function setIncomeModule(address module_) external {
        incomeModule = module_;
    }

    function incomeMint(address, uint256, uint8, bytes32) external {
        attacker.onTokenMint();
    }

    function getBlackListStatus(address) external pure returns (bool) {
        return false;
    }
}

contract RaceIncomeWithdrawTwice {
    address public module;
    bool public secondFailed;

    constructor(address module_) {
        module = module_;
    }

    function pullTwice() external {
        IRaceIncomeWithdraw(module).withdraw(3 ether, 1);
        try IRaceIncomeWithdraw(module).withdraw(3 ether, 1) {
            secondFailed = false;
        } catch {
            secondFailed = true;
        }
    }
}

contract RaceRescueReenter {
    bool public reentered;
    address public token;

    constructor(address token_) {
        token = token_;
    }

    function mint(address to, uint256 amount) external {
        // Test double only. This is not RACE.
    }

    function transfer(address to, uint256 amount) external returns (bool) {
        if (!reentered) {
            try IRaceRescue(token).rescueERC20(address(this), to, amount) {
                reentered = true;
            } catch {}
        }
        return true;
    }

    function balanceOf(address) external pure returns (uint256) {
        return 1_000 ether;
    }

    function approve(address, uint256) external pure returns (bool) {
        return true;
    }
}

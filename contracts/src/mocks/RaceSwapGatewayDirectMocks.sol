// SPDX-License-Identifier: MIT
pragma solidity ^0.8.22;

contract RaceSwapRejectUsdt {
    mapping(address => uint256) public balanceOf;
    mapping(address => mapping(address => uint256)) public allowance;
    mapping(address => bool) public blocked;

    function mint(address to, uint256 amount) external {
        balanceOf[to] += amount;
    }

    function setBlocked(address account, bool status) external {
        blocked[account] = status;
    }

    function approve(address spender, uint256 amount) external returns (bool) {
        allowance[msg.sender][spender] = amount;
        return true;
    }

    function transfer(address to, uint256 amount) external returns (bool) {
        require(!blocked[to], "RejectUsdt: transfer");
        require(balanceOf[msg.sender] >= amount, "RejectUsdt: balance");
        balanceOf[msg.sender] -= amount;
        balanceOf[to] += amount;
        return true;
    }

    function transferFrom(address from, address to, uint256 amount) external returns (bool) {
        uint256 allowed = allowance[from][msg.sender];
        require(allowed >= amount, "RejectUsdt: allowance");
        allowance[from][msg.sender] = allowed - amount;
        require(balanceOf[from] >= amount, "RejectUsdt: balance");
        require(!blocked[to], "RejectUsdt: transfer");
        balanceOf[from] -= amount;
        balanceOf[to] += amount;
        return true;
    }
}

interface IRaceSwapBuy {
    function buy(uint256 usdtAmount, uint256 minRaceOut, uint256 deadline) external;
}

contract RaceSwapBuyTwice {
    function buyTwice(address gateway, uint256 amount, uint256 minOut, uint256 deadline) external {
        IRaceSwapBuy(gateway).buy(amount, minOut, deadline);
        IRaceSwapBuy(gateway).buy(amount, minOut, deadline);
    }
}

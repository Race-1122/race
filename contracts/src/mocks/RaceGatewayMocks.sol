// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";

interface IRaceGatewayBuy {
    function buy(uint256 usdtAmount, uint256 minRaceOut, uint256 deadline) external;
}

contract RaceGatewayMockFactory {
    address public pair;

    function setPair(address pair_) external {
        pair = pair_;
    }

    function getPair(address, address) external view returns (address) {
        return pair;
    }
}

contract RaceGatewayMockPair {
    address public token0;
    address public token1;

    mapping(address => uint256) public lpBalance;
    mapping(address => mapping(address => uint256)) public lpAllowance;

    constructor(address token0_, address token1_) {
        token0 = token0_;
        token1 = token1_;
    }

    function balanceOf(address account) external view returns (uint256) {
        return lpBalance[account];
    }

    function approve(address spender, uint256 amount) external returns (bool) {
        lpAllowance[msg.sender][spender] = amount;
        return true;
    }

    function transferFrom(address from, address to, uint256 amount) external returns (bool) {
        uint256 allowed = lpAllowance[from][msg.sender];
        require(allowed >= amount, "RaceGatewayMockPair: allowance");
        lpAllowance[from][msg.sender] = allowed - amount;
        require(lpBalance[from] >= amount, "RaceGatewayMockPair: balance");
        lpBalance[from] -= amount;
        lpBalance[to] += amount;
        return true;
    }

    function mintLp(address to, uint256 amount) external {
        lpBalance[to] += amount;
    }

    function deliver(address token, address to, uint256 amount) external {
        IERC20(token).transfer(to, amount);
    }

    function deliverTwice(address token, address to, uint256 amount) external {
        IERC20(token).transfer(to, amount);
        IERC20(token).transfer(to, amount);
    }
}

/**
 * @notice Local router. Output tokens move from the pair so the token sees the pair as `from`.
 *         Input tokens move to the pair so a sell is `gateway -> pair`.
 */
contract RaceGatewayMockRouter {
    using SafeERC20 for IERC20;

    address public factoryAddress;
    address public pair;
    address public raceToken;
    address public usdtToken;
    uint256 public racePerUsdt = 10;
    bool public failNext;
    bool public reentered;
    address public attackGateway;

    constructor(address factory_, address pair_, address raceToken_, address usdtToken_) {
        factoryAddress = factory_;
        pair = pair_;
        raceToken = raceToken_;
        usdtToken = usdtToken_;
    }

    function factory() external view returns (address) {
        return factoryAddress;
    }

    function WETH() external pure returns (address) {
        return address(0);
    }

    function setFailNext(bool failNext_) external {
        failNext = failNext_;
    }

    function setAttackGateway(address gateway) external {
        attackGateway = gateway;
    }

    function approveToken(address token, address spender, uint256 amount) external {
        IERC20(token).approve(spender, amount);
    }

    function getAmountsOut(uint256 amountIn, address[] calldata path) external view returns (uint256[] memory amounts) {
        amounts = new uint256[](path.length);
        amounts[0] = amountIn;
        if (path.length >= 2) {
            amounts[1] = _out(path[0], path[1], amountIn);
        }
    }

    function addLiquidity(address, address, uint256, uint256, uint256, uint256, address, uint256)
        external
        pure
        returns (uint256, uint256, uint256)
    {
        return (0, 0, 0);
    }

    function swapExactTokensForTokensSupportingFeeOnTransferTokens(
        uint256 amountIn,
        uint256 amountOutMin,
        address[] calldata path,
        address to,
        uint256
    ) external {
        _swapExact(amountIn, amountOutMin, path, to);
    }

    function swapExactTokensForTokens(
        uint256 amountIn,
        uint256 amountOutMin,
        address[] calldata path,
        address to,
        uint256
    ) external returns (uint256[] memory amounts) {
        uint256 amountOut = _swapExact(amountIn, amountOutMin, path, to);
        amounts = new uint256[](2);
        amounts[0] = amountIn;
        amounts[1] = amountOut;
    }

    function _swapExact(
        uint256 amountIn,
        uint256 amountOutMin,
        address[] calldata path,
        address to
    ) internal returns (uint256 amountOut) {
        require(!failNext, "MockRouter: fail");
        require(path.length == 2, "MockRouter: path");
        amountOut = _out(path[0], path[1], amountIn);
        require(amountOut >= amountOutMin, "MockRouter: slippage");
        IERC20(path[0]).safeTransferFrom(msg.sender, pair, amountIn);
        RaceGatewayMockPair(pair).deliver(path[1], to, amountOut);
        if (attackGateway != address(0)) {
            try IRaceGatewayBuy(attackGateway).buy(1, 1, block.timestamp + 1 hours) {
                reentered = true;
            } catch {}
        }
    }

    function _out(address tokenIn, address tokenOut, uint256 amountIn) internal view returns (uint256) {
        if (tokenIn == usdtToken && tokenOut == raceToken) {
            return amountIn * racePerUsdt;
        }
        if (tokenIn == raceToken && tokenOut == usdtToken) {
            return amountIn / racePerUsdt;
        }
        revert("MockRouter: path");
    }
}

contract RaceGatewayBatch {
    function buyTwice(address gateway, uint256 amount, uint256 minOut, uint256 deadline) external {
        IRaceGatewayBuy(gateway).buy(amount, minOut, deadline);
        IRaceGatewayBuy(gateway).buy(amount, minOut, deadline);
    }
}

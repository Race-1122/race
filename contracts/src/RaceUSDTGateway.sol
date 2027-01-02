// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";
import {ReentrancyGuard} from "@openzeppelin/contracts/utils/ReentrancyGuard.sol";

import {IPancakeFactory, IPancakePair, IPancakeRouter02} from "./interfaces/IPancakeRouter.sol";

interface IRaceTradeGuard {
    function officialPair() external view returns (address);

    function attributeSell(address seller, uint256 amount) external;
}

/**
 * @title RaceUSDTGateway
 * @notice Optional USDT buy/sell path. It does not mint RACE and it does not own the Multisig.
 * @dev Unapproved economics stay unset:
 *        feeBps = 0 and maxFeeBps = 0 mean no fee can be charged yet.
 *        feeRecipient = 0.
 *        officialPair = 0 means buy and sell revert.
 *      Direct router trades are not blocked. This contract does not claim those trades pay the fee.
 *      10_000 is only the arithmetic ceiling of basis points, not a chosen production fee.
 */
contract RaceUSDTGateway is ReentrancyGuard {
    using SafeERC20 for IERC20;

    uint256 public constant BPS = 10_000;

    address public immutable multisig;
    IERC20 public immutable race;
    IERC20 public immutable usdt;
    IPancakeRouter02 public immutable router;

    address public feeRecipient;
    uint256 public feeBps;
    uint256 public maxFeeBps;
    address public officialPair;

    event Bought(address indexed user, uint256 usdtIn, uint256 feeUsdt, uint256 raceOut);
    event Sold(address indexed user, uint256 raceIn, uint256 usdtOut, uint256 feeUsdt);
    event FeePaid(address indexed user, address indexed recipient, uint256 usdtAmount);
    event FeeConfigUpdated(uint256 feeBps, uint256 maxFeeBps, address indexed recipient);
    event OfficialPairUpdated(address indexed pair);
    event Rescued(address indexed token, address indexed to, uint256 amount);

    modifier onlyMultisig() {
        require(msg.sender == multisig, "GW: not multisig");
        _;
    }

    constructor(address multisig_, address race_, address usdt_, address router_) {
        require(multisig_ != address(0), "GW: zero address");
        require(race_ != address(0) && usdt_ != address(0) && router_ != address(0), "GW: zero address");
        require(race_.code.length > 0 && usdt_.code.length > 0 && router_.code.length > 0, "GW: not a contract");
        require(race_ != usdt_, "GW: token");
        multisig = multisig_;
        race = IERC20(race_);
        usdt = IERC20(usdt_);
        router = IPancakeRouter02(router_);
    }

    function setMaxFeeBps(uint256 maxFeeBps_) external onlyMultisig {
        require(maxFeeBps_ <= BPS, "GW: fee ceiling");
        maxFeeBps = maxFeeBps_;
        if (feeBps > maxFeeBps_) {
            feeBps = maxFeeBps_;
        }
        emit FeeConfigUpdated(feeBps, maxFeeBps, feeRecipient);
    }

    function setFeeBps(uint256 feeBps_) external onlyMultisig {
        require(feeBps_ <= maxFeeBps, "GW: fee too high");
        feeBps = feeBps_;
        emit FeeConfigUpdated(feeBps, maxFeeBps, feeRecipient);
    }

    function setFeeRecipient(address recipient) external onlyMultisig {
        require(recipient != address(0) && recipient != address(this), "GW: zero address");
        feeRecipient = recipient;
        emit FeeConfigUpdated(feeBps, maxFeeBps, recipient);
    }

    /// @notice Pair must be the factory pair for this RACE and USDT, and the token must already record the same pair.
    function setOfficialPair(address pair) external onlyMultisig {
        require(pair != address(0) && pair.code.length > 0, "GW: bad pair");
        address factory = router.factory();
        require(factory != address(0) && factory.code.length > 0, "GW: factory");
        require(IPancakeFactory(factory).getPair(address(race), address(usdt)) == pair, "GW: unofficial pair");
        address token0 = IPancakePair(pair).token0();
        address token1 = IPancakePair(pair).token1();
        bool tokensMatch = (token0 == address(race) && token1 == address(usdt))
            || (token0 == address(usdt) && token1 == address(race));
        require(tokensMatch, "GW: pair tokens");
        require(IRaceTradeGuard(address(race)).officialPair() == pair, "GW: token pair");
        officialPair = pair;
        emit OfficialPairUpdated(pair);
    }

    function buy(uint256 usdtAmount, uint256 minRaceOut, uint256 deadline) external nonReentrant {
        require(officialPair != address(0), "GW: pair not set");
        require(usdtAmount > 0 && minRaceOut > 0, "GW: amount");
        require(deadline >= block.timestamp, "GW: deadline");

        uint256 fee = _fee(usdtAmount);
        uint256 swapAmount = usdtAmount - fee;
        require(swapAmount > 0, "GW: fee consumes input");

        usdt.safeTransferFrom(msg.sender, address(this), usdtAmount);
        if (fee > 0) {
            require(feeRecipient != address(0), "GW: fee wallet");
            usdt.safeTransfer(feeRecipient, fee);
            emit FeePaid(msg.sender, feeRecipient, fee);
        }

        usdt.forceApprove(address(router), swapAmount);
        uint256[] memory buyAmounts = router.swapExactTokensForTokens(
            swapAmount, minRaceOut, _path(address(usdt), address(race)), msg.sender, deadline
        );
        uint256 raceOut = buyAmounts[buyAmounts.length - 1];
        require(raceOut >= minRaceOut, "GW: slippage");
        emit Bought(msg.sender, usdtAmount, fee, raceOut);
    }

    function sell(uint256 raceAmount, uint256 minUsdtOut, uint256 deadline) external nonReentrant {
        require(officialPair != address(0), "GW: pair not set");
        require(raceAmount > 0 && minUsdtOut > 0, "GW: amount");
        require(deadline >= block.timestamp, "GW: deadline");

        // Exact pull assumes gateway is feeExempt on RaceCoin (ops requirement).
        race.safeTransferFrom(msg.sender, address(this), raceAmount);
        uint256 received = raceAmount;

        IRaceTradeGuard(address(race)).attributeSell(msg.sender, received);
        race.forceApprove(address(router), received);

        uint256[] memory sellAmounts = router.swapExactTokensForTokens(
            received, minUsdtOut, _path(address(race), address(usdt)), address(this), deadline
        );
        uint256 usdtGot = sellAmounts[sellAmounts.length - 1];
        require(usdtGot >= minUsdtOut, "GW: slippage");

        uint256 fee = _fee(usdtGot);
        uint256 payout = usdtGot - fee;
        if (fee > 0) {
            require(feeRecipient != address(0), "GW: fee wallet");
            usdt.safeTransfer(feeRecipient, fee);
            emit FeePaid(msg.sender, feeRecipient, fee);
        }
        if (payout > 0) {
            usdt.safeTransfer(msg.sender, payout);
        }
        emit Sold(msg.sender, received, payout, fee);
    }

    /// @notice Multisig recovery for tokens stuck outside an active swap. Users cannot call this.
    function rescueToken(address token, address to, uint256 amount) external onlyMultisig nonReentrant {
        require(token != address(0) && to != address(0) && amount > 0, "GW: rescue");
        IERC20(token).safeTransfer(to, amount);
        emit Rescued(token, to, amount);
    }

    function _fee(uint256 amount) internal view returns (uint256) {
        if (feeBps == 0 || amount == 0) {
            return 0;
        }
        require(feeBps <= maxFeeBps && maxFeeBps <= BPS, "GW: fee");
        require(amount <= type(uint256).max / feeBps, "GW: fee overflow");
        return (amount * feeBps) / BPS;
    }

    function _path(address tokenIn, address tokenOut) internal pure returns (address[] memory path) {
        path = new address[](2);
        path[0] = tokenIn;
        path[1] = tokenOut;
    }
}

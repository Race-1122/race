// SPDX-License-Identifier: MIT
pragma solidity ^0.8.22;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";
import {ReentrancyGuard} from "@openzeppelin/contracts/utils/ReentrancyGuard.sol";

import {IPancakeFactory, IPancakePair, IPancakeRouter02} from "./interfaces/IPancakeRouter.sol";

interface IRaceTradeGuard {
    function officialPair() external view returns (address);

    function attributeSell(address seller, uint256 amount) external;

    function tradingMode() external view returns (uint8);

    function MODE_NORMAL() external view returns (uint8);
}

/**
 * @title RaceSwapGatewayDirect
 * @notice Direct, non-upgradeable USDT ↔ RACE gateway. One deployed address, no proxy.
 * @dev Multisig can change configuration that already exists on this bytecode.
 *      It cannot replace this implementation. A future feature needs a new contract.
 *
 *      BUY slice (`buy.distributionBps`) is taken from incoming USDT; the rest is swapped.
 *      Enabled BUY with a 10_000 slice reverts so swap input cannot be zero.
 *      SELL slice is taken from gross USDT; the rest goes to the seller.
 *      No extra 2% fee. Six category weights must sum to 10_000 when a side is enabled.
 *
 *      Liquidity category sends USDT to the configured wallet. This contract does not
 *      add PancakeSwap liquidity automatically.
 */
contract RaceSwapGatewayDirect is ReentrancyGuard {
    using SafeERC20 for IERC20;

    uint256 public constant BPS = 10_000;
    uint8 public constant CATEGORY_COUNT = 6;
    uint8 public constant CAT_LIQUIDITY = 0;
    uint8 public constant CAT_TREASURY = 1;
    uint8 public constant CAT_TRADING = 2;
    uint8 public constant CAT_REFERRAL = 3;
    uint8 public constant CAT_EXPENSE = 4;
    uint8 public constant CAT_VALIDATOR = 5;

    uint16 public constant INIT_LIQUIDITY_BPS = 5_000;
    uint16 public constant INIT_TREASURY_BPS = 2_000;
    uint16 public constant INIT_TRADING_BPS = 800;
    uint16 public constant INIT_REFERRAL_BPS = 700;
    uint16 public constant INIT_EXPENSE_BPS = 1_000;
    uint16 public constant INIT_VALIDATOR_BPS = 500;

    struct SideConfig {
        address[6] wallets;
        uint16[6] bps;
        bool enabled;
        uint16 distributionBps;
    }

    address public immutable multisig;
    IERC20 public immutable race;
    IERC20 public immutable usdt;
    IPancakeRouter02 public router;
    address public officialPair;

    bool public paused;
    uint256 public minBuyUsdt;
    uint256 public minSellRace;
    uint256 public maxBuyUsdt;
    uint256 public maxSellRace;

    SideConfig internal _buy;
    SideConfig internal _sell;

    event Bought(
        address indexed user,
        uint256 usdtIn,
        uint256 distributedUsdt,
        uint256 swappedUsdt,
        uint256 raceOut
    );
    event Sold(
        address indexed user,
        uint256 raceIn,
        uint256 usdtGross,
        uint256 distributedUsdt,
        uint256 usdtNet
    );
    event Distributed(
        bool indexed isBuy,
        uint8 indexed category,
        address indexed wallet,
        uint256 amount,
        uint16 bps
    );
    event BuyConfigUpdated(address[6] wallets, uint16[6] bps, bool enabled, uint16 distributionBps);
    event SellConfigUpdated(address[6] wallets, uint16[6] bps, bool enabled, uint16 distributionBps);
    event OfficialPairUpdated(address indexed pair);
    event RouterUpdated(address indexed router);
    event TradeLimitsUpdated(uint256 minBuyUsdt, uint256 maxBuyUsdt, uint256 minSellRace, uint256 maxSellRace);
    event PauseUpdated(bool paused);
    event Rescued(address indexed token, address indexed to, uint256 amount);

    modifier onlyMultisig() {
        require(msg.sender == multisig, "RSGD: not multisig");
        _;
    }

    modifier whenNotPaused() {
        require(!paused, "RSGD: paused");
        _;
    }

    constructor(address multisig_, address race_, address usdt_, address router_) {
        require(multisig_ != address(0) && multisig_.code.length > 0, "RSGD: multisig");
        require(race_ != address(0) && usdt_ != address(0) && router_ != address(0), "RSGD: zero");
        require(race_.code.length > 0 && usdt_.code.length > 0 && router_.code.length > 0, "RSGD: contract");
        require(race_ != usdt_, "RSGD: token");
        multisig = multisig_;
        race = IERC20(race_);
        usdt = IERC20(usdt_);
        router = IPancakeRouter02(router_);
        _buy.bps = _initialBps();
        _sell.bps = _initialBps();
    }

    function buyConfig()
        external
        view
        returns (address[6] memory wallets, uint16[6] memory bps, bool enabled, uint16 distributionBps)
    {
        return (_buy.wallets, _buy.bps, _buy.enabled, _buy.distributionBps);
    }

    function sellConfig()
        external
        view
        returns (address[6] memory wallets, uint16[6] memory bps, bool enabled, uint16 distributionBps)
    {
        return (_sell.wallets, _sell.bps, _sell.enabled, _sell.distributionBps);
    }

    function pause() external onlyMultisig {
        paused = true;
        emit PauseUpdated(true);
    }

    function unpause() external onlyMultisig {
        paused = false;
        emit PauseUpdated(false);
    }

    function setBuyConfig(address[6] calldata wallets, uint16[6] calldata bps, bool enabled, uint16 distributionBps)
        external
        onlyMultisig
    {
        _validateSide(wallets, bps, enabled, distributionBps, true);
        _buy.wallets = wallets;
        _buy.bps = bps;
        _buy.enabled = enabled;
        _buy.distributionBps = distributionBps;
        emit BuyConfigUpdated(wallets, bps, enabled, distributionBps);
    }

    function setSellConfig(address[6] calldata wallets, uint16[6] calldata bps, bool enabled, uint16 distributionBps)
        external
        onlyMultisig
    {
        _validateSide(wallets, bps, enabled, distributionBps, false);
        _sell.wallets = wallets;
        _sell.bps = bps;
        _sell.enabled = enabled;
        _sell.distributionBps = distributionBps;
        emit SellConfigUpdated(wallets, bps, enabled, distributionBps);
    }

    function setBuyWallet(uint8 category, address wallet) external onlyMultisig {
        require(category < CATEGORY_COUNT, "RSGD: category");
        require(wallet != address(0) && wallet != address(this), "RSGD: wallet");
        _buy.wallets[category] = wallet;
        emit BuyConfigUpdated(_buy.wallets, _buy.bps, _buy.enabled, _buy.distributionBps);
    }

    function setSellWallet(uint8 category, address wallet) external onlyMultisig {
        require(category < CATEGORY_COUNT, "RSGD: category");
        require(wallet != address(0) && wallet != address(this), "RSGD: wallet");
        _sell.wallets[category] = wallet;
        emit SellConfigUpdated(_sell.wallets, _sell.bps, _sell.enabled, _sell.distributionBps);
    }

    function setOfficialPair(address pair) external onlyMultisig {
        require(pair != address(0) && pair.code.length > 0, "RSGD: pair");
        address factory = router.factory();
        require(factory != address(0) && factory.code.length > 0, "RSGD: factory");
        require(IPancakeFactory(factory).getPair(address(race), address(usdt)) == pair, "RSGD: unofficial pair");
        address token0 = IPancakePair(pair).token0();
        address token1 = IPancakePair(pair).token1();
        bool tokensMatch = (token0 == address(race) && token1 == address(usdt))
            || (token0 == address(usdt) && token1 == address(race));
        require(tokensMatch, "RSGD: pair tokens");
        require(IRaceTradeGuard(address(race)).officialPair() == pair, "RSGD: token pair");
        officialPair = pair;
        emit OfficialPairUpdated(pair);
    }

    function setRouter(address router_) external onlyMultisig {
        require(router_ != address(0) && router_.code.length > 0, "RSGD: router");
        router = IPancakeRouter02(router_);
        officialPair = address(0);
        emit RouterUpdated(router_);
    }

    function setTradeLimits(uint256 minBuyUsdt_, uint256 maxBuyUsdt_, uint256 minSellRace_, uint256 maxSellRace_)
        external
        onlyMultisig
    {
        if (minBuyUsdt_ != 0 && maxBuyUsdt_ != 0) {
            require(minBuyUsdt_ <= maxBuyUsdt_, "RSGD: buy bounds");
        }
        if (minSellRace_ != 0 && maxSellRace_ != 0) {
            require(minSellRace_ <= maxSellRace_, "RSGD: sell bounds");
        }
        minBuyUsdt = minBuyUsdt_;
        maxBuyUsdt = maxBuyUsdt_;
        minSellRace = minSellRace_;
        maxSellRace = maxSellRace_;
        emit TradeLimitsUpdated(minBuyUsdt_, maxBuyUsdt_, minSellRace_, maxSellRace_);
    }

    function buy(uint256 usdtAmount, uint256 minRaceOut, uint256 deadline) external nonReentrant whenNotPaused {
        require(IRaceTradeGuard(address(race)).tradingMode() == IRaceTradeGuard(address(race)).MODE_NORMAL(), "RSGD: mode");
        require(officialPair != address(0), "RSGD: pair not set");
        require(usdtAmount > 0 && minRaceOut > 0, "RSGD: amount");
        require(deadline >= block.timestamp, "RSGD: deadline");
        if (minBuyUsdt != 0) require(usdtAmount >= minBuyUsdt, "RSGD: min buy");
        if (maxBuyUsdt != 0) require(usdtAmount <= maxBuyUsdt, "RSGD: max buy");

        (uint256 toDistribute, uint256 toSwap) = _split(_buy, usdtAmount, true);
        usdt.safeTransferFrom(msg.sender, address(this), usdtAmount);
        if (toDistribute > 0) {
            _pay(_buy, toDistribute, true);
        }

        usdt.forceApprove(address(router), toSwap);
        uint256[] memory buyAmounts = router.swapExactTokensForTokens(
            toSwap, minRaceOut, _path(address(usdt), address(race)), msg.sender, deadline
        );
        uint256 raceOut = buyAmounts[buyAmounts.length - 1];
        require(raceOut >= minRaceOut, "RSGD: slippage");
        emit Bought(msg.sender, usdtAmount, toDistribute, toSwap, raceOut);
    }

    function sell(uint256 raceAmount, uint256 minUsdtOut, uint256 deadline) external nonReentrant whenNotPaused {
        require(IRaceTradeGuard(address(race)).tradingMode() == IRaceTradeGuard(address(race)).MODE_NORMAL(), "RSGD: mode");
        require(officialPair != address(0), "RSGD: pair not set");
        require(raceAmount > 0 && minUsdtOut > 0, "RSGD: amount");
        require(deadline >= block.timestamp, "RSGD: deadline");
        if (minSellRace != 0) require(raceAmount >= minSellRace, "RSGD: min sell");
        if (maxSellRace != 0) require(raceAmount <= maxSellRace, "RSGD: max sell");

        // Exact pull assumes gateway is feeExempt on RaceCoin (ops requirement).
        race.safeTransferFrom(msg.sender, address(this), raceAmount);
        uint256 received = raceAmount;

        IRaceTradeGuard(address(race)).attributeSell(msg.sender, received);
        race.forceApprove(address(router), received);

        uint256[] memory sellAmounts = router.swapExactTokensForTokens(
            received, minUsdtOut, _path(address(race), address(usdt)), address(this), deadline
        );
        uint256 usdtGross = sellAmounts[sellAmounts.length - 1];
        require(usdtGross >= minUsdtOut, "RSGD: slippage");

        (uint256 toDistribute, uint256 payout) = _split(_sell, usdtGross, false);
        if (toDistribute > 0) {
            _pay(_sell, toDistribute, false);
        }
        if (payout > 0) {
            usdt.safeTransfer(msg.sender, payout);
        }
        emit Sold(msg.sender, received, usdtGross, toDistribute, payout);
    }

    function rescueToken(address token, address to, uint256 amount) external onlyMultisig nonReentrant {
        require(token != address(0) && to != address(0) && amount > 0, "RSGD: rescue");
        IERC20(token).safeTransfer(to, amount);
        emit Rescued(token, to, amount);
    }

    function _initialBps() internal pure returns (uint16[6] memory bps) {
        bps[CAT_LIQUIDITY] = INIT_LIQUIDITY_BPS;
        bps[CAT_TREASURY] = INIT_TREASURY_BPS;
        bps[CAT_TRADING] = INIT_TRADING_BPS;
        bps[CAT_REFERRAL] = INIT_REFERRAL_BPS;
        bps[CAT_EXPENSE] = INIT_EXPENSE_BPS;
        bps[CAT_VALIDATOR] = INIT_VALIDATOR_BPS;
    }

    function _validateSide(
        address[6] calldata wallets,
        uint16[6] calldata bps,
        bool enabled,
        uint16 distributionBps,
        bool isBuy
    ) internal view {
        require(distributionBps <= BPS, "RSGD: slice");
        if (enabled && isBuy) {
            require(distributionBps < BPS, "RSGD: buy leaves no swap");
        }
        if (!enabled) {
            return;
        }
        uint256 total;
        for (uint256 i = 0; i < CATEGORY_COUNT; i++) {
            require(wallets[i] != address(0) && wallets[i] != address(this), "RSGD: wallet");
            total += bps[i];
        }
        require(total == BPS, "RSGD: bps total");
        for (uint256 i = 0; i < CATEGORY_COUNT; i++) {
            for (uint256 j = i + 1; j < CATEGORY_COUNT; j++) {
                require(wallets[i] != wallets[j], "RSGD: duplicate wallet");
            }
        }
    }

    function _split(SideConfig storage cfg, uint256 amount, bool isBuy)
        internal
        view
        returns (uint256 toDistribute, uint256 remainder)
    {
        if (!cfg.enabled || cfg.distributionBps == 0) {
            return (0, amount);
        }
        toDistribute = (amount * cfg.distributionBps) / BPS;
        remainder = amount - toDistribute;
        if (isBuy) {
            require(remainder > 0, "RSGD: buy leaves no swap");
        }
    }

    function _pay(SideConfig storage cfg, uint256 base, bool isBuy) internal {
        uint256 paid;
        for (uint256 i = 0; i < CATEGORY_COUNT; i++) {
            uint256 share = (base * cfg.bps[i]) / BPS;
            if (i == CATEGORY_COUNT - 1) {
                share = base - paid;
            }
            if (share == 0) {
                continue;
            }
            paid += share;
            usdt.safeTransfer(cfg.wallets[i], share);
            emit Distributed(isBuy, uint8(i), cfg.wallets[i], share, cfg.bps[i]);
        }
        require(paid == base, "RSGD: dust");
    }

    function _path(address tokenIn, address tokenOut) internal pure returns (address[] memory path) {
        path = new address[](2);
        path[0] = tokenIn;
        path[1] = tokenOut;
    }
}

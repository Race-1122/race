// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";
import {ReentrancyGuard} from "@openzeppelin/contracts/utils/ReentrancyGuard.sol";

interface IRaceSellBurn {
    function takeSellBurn(uint256 sellAmount) external returns (uint256 burned);
}

/// @title RaceInternalSwap — RACE/USDT vault (BUY 0%, SELL 2% USDT).
/// @dev After Multisig registers this vault via RaceCoin.setSellBurnMarket, SELL also diverts
///      Multisig-configured sell-burn RACE (default 1%, lifetime cap 4 Cr on the token).
contract RaceInternalSwap is ReentrancyGuard {
    using SafeERC20 for IERC20;

    uint256 public constant BPS = 10_000;

    address public immutable admin;
    address public immutable multisig;
    address public immutable raceToken;
    address public immutable usdtToken;

    uint256 public priceUsdtPerRace;

    address public feeRecipient;

    bool public paused;

    bool public antiBotEnabled = true;

    uint256 public maxBuyUsdt;
    uint256 public maxSellRace;

    mapping(address => bool) public isSwapExempt;

    uint256 public constant BUY_FEE_BPS = 0;
    uint256 public constant SELL_FEE_BPS = 200;
    uint256 public swapFeeBps = SELL_FEE_BPS;

    address public executor;

    uint64 public minTradeInterval = 60;
    uint64 public tradeWindow = 1 hours;
    uint32 public maxTradesPerWindow = 8;
    uint32 public maxTradesPerBlock = 1;

    uint64 public constant MAX_TEMP_RESTRICT_SECONDS = 24 hours;
    uint64 public defaultTempRestrictSeconds = 1 hours;

    uint64 public circuitWindow = 1 hours;
    uint32 public circuitMaxTrips = 20;
    uint64 public circuitWindowStart;
    uint32 public circuitTripsInWindow;
    bool public circuitBroken;

    uint256 public reserveRace;
    uint256 public reserveUsdt;

    mapping(address => bool) public isSystemUser;
    mapping(address => bool) public isBlocked; // manual Multisig block
    mapping(address => bool) public isAutoLocked;
    mapping(address => uint64) public tradeRestrictUntil;

    struct TradeGuard {
        uint64 windowStart;
        uint32 tradesInWindow;
        uint64 lastTradeAt;
        uint64 lastTradeBlock;
        uint32 tradesInBlock;
    }

    mapping(address => TradeGuard) public tradeGuards;

    event Deposited(address indexed token, address indexed from, uint256 amount, uint256 reserveRace, uint256 reserveUsdt);
    event LiquidityAdded(
        address indexed from, uint256 raceAmount, uint256 usdtAmount, uint256 reserveRace, uint256 reserveUsdt
    );
    event Withdrawn(address indexed token, address indexed to, uint256 amount, string purpose);
    event LiquidityWithdrawn(
        address indexed to, uint256 raceAmount, uint256 usdtAmount, uint256 reserveRace, uint256 reserveUsdt, string purpose
    );
    event LiquiditySynced(uint256 reserveRace, uint256 reserveUsdt);

    event SystemUserUpdated(address indexed account, bool allowed);
    event BlockedUpdated(address indexed account, bool blocked);
    event AutoLocked(address indexed account, string reason);
    event AutoUnlocked(address indexed account);
    event TempRestricted(address indexed account, uint64 until, string reason);
    event TempRestrictionReleased(address indexed account);
    event CircuitBroken(uint32 trips, uint64 windowStart);
    event CircuitCleared();
    event TempRestrictConfigUpdated(uint64 defaultTempRestrictSeconds);
    event CircuitConfigUpdated(uint64 circuitWindow, uint32 circuitMaxTrips);

    event SwapBuy(address indexed user, uint256 usdtIn, uint256 raceOut, uint256 feeUsdt, uint256 priceUsdtPerRace);
    event SwapSell(address indexed user, uint256 raceIn, uint256 usdtOut, uint256 feeUsdt, uint256 priceUsdtPerRace);

    event PriceUpdated(uint256 priceUsdtPerRace);
    event FeeRecipientUpdated(address feeRecipient);
    event SwapFeeBpsUpdated(uint256 swapFeeBps);
    event ExecutorUpdated(address indexed executor);
    event StuckReleased(address indexed token, address indexed to, uint256 amount);
    event AntiBotConfigUpdated(uint64 minTradeInterval, uint64 tradeWindow, uint32 maxTradesPerWindow, uint32 maxTradesPerBlock);
    event Paused(bool paused);
    event AntiBotEnabled(bool enabled);
    event SwapLimitsUpdated(uint256 maxBuyUsdt, uint256 maxSellRace);
    event SwapExemptUpdated(address indexed account, bool exempt);

    modifier onlyMultisig() {
        require(msg.sender == multisig, "RaceInternalSwap: not multisig");
        _;
    }

    modifier onlyAdmin() {
        require(msg.sender == admin, "RaceInternalSwap: not admin");
        _;
    }

    modifier whenNotPaused() {
        require(!paused, "RaceInternalSwap: paused");
        _;
    }

    constructor(
        address admin_,
        address multisig_,
        address raceToken_,
        address usdtToken_,
        uint256 priceUsdtPerRace_
    ) {
        require(admin_ != address(0), "RaceInternalSwap: zero admin");
        require(multisig_ != address(0), "RaceInternalSwap: zero multisig");
        require(raceToken_ != address(0), "RaceInternalSwap: zero race");
        require(usdtToken_ != address(0), "RaceInternalSwap: zero usdt");
        require(raceToken_ != usdtToken_, "RaceInternalSwap: race==usdt");
        require(priceUsdtPerRace_ > 0, "RaceInternalSwap: zero price");

        admin = admin_;
        multisig = multisig_;
        raceToken = raceToken_;
        usdtToken = usdtToken_;
        priceUsdtPerRace = priceUsdtPerRace_;
    }

    function getReserves() external view returns (uint256 race, uint256 usdt) {
        return (reserveRace, reserveUsdt);
    }

    /// @notice Single read for ops/UI: reserves, price, pause, and configured fee.
    function getLiquidityStatus()
        external
        view
        returns (
            uint256 raceReserve,
            uint256 usdtReserve,
            uint256 price,
            bool isPaused,
            address feeTo,
            uint256 sellFeeBps
        )
    {
        return (reserveRace, reserveUsdt, effectivePriceUsdtPerRace(), paused, feeRecipient, swapFeeBps);
    }

    function canSwap(address account) public view returns (bool) {
        if (!isSystemUser[account] || isBlocked[account] || isAutoLocked[account] || paused || circuitBroken) {
            return false;
        }
        return tradeRestrictUntil[account] == 0 || block.timestamp >= tradeRestrictUntil[account];
    }

    function isBot(address account) external view returns (bool) {
        if (isBlocked[account] || isAutoLocked[account]) return true;
        return tradeRestrictUntil[account] != 0 && block.timestamp < tradeRestrictUntil[account];
    }

    function isTemporarilyRestricted(address account) public view returns (bool) {
        return tradeRestrictUntil[account] != 0 && block.timestamp < tradeRestrictUntil[account];
    }

    function feeOnUsdt(uint256 usdtAmount) public pure returns (uint256) {
        return (usdtAmount * SELL_FEE_BPS) / BPS;
    }

    /// @notice Trade price USDT per 1 RACE. Auto = pool USDT÷RACE when both reserves > 0 (admin setPrice not needed).
    function effectivePriceUsdtPerRace() public view returns (uint256) {
        if (reserveRace > 0 && reserveUsdt > 0) {
            return (reserveUsdt * 1e18) / reserveRace;
        }
        return priceUsdtPerRace;
    }

    /// @dev Keep priceUsdtPerRace storage mirrored for explorers / old UIs after LP or trades.
    function _syncPriceFromReserves() private {
        if (reserveRace == 0 || reserveUsdt == 0) {
            return;
        }
        uint256 p = (reserveUsdt * 1e18) / reserveRace;
        if (p != priceUsdtPerRace) {
            priceUsdtPerRace = p;
            emit PriceUpdated(p);
        }
    }

    function quoteBuyRaceOut(uint256 usdtIn) public view returns (uint256 raceOut, uint256 feeUsdt) {
        require(usdtIn > 0, "RaceInternalSwap: zero in");
        uint256 px = effectivePriceUsdtPerRace();
        require(px > 0, "RaceInternalSwap: zero price");
        feeUsdt = 0;
        raceOut = (usdtIn * 1e18) / px;
        require(raceOut > 0, "RaceInternalSwap: bad quote");
    }

    function quoteSellUsdtOut(uint256 raceIn) public view returns (uint256 usdtOut, uint256 feeUsdt) {
        require(raceIn > 0, "RaceInternalSwap: zero in");
        uint256 px = effectivePriceUsdtPerRace();
        require(px > 0, "RaceInternalSwap: zero price");
        uint256 grossUsdt = (raceIn * px) / 1e18;
        feeUsdt = feeOnUsdt(grossUsdt);
        usdtOut = grossUsdt - feeUsdt;
        require(usdtOut > 0, "RaceInternalSwap: bad quote");
    }

    /// @notice Owner/deploy-admin liquidity add. Both RACE + USDT required; amounts may differ.
    /// @dev `admin` = constructor deploy-owner address (immutable). Strangers cannot add LP.
    function addLiquidity(uint256 raceAmount, uint256 usdtAmount)
        external
        onlyAdmin
        nonReentrant
        whenNotPaused
    {
        require(raceAmount > 0 && usdtAmount > 0, "RaceInternalSwap: zero amount");
        uint256 raceRecv = _pull(raceToken, msg.sender, raceAmount);
        uint256 usdtRecv = _pull(usdtToken, msg.sender, usdtAmount);
        require(raceRecv > 0 && usdtRecv > 0, "RaceInternalSwap: zero recv");
        reserveRace += raceRecv;
        reserveUsdt += usdtRecv;
        _syncPriceFromReserves();
        emit Deposited(raceToken, msg.sender, raceRecv, reserveRace, reserveUsdt);
        emit Deposited(usdtToken, msg.sender, usdtRecv, reserveRace, reserveUsdt);
        emit LiquidityAdded(msg.sender, raceRecv, usdtRecv, reserveRace, reserveUsdt);
    }

    /// @notice One-sided top-up (RACE or USDT). Only deploy-owner `admin` — not public.
    function deposit(address token, uint256 amount) external onlyAdmin nonReentrant whenNotPaused {
        require(token == raceToken || token == usdtToken, "RaceInternalSwap: bad token");
        require(amount > 0, "RaceInternalSwap: zero amount");

        uint256 received = _pull(token, msg.sender, amount);
        if (token == raceToken) {
            reserveRace += received;
        } else {
            reserveUsdt += received;
        }
        _syncPriceFromReserves();

        emit Deposited(token, msg.sender, received, reserveRace, reserveUsdt);
    }

    /// @notice Same as addLiquidity (both sides). Kept for older scripts; onlyAdmin.
    function depositBoth(uint256 raceAmount, uint256 usdtAmount) external onlyAdmin nonReentrant whenNotPaused {
        require(raceAmount > 0 && usdtAmount > 0, "RaceInternalSwap: zero amount");
        uint256 raceRecv = _pull(raceToken, msg.sender, raceAmount);
        uint256 usdtRecv = _pull(usdtToken, msg.sender, usdtAmount);
        reserveRace += raceRecv;
        reserveUsdt += usdtRecv;
        _syncPriceFromReserves();
        emit Deposited(raceToken, msg.sender, raceRecv, reserveRace, reserveUsdt);
        emit Deposited(usdtToken, msg.sender, usdtRecv, reserveRace, reserveUsdt);
        emit LiquidityAdded(msg.sender, raceRecv, usdtRecv, reserveRace, reserveUsdt);
    }

    function setExecutor(address executor_) external onlyMultisig {
        require(executor_ != address(0) && executor_.code.length > 0, "RaceInternalSwap: executor");
        executor = executor_;
        emit ExecutorUpdated(executor_);
    }

    function swapBuy(uint256 usdtIn, uint256 minRaceOut)
        external
        nonReentrant
        whenNotPaused
        returns (uint256 raceOut)
    {
        return _swapBuy(msg.sender, usdtIn, minRaceOut, true);
    }

    function swapBuyFor(address user, uint256 usdtIn, uint256 minRaceOut)
        external
        nonReentrant
        whenNotPaused
        returns (uint256 raceOut)
    {
        require(msg.sender == executor, "RaceInternalSwap: not executor");
        require(user != address(0), "RaceInternalSwap: zero user");
        return _swapBuy(user, usdtIn, minRaceOut, false);
    }

    
    function swapBuyPrepaidFor(address user, uint256 usdtCredited, uint256 minRaceOut)
        external
        nonReentrant
        whenNotPaused
        returns (uint256 raceOut)
    {
        return _swapBuyPrepaid(user, usdtCredited, usdtCredited, minRaceOut);
    }

    /// @notice Prepaid USDT credit may be smaller than quoteUsdt (BUY distribution):
    ///         vault receives `usdtCredited` into reserves, user gets RACE for full `quoteUsdt`.
    function swapBuyPrepaidQuotedFor(
        address user,
        uint256 usdtCredited,
        uint256 quoteUsdt,
        uint256 minRaceOut
    ) external nonReentrant whenNotPaused returns (uint256 raceOut) {
        return _swapBuyPrepaid(user, usdtCredited, quoteUsdt, minRaceOut);
    }

    function _swapBuyPrepaid(
        address user,
        uint256 usdtCredited,
        uint256 quoteUsdt,
        uint256 minRaceOut
    ) internal returns (uint256 raceOut) {
        require(msg.sender == executor, "RaceInternalSwap: not executor");
        require(user != address(0), "RaceInternalSwap: zero user");
        require(usdtCredited > 0 && quoteUsdt > 0, "RaceInternalSwap: zero in");
        require(quoteUsdt >= usdtCredited, "RaceInternalSwap: quote");

        _requireTradingOpen(user, false);
        require(!_lockAndRejectBot(user), "RaceInternalSwap: bot");
        if (maxBuyUsdt != 0) {
            require(quoteUsdt <= maxBuyUsdt, "RaceInternalSwap: max buy");
        }

        uint256 usdtBal = IERC20(usdtToken).balanceOf(address(this));
        require(usdtBal >= reserveUsdt + usdtCredited, "RaceInternalSwap: usdt not prepaid");

        uint256 feeUsdt;
        uint256 px = effectivePriceUsdtPerRace();
        (raceOut, feeUsdt) = quoteBuyRaceOut(quoteUsdt);
        require(feeUsdt == 0, "RaceInternalSwap: buy fee");
        require(raceOut >= minRaceOut, "RaceInternalSwap: slippage");
        require(raceOut <= reserveRace, "RaceInternalSwap: insolvent");

        reserveUsdt += usdtCredited;
        reserveRace -= raceOut;
        _syncPriceFromReserves();

        IERC20(raceToken).safeTransfer(user, raceOut);
        // Event usdtIn = quoteUsdt so explorers show full user buy size.
        emit SwapBuy(user, quoteUsdt, raceOut, 0, px);
    }

    
    function swapSell(uint256 raceIn, uint256 minUsdtOut)
        external
        nonReentrant
        whenNotPaused
        returns (uint256 usdtOut)
    {
        return _swapSell(msg.sender, raceIn, minUsdtOut, true);
    }

    function swapSellFor(address user, uint256 raceIn, uint256 minUsdtOut)
        external
        nonReentrant
        whenNotPaused
        returns (uint256 usdtOut)
    {
        require(msg.sender == executor, "RaceInternalSwap: not executor");
        require(user != address(0), "RaceInternalSwap: zero user");
        return _swapSell(user, raceIn, minUsdtOut, false);
    }

    function _swapBuy(address user, uint256 usdtIn, uint256 minRaceOut, bool requireSystemUser)
        internal
        returns (uint256 raceOut)
    {
        _requireTradingOpen(user, requireSystemUser);
        require(!_lockAndRejectBot(user), "RaceInternalSwap: bot");
        require(usdtIn > 0, "RaceInternalSwap: zero in");
        if (maxBuyUsdt != 0) {
            require(usdtIn <= maxBuyUsdt, "RaceInternalSwap: max buy");
        }

        (uint256 quotedOut, ) = quoteBuyRaceOut(usdtIn);
        require(quotedOut >= minRaceOut, "RaceInternalSwap: slippage");

        uint256 usdtRecv = _pull(usdtToken, user, usdtIn);
        require(usdtRecv == usdtIn, "RaceInternalSwap: usdt fotr");

        uint256 feeUsdt;
        uint256 px = effectivePriceUsdtPerRace();
        (raceOut, feeUsdt) = quoteBuyRaceOut(usdtRecv);
        require(raceOut >= minRaceOut, "RaceInternalSwap: slippage");
        require(raceOut <= reserveRace, "RaceInternalSwap: insolvent");

        reserveRace -= raceOut;
        reserveUsdt += usdtRecv - feeUsdt;
        _syncPriceFromReserves();
        _payFee(feeUsdt);

        IERC20(raceToken).safeTransfer(user, raceOut);

        emit SwapBuy(user, usdtRecv, raceOut, feeUsdt, px);
    }

    function _swapSell(address user, uint256 raceIn, uint256 minUsdtOut, bool requireSystemUser)
        internal
        returns (uint256 usdtOut)
    {
        _requireTradingOpen(user, requireSystemUser);
        require(!_lockAndRejectBot(user), "RaceInternalSwap: bot");
        require(raceIn > 0, "RaceInternalSwap: zero in");
        if (maxSellRace != 0) {
            require(raceIn <= maxSellRace, "RaceInternalSwap: max sell");
        }

        uint256 raceRecv = _pull(raceToken, user, raceIn);
        require(raceRecv > 0, "RaceInternalSwap: zero recv");

        // Token sell-burn (no-op until Multisig setSellBurnMarket(this) + burn config).
        uint256 burned = IRaceSellBurn(raceToken).takeSellBurn(raceRecv);
        uint256 raceNet = raceRecv - burned;

        uint256 feeUsdt;
        uint256 px = effectivePriceUsdtPerRace();
        (usdtOut, feeUsdt) = quoteSellUsdtOut(raceNet);
        require(usdtOut >= minUsdtOut, "RaceInternalSwap: slippage");
        require(usdtOut + feeUsdt <= reserveUsdt, "RaceInternalSwap: insolvent");

        reserveRace += raceNet;
        reserveUsdt -= usdtOut + feeUsdt;
        _syncPriceFromReserves();

        IERC20(usdtToken).safeTransfer(user, usdtOut);
        _payFee(feeUsdt);

        emit SwapSell(user, raceNet, usdtOut, feeUsdt, px);
    }

    /// @notice Multisig-only (3-of-5) single-token reserve withdraw. Admin/deployer cannot call.
    function withdraw(address token, address to, uint256 amount, string calldata purpose)
        external
        onlyMultisig
        nonReentrant
    {
        _withdrawToken(token, to, amount, purpose);
    }

    /// @notice Multisig-only liquidity withdraw. Pass `type(uint256).max` on a side to pull that full reserve.
    /// @dev Call path: 3-of-5 Multisig approve → execute. Admin/deployer cannot withdraw.
    function withdrawLiquidity(uint256 raceAmount, uint256 usdtAmount, address to, string calldata purpose)
        external
        onlyMultisig
        nonReentrant
    {
        require(to != address(0), "RaceInternalSwap: zero to");
        require(bytes(purpose).length > 0, "RaceInternalSwap: empty purpose");
        require(raceAmount > 0 || usdtAmount > 0, "RaceInternalSwap: zero amount");

        uint256 raceOut;
        uint256 usdtOut;
        if (raceAmount > 0) {
            raceOut = raceAmount == type(uint256).max ? reserveRace : raceAmount;
            require(raceOut > 0 && raceOut <= reserveRace, "RaceInternalSwap: exceeds reserve");
            reserveRace -= raceOut;
            IERC20(raceToken).safeTransfer(to, raceOut);
            emit Withdrawn(raceToken, to, raceOut, purpose);
        }
        if (usdtAmount > 0) {
            usdtOut = usdtAmount == type(uint256).max ? reserveUsdt : usdtAmount;
            require(usdtOut > 0 && usdtOut <= reserveUsdt, "RaceInternalSwap: exceeds reserve");
            reserveUsdt -= usdtOut;
            IERC20(usdtToken).safeTransfer(to, usdtOut);
            emit Withdrawn(usdtToken, to, usdtOut, purpose);
        }
        emit LiquidityWithdrawn(to, raceOut, usdtOut, reserveRace, reserveUsdt, purpose);
        _syncPriceFromReserves();
    }

    function setSystemUser(address account, bool allowed) external onlyMultisig {
        require(account != address(0), "RaceInternalSwap: zero account");
        isSystemUser[account] = allowed;
        emit SystemUserUpdated(account, allowed);
    }

    function setSystemUsers(address[] calldata accounts, bool allowed) external onlyMultisig {
        uint256 n = accounts.length;
        require(n > 0 && n <= 200, "RaceInternalSwap: bad batch");
        for (uint256 i = 0; i < n; i++) {
            address a = accounts[i];
            require(a != address(0), "RaceInternalSwap: zero account");
            isSystemUser[a] = allowed;
            emit SystemUserUpdated(a, allowed);
        }
    }

    function setBlocked(address account, bool blocked) external onlyMultisig {
        require(account != address(0), "RaceInternalSwap: zero account");
        isBlocked[account] = blocked;
        emit BlockedUpdated(account, blocked);
    }

    function setBlockedBatch(address[] calldata accounts, bool blocked) external onlyMultisig {
        uint256 n = accounts.length;
        require(n > 0 && n <= 200, "RaceInternalSwap: bad batch");
        for (uint256 i = 0; i < n; i++) {
            address a = accounts[i];
            require(a != address(0), "RaceInternalSwap: zero account");
            isBlocked[a] = blocked;
            emit BlockedUpdated(a, blocked);
        }
    }

    function unlockAutoLock(address account) external onlyMultisig {
        require(account != address(0), "RaceInternalSwap: zero account");
        isAutoLocked[account] = false;
        TradeGuard storage g = tradeGuards[account];
        g.tradesInWindow = 0;
        g.tradesInBlock = 0;
        emit AutoUnlocked(account);
    }

    function releaseTempRestriction(address account) external onlyMultisig {
        require(account != address(0), "RaceInternalSwap: zero account");
        tradeRestrictUntil[account] = 0;
        TradeGuard storage g = tradeGuards[account];
        g.tradesInWindow = 0;
        g.tradesInBlock = 0;
        emit TempRestrictionReleased(account);
    }

    function setTempRestrictSeconds(uint64 seconds_) external onlyMultisig {
        require(seconds_ >= 1 minutes && seconds_ <= MAX_TEMP_RESTRICT_SECONDS, "RaceInternalSwap: bad temp");
        defaultTempRestrictSeconds = seconds_;
        emit TempRestrictConfigUpdated(seconds_);
    }

    function setCircuitConfig(uint64 window_, uint32 maxTrips_) external onlyMultisig {
        require(window_ >= 1 minutes && window_ <= 7 days, "RaceInternalSwap: bad circuit window");
        require(maxTrips_ >= 1 && maxTrips_ <= 1000, "RaceInternalSwap: bad circuit trips");
        circuitWindow = window_;
        circuitMaxTrips = maxTrips_;
        emit CircuitConfigUpdated(window_, maxTrips_);
    }

    function clearCircuitBreaker() external onlyMultisig {
        circuitBroken = false;
        circuitTripsInWindow = 0;
        circuitWindowStart = 0;
        emit CircuitCleared();
    }

    function pause() external {
        require(msg.sender == multisig || msg.sender == executor, "RaceInternalSwap: not auth");
        paused = true;
        emit Paused(true);
    }

    function unpause() external {
        require(msg.sender == multisig || msg.sender == executor, "RaceInternalSwap: not auth");
        paused = false;
        emit Paused(false);
    }

    function setPaused(bool paused_) external onlyMultisig {
        paused = paused_;
        emit Paused(paused_);
    }

    function setAntiBotEnabled(bool enabled) external onlyMultisig {
        antiBotEnabled = enabled;
        emit AntiBotEnabled(enabled);
    }

    function setAutoLocked(address account, bool locked) external onlyMultisig {
        require(account != address(0), "RaceInternalSwap: zero account");
        isAutoLocked[account] = locked;
        if (locked) {
            emit AutoLocked(account, "manual");
        } else {
            emit AutoUnlocked(account);
        }
    }

    function setAutoLockedBatch(address[] calldata accounts, bool locked) external onlyMultisig {
        uint256 n = accounts.length;
        require(n > 0 && n <= 200, "RaceInternalSwap: bad batch");
        for (uint256 i = 0; i < n; i++) {
            address a = accounts[i];
            require(a != address(0), "RaceInternalSwap: zero account");
            isAutoLocked[a] = locked;
            if (locked) {
                emit AutoLocked(a, "manual");
            } else {
                emit AutoUnlocked(a);
            }
        }
    }

    function setMaxSwap(uint256 maxBuyUsdt_, uint256 maxSellRace_) external onlyMultisig {
        maxBuyUsdt = maxBuyUsdt_;
        maxSellRace = maxSellRace_;
        emit SwapLimitsUpdated(maxBuyUsdt_, maxSellRace_);
    }

    function setSwapExempt(address account, bool exempt) external onlyMultisig {
        require(account != address(0), "RaceInternalSwap: zero account");
        isSwapExempt[account] = exempt;
        emit SwapExemptUpdated(account, exempt);
    }

    function setSwapExemptBatch(address[] calldata accounts, bool exempt) external onlyMultisig {
        uint256 n = accounts.length;
        require(n > 0 && n <= 200, "RaceInternalSwap: bad batch");
        for (uint256 i = 0; i < n; i++) {
            address a = accounts[i];
            require(a != address(0), "RaceInternalSwap: zero account");
            isSwapExempt[a] = exempt;
            emit SwapExemptUpdated(a, exempt);
        }
    }

    /// @notice Fallback only when pool empty. With live reserves, trades use USDT÷RACE auto (no admin set needed).
    function setPriceUsdtPerRace(uint256 priceUsdtPerRace_) external onlyMultisig {
        require(priceUsdtPerRace_ > 0, "RaceInternalSwap: zero price");
        priceUsdtPerRace = priceUsdtPerRace_;
        emit PriceUpdated(priceUsdtPerRace_);
    }

    function setSwapFeeBps(uint256 swapFeeBps_) external onlyMultisig {
        require(swapFeeBps_ == SELL_FEE_BPS, "RaceInternalSwap: fee locked");
        swapFeeBps = SELL_FEE_BPS;
        emit SwapFeeBpsUpdated(swapFeeBps);
    }

    function setFeeRecipient(address feeRecipient_) external onlyMultisig {
        require(feeRecipient_ != address(this), "RaceInternalSwap: fee to self");
        feeRecipient = feeRecipient_;
        emit FeeRecipientUpdated(feeRecipient_);
    }

    
    function rescueStuck(address token, address to, uint256 amount) external onlyAdmin nonReentrant {
        require(token != address(0), "RaceInternalSwap: zero token");
        require(to != address(0), "RaceInternalSwap: zero to");
        require(amount > 0, "RaceInternalSwap: zero amount");

        uint256 bal = IERC20(token).balanceOf(address(this));
        uint256 stuck;
        if (token == raceToken) {
            stuck = bal > reserveRace ? bal - reserveRace : 0;
        } else if (token == usdtToken) {
            stuck = bal > reserveUsdt ? bal - reserveUsdt : 0;
        } else {
            stuck = bal;
        }
        require(amount <= stuck, "RaceInternalSwap: not stuck");

        IERC20(token).safeTransfer(to, amount);
        emit StuckReleased(token, to, amount);
    }

    function rescueNative(address payable to, uint256 amount) external onlyAdmin nonReentrant {
        require(to != address(0), "RaceInternalSwap: zero to");
        require(amount > 0 && amount <= address(this).balance, "RaceInternalSwap: bad amount");
        (bool ok, ) = to.call{value: amount}("");
        require(ok, "RaceInternalSwap: native send");
        emit StuckReleased(address(0), to, amount);
    }

    function setAntiBotConfig(
        uint64 minTradeInterval_,
        uint64 tradeWindow_,
        uint32 maxTradesPerWindow_,
        uint32 maxTradesPerBlock_
    ) external onlyMultisig {
        require(tradeWindow_ >= 1 minutes && tradeWindow_ <= 7 days, "RaceInternalSwap: bad window");
        require(maxTradesPerWindow_ >= 1 && maxTradesPerWindow_ <= 1000, "RaceInternalSwap: bad max");
        require(maxTradesPerBlock_ >= 1 && maxTradesPerBlock_ <= 10, "RaceInternalSwap: bad block max");
        minTradeInterval = minTradeInterval_;
        tradeWindow = tradeWindow_;
        maxTradesPerWindow = maxTradesPerWindow_;
        maxTradesPerBlock = maxTradesPerBlock_;
        emit AntiBotConfigUpdated(minTradeInterval_, tradeWindow_, maxTradesPerWindow_, maxTradesPerBlock_);
    }

    
    function syncReservesFromBalances() external onlyMultisig {
        reserveRace = IERC20(raceToken).balanceOf(address(this));
        reserveUsdt = IERC20(usdtToken).balanceOf(address(this));
        emit LiquiditySynced(reserveRace, reserveUsdt);
    }

    function _requireSwapAllowed(address account) internal view {
        require(isSystemUser[account], "RaceInternalSwap: not system user");
        require(!isBlocked[account], "RaceInternalSwap: blocked");
        require(!isAutoLocked[account], "RaceInternalSwap: auto-locked");
        require(!isTemporarilyRestricted(account), "RaceInternalSwap: temp restricted");
    }

    function _requireTradingOpen(address user, bool requireSystemUser) internal view {
        require(!circuitBroken, "RaceInternalSwap: circuit");
        require(!paused, "RaceInternalSwap: paused");
        if (requireSystemUser) {
            _requireSwapAllowed(user);
        } else {
            require(!isBlocked[user] && !isAutoLocked[user], "RaceInternalSwap: blocked");
            require(!isTemporarilyRestricted(user), "RaceInternalSwap: temp restricted");
        }
    }

    
    function _lockAndRejectBot(address account) internal returns (bool rejected) {
        if (!antiBotEnabled || isSwapExempt[account]) {
            return false;
        }
        if (isTemporarilyRestricted(account)) {
            return true;
        }

        TradeGuard storage g = tradeGuards[account];
        uint64 ts = uint64(block.timestamp);
        uint64 blk = uint64(block.number);

        if (g.lastTradeBlock == blk && g.tradesInBlock >= maxTradesPerBlock) {
            return true;
        }
        if (g.lastTradeAt != 0 && ts < g.lastTradeAt + minTradeInterval) {
            return true;
        }
        if (g.windowStart != 0 && ts <= g.windowStart + tradeWindow && g.tradesInWindow >= maxTradesPerWindow) {
            return true;
        }

        if (g.lastTradeBlock == blk) {
            unchecked {
                g.tradesInBlock += 1;
            }
        } else {
            g.lastTradeBlock = blk;
            g.tradesInBlock = 1;
        }

        if (g.windowStart == 0 || ts > g.windowStart + tradeWindow) {
            g.windowStart = ts;
            g.tradesInWindow = 1;
        } else {
            unchecked {
                g.tradesInWindow += 1;
            }
        }
        g.lastTradeAt = ts;

        if (minTradeInterval > 0) {
            _setTempRestrictUntil(account, ts + minTradeInterval, "cooldown");
        }
        if (maxTradesPerWindow != 0 && g.tradesInWindow >= maxTradesPerWindow) {
            _tempRestrict(account, "window-limit");
        }
        return false;
    }

    function _setTempRestrictUntil(address account, uint64 until, string memory reason) internal {
        uint64 maxUntil = uint64(block.timestamp) + MAX_TEMP_RESTRICT_SECONDS;
        if (until > maxUntil) {
            until = maxUntil;
        }
        if (until > tradeRestrictUntil[account]) {
            tradeRestrictUntil[account] = until;
            emit TempRestricted(account, until, reason);
        }
    }

    function _tempRestrict(address account, string memory reason) internal {
        uint64 duration = defaultTempRestrictSeconds;
        if (duration == 0 || duration > MAX_TEMP_RESTRICT_SECONDS) {
            duration = MAX_TEMP_RESTRICT_SECONDS;
        }
        _setTempRestrictUntil(account, uint64(block.timestamp) + duration, reason);
        _noteCircuitTrip();
    }

    function _noteCircuitTrip() internal {
        uint64 ts = uint64(block.timestamp);
        if (circuitWindowStart == 0 || ts > circuitWindowStart + circuitWindow) {
            circuitWindowStart = ts;
            circuitTripsInWindow = 1;
        } else {
            unchecked {
                circuitTripsInWindow += 1;
            }
        }
        if (circuitTripsInWindow >= circuitMaxTrips) {
            circuitBroken = true;
            paused = true;
            emit CircuitBroken(circuitTripsInWindow, circuitWindowStart);
            emit Paused(true);
        }
    }

    function _payFee(uint256 feeUsdt) internal {
        if (feeUsdt == 0) {
            return;
        }
        if (feeRecipient == address(0)) {
            reserveUsdt += feeUsdt;
            return;
        }
        IERC20(usdtToken).safeTransfer(feeRecipient, feeUsdt);
    }

    function _withdrawToken(address token, address to, uint256 amount, string calldata purpose) internal {
        require(token == raceToken || token == usdtToken, "RaceInternalSwap: bad token");
        require(to != address(0), "RaceInternalSwap: zero to");
        require(amount > 0, "RaceInternalSwap: zero amount");
        require(bytes(purpose).length > 0, "RaceInternalSwap: empty purpose");

        if (token == raceToken) {
            require(amount <= reserveRace, "RaceInternalSwap: exceeds reserve");
            reserveRace -= amount;
        } else {
            require(amount <= reserveUsdt, "RaceInternalSwap: exceeds reserve");
            reserveUsdt -= amount;
        }

        IERC20(token).safeTransfer(to, amount);
        emit Withdrawn(token, to, amount, purpose);
        _syncPriceFromReserves();
    }

    function _pull(address token, address from, uint256 amount) internal returns (uint256 received) {
        uint256 beforeBal = IERC20(token).balanceOf(address(this));
        IERC20(token).safeTransferFrom(from, address(this), amount);
        uint256 afterBal = IERC20(token).balanceOf(address(this));
        received = afterBal - beforeBal;
        require(received > 0, "RaceInternalSwap: zero pulled");
    }

    receive() external payable {}
}

// SPDX-License-Identifier: MIT
pragma solidity ^0.8.22;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";
import {ECDSA} from "@openzeppelin/contracts/utils/cryptography/ECDSA.sol";
import {ReentrancyGuard} from "@openzeppelin/contracts/utils/ReentrancyGuard.sol";

import {IPancakeFactory, IPancakePair, IPancakeRouter02} from "./interfaces/IPancakeRouter.sol";

interface IRaceTradingMode {
    function MODE_NORMAL() external view returns (uint8);

    function MODE_EMERGENCY() external view returns (uint8);

    function MODE_FULL_PAUSE() external view returns (uint8);

    function tradingMode() external view returns (uint8);

    function officialPair() external view returns (address);

    function setTradingMode(uint8 mode) external;

    function attributeSell(address seller, uint256 amount) external;

    function takeSellBurn(uint256 sellAmount) external returns (uint256 burned);

    function sellBurnPreview(uint256 sellAmount) external view returns (uint256);

    function isSellBurnMarket(address market) external view returns (bool);

    function pause() external;
}

interface IRaceInternalSwapVault {
    function swapBuyFor(address user, uint256 usdtIn, uint256 minRaceOut) external returns (uint256 raceOut);

    function swapBuyPrepaidFor(address user, uint256 usdtCredited, uint256 minRaceOut)
        external
        returns (uint256 raceOut);

    function swapBuyPrepaidQuotedFor(
        address user,
        uint256 usdtCredited,
        uint256 quoteUsdt,
        uint256 minRaceOut
    ) external returns (uint256 raceOut);

    function swapSellFor(address user, uint256 raceIn, uint256 minUsdtOut) external returns (uint256 usdtOut);

    function quoteBuyRaceOut(uint256 usdtIn) external view returns (uint256 raceOut, uint256 feeUsdt);

    function quoteSellUsdtOut(uint256 raceIn) external view returns (uint256 usdtOut, uint256 feeUsdt);

    function pause() external;

    function unpause() external;

    function paused() external view returns (bool);
}

/// @title RaceSwapController — Internal + Pancake entry (Pancake off by default).
contract RaceSwapController is ReentrancyGuard {
    using SafeERC20 for IERC20;
    using ECDSA for bytes32;

    uint256 public constant BPS = 10_000;
    uint256 public constant BUY_FEE_BPS = 0;
    uint256 public constant SELL_FEE_BPS = 200;
    uint256 public constant MAX_PANCAKE_SELL_FEE_BPS = 1_000;

    uint8 public constant CATEGORY_COUNT = 5;
    uint8 public constant CAT_LIQUIDITY = 0;
    uint8 public constant CAT_TREASURY = 1;
    uint8 public constant CAT_TRADING = 2; // BTC, Crypto & Forex
    uint8 public constant CAT_EXPENSE = 3; // Personal expenses
    uint8 public constant CAT_VALIDATOR = 4;

    /// @notice Locked BUY USDT split (bps). Multisig may set wallets / enable only — not change %.
    uint16 public constant BPS_LIQUIDITY = 5500; // 55%
    uint16 public constant BPS_TREASURY = 2000; // 20%
    uint16 public constant BPS_TRADING = 1000; // 10% BTC/Crypto/Forex
    uint16 public constant BPS_EXPENSE = 1000; // 10% Personal
    uint16 public constant BPS_VALIDATOR = 500; // 5%

    bytes32 public constant EIP712_DOMAIN_TYPEHASH =
        keccak256("EIP712Domain(string name,string version,uint256 chainId,address verifyingContract)");
    bytes32 public constant SWAP_AUTH_TYPEHASH =
        keccak256(
            "SwapAuthorization(address user,uint8 route,uint8 side,uint256 amount,uint256 minOut,uint256 nonce,uint256 deadline,uint256 authEpoch)"
        );

    uint8 public constant ROUTE_INTERNAL = 1;
    uint8 public constant ROUTE_PANCAKE = 2;
    uint8 public constant SIDE_BUY = 1;
    uint8 public constant SIDE_SELL = 2;

    address public immutable multisig;
    IRaceTradingMode public immutable race;
    IERC20 public immutable usdt;
    IRaceInternalSwapVault public immutable internalSwap;
    IPancakeRouter02 public router;

    address public feeRecipient;
    address public officialPair;
    address public authSigner;
    uint256 public authEpoch;
    bool public pancakeEnabled = false;
    uint256 public pancakeSellFeeBps = SELL_FEE_BPS;

    bool public distributionEnabled;
    uint16[5] private _distributionBps;
    address[5] private _distributionWallets;

    mapping(address => uint256) public authNonces;

    bytes32 private immutable _domainSeparator;
    uint256 private immutable _cachedChainId;

    event BoughtInternal(address indexed user, uint256 usdtIn, uint256 raceOut);
    event SoldInternal(address indexed user, uint256 raceIn, uint256 usdtNet, uint256 feeUsdt);
    event BoughtPancake(address indexed user, uint256 usdtIn, uint256 raceOut);
    event SoldPancake(address indexed user, uint256 raceIn, uint256 usdtGross, uint256 feeUsdt, uint256 usdtNet);
    event FeePaid(address indexed user, address indexed recipient, uint256 usdtAmount);
    event FeeRecipientUpdated(address indexed recipient);
    event AuthSignerUpdated(address indexed signer, uint256 indexed authEpoch);
    event RouterUpdated(address indexed router);
    event OfficialPairUpdated(address indexed pair);
    event PancakeEnabledUpdated(bool enabled);
    event PancakeSellFeeBpsUpdated(uint256 pancakeSellFeeBps);
    event EmergencyProtected(uint8 tokenMode);
    event RecoveredNormal(uint8 tokenMode);
    event FullPaused();
    event AuthConsumed(address indexed user, uint256 nonce);
    event DistributionConfigUpdated(uint16[5] bps, address[5] wallets);
    event DistributionWalletUpdated(uint8 indexed category, address indexed wallet);
    event DistributionEnabledUpdated(bool enabled);
    event BuyUsdtDistributed(
        address indexed user,
        uint8 indexed route,
        uint256 grossUsdt,
        uint256 netSwapUsdt,
        uint256[5] amounts
    );
    event BuyCategoryPaid(
        address indexed user, uint8 indexed category, address indexed wallet, uint256 amount, uint16 bps
    );

    modifier onlyMultisig() {
        require(msg.sender == multisig, "RSC: not multisig");
        _;
    }

    constructor(
        address multisig_,
        address race_,
        address usdt_,
        address internalSwap_,
        address router_,
        address feeRecipient_,
        address authSigner_
    ) {
        require(multisig_ != address(0) && multisig_.code.length > 0, "RSC: multisig");
        require(race_ != address(0) && usdt_ != address(0) && internalSwap_ != address(0), "RSC: zero");
        require(race_.code.length > 0 && usdt_.code.length > 0 && internalSwap_.code.length > 0, "RSC: contract");
        require(router_ != address(0) && router_.code.length > 0, "RSC: router");
        require(feeRecipient_ != address(0) && feeRecipient_ != address(this), "RSC: fee");
        require(authSigner_ != address(0), "RSC: signer");
        require(race_ != usdt_, "RSC: token");

        multisig = multisig_;
        race = IRaceTradingMode(race_);
        usdt = IERC20(usdt_);
        internalSwap = IRaceInternalSwapVault(internalSwap_);
        router = IPancakeRouter02(router_);
        feeRecipient = feeRecipient_;
        authSigner = authSigner_;
        _cachedChainId = block.chainid;
        _domainSeparator = _buildDomainSeparator();
    }

    function DOMAIN_SEPARATOR() public view returns (bytes32) {
        return block.chainid == _cachedChainId ? _domainSeparator : _buildDomainSeparator();
    }

    function sellFeePreview(uint256 usdtGross) external view returns (uint256 feeUsdt, uint256 usdtNet) {
        uint256 feeBps = pancakeSellFeeBps;
        feeUsdt = (usdtGross * feeBps) / BPS;
        usdtNet = usdtGross - feeUsdt;
    }

    function quoteInternalBuy(uint256 usdtIn) external view returns (uint256 raceOut, uint256 feeUsdt) {
        // User always gets RACE for full USDT; 55/45 only splits USDT destinations.
        return internalSwap.quoteBuyRaceOut(usdtIn);
    }

    function quoteInternalSell(uint256 raceIn) external view returns (uint256 usdtOut, uint256 feeUsdt) {
        uint256 net = raceIn;
        if (race.isSellBurnMarket(address(internalSwap))) {
            uint256 burned = race.sellBurnPreview(raceIn);
            if (burned >= raceIn) {
                return (0, 0);
            }
            net = raceIn - burned;
        }
        return internalSwap.quoteSellUsdtOut(net);
    }

    function previewBuyDistribution(uint256 grossUsdt)
        external
        view
        returns (uint256 netSwapUsdt, uint256[5] memory amounts)
    {
        if (!distributionEnabled) {
            amounts[CAT_LIQUIDITY] = grossUsdt;
            return (grossUsdt, amounts);
        }
        amounts = _splitPreview(grossUsdt);
        return (amounts[CAT_LIQUIDITY], amounts);
    }

    function getDistributionConfig()
        external
        view
        returns (bool enabled, uint16[5] memory bps, address[5] memory wallets)
    {
        return (distributionEnabled, _distributionBps, _distributionWallets);
    }

    function getDistributionWallets() external view returns (address[5] memory) {
        return _distributionWallets;
    }

    function pause() external onlyMultisig {
        race.setTradingMode(race.MODE_EMERGENCY());
        pancakeEnabled = false;
        emit PancakeEnabledUpdated(false);
        emit EmergencyProtected(race.tradingMode());
    }

    function unpause() external onlyMultisig {
        race.setTradingMode(race.MODE_NORMAL());
        emit RecoveredNormal(race.tradingMode());
    }

    function fullPause() external onlyMultisig {
        race.setTradingMode(race.MODE_FULL_PAUSE());
        if (!internalSwap.paused()) {
            internalSwap.pause();
        }
        pancakeEnabled = false;
        emit PancakeEnabledUpdated(false);
        emit FullPaused();
    }

    function setFeeRecipient(address recipient) external onlyMultisig {
        require(recipient != address(0) && recipient != address(this), "RSC: fee");
        feeRecipient = recipient;
        emit FeeRecipientUpdated(recipient);
    }

    function setPancakeSellFeeBps(uint256 feeBps_) external onlyMultisig {
        require(feeBps_ <= MAX_PANCAKE_SELL_FEE_BPS, "RSC: fee cap");
        pancakeSellFeeBps = feeBps_;
        emit PancakeSellFeeBpsUpdated(feeBps_);
    }

    function setAuthSigner(address signer) external onlyMultisig {
        require(signer != address(0), "RSC: signer");
        authSigner = signer;
        unchecked {
            ++authEpoch;
        }
        emit AuthSignerUpdated(signer, authEpoch);
    }

    function setRouter(address router_) external onlyMultisig {
        require(router_ != address(0) && router_.code.length > 0, "RSC: router");
        router = IPancakeRouter02(router_);
        officialPair = address(0);
        emit RouterUpdated(router_);
    }

    function setOfficialPair(address pair) external onlyMultisig {
        require(pair != address(0) && pair.code.length > 0, "RSC: pair");
        address factory = router.factory();
        require(factory != address(0) && factory.code.length > 0, "RSC: factory");
        require(IPancakeFactory(factory).getPair(address(race), address(usdt)) == pair, "RSC: unofficial pair");
        address token0 = IPancakePair(pair).token0();
        address token1 = IPancakePair(pair).token1();
        bool tokensMatch = (token0 == address(race) && token1 == address(usdt))
            || (token0 == address(usdt) && token1 == address(race));
        require(tokensMatch, "RSC: pair tokens");
        require(race.officialPair() == pair, "RSC: token pair");
        officialPair = pair;
        emit OfficialPairUpdated(pair);
    }

    function setPancakeEnabled(bool enabled) external onlyMultisig {
        if (enabled) {
            require(officialPair != address(0), "RSC: pair not set");
            require(feeRecipient != address(0), "RSC: fee");
        }
        pancakeEnabled = enabled;
        emit PancakeEnabledUpdated(enabled);
    }

    
    function setDistributionConfig(uint16[5] calldata bps, address[5] calldata wallets) external onlyMultisig {
        _validateDistributionConfig(bps, wallets);
        _distributionBps = bps;
        _distributionWallets = wallets;
        emit DistributionConfigUpdated(bps, wallets);
    }

    function setDistributionWallet(uint8 category, address wallet) external onlyMultisig {
        require(category > CAT_LIQUIDITY && category < CATEGORY_COUNT, "RSC: bad category");
        require(wallet != address(0) && wallet != address(this), "RSC: wallet");
        require(wallet != address(usdt) && wallet != address(race), "RSC: wallet token");
        for (uint8 i = CAT_TREASURY; i < CATEGORY_COUNT; i++) {
            if (i == category) continue;
            require(_distributionWallets[i] != wallet, "RSC: duplicate wallet");
        }
        _distributionWallets[category] = wallet;
        emit DistributionWalletUpdated(category, wallet);
    }

    
    function setDistributionEnabled(bool enabled) external onlyMultisig {
        if (enabled) {
            _validateDistributionConfig(_distributionBps, _distributionWallets);
            require(_distributionBps[CAT_LIQUIDITY] > 0, "RSC: zero liquidity bps");
        }
        distributionEnabled = enabled;
        emit DistributionEnabledUpdated(enabled);
    }

    function buyInternal(
        uint256 usdtAmount,
        uint256 minRaceOut,
        uint256 deadline,
        uint256 authNonce,
        bytes calldata signature
    ) external nonReentrant returns (uint256 raceOut) {
        require(usdtAmount > 0 && minRaceOut > 0, "RSC: amount");
        require(deadline >= block.timestamp, "RSC: deadline");
        _requireNotFullPause();
        _consumeAuthIfRequired(
            msg.sender, ROUTE_INTERNAL, SIDE_BUY, usdtAmount, minRaceOut, authNonce, deadline, signature
        );

        if (!distributionEnabled) {
            raceOut = internalSwap.swapBuyFor(msg.sender, usdtAmount, minRaceOut);
        } else {
            usdt.safeTransferFrom(msg.sender, address(this), usdtAmount);
            uint256 netSwapUsdt = _distributeBuyUsdt(msg.sender, ROUTE_INTERNAL, usdtAmount);
            require(netSwapUsdt > 0, "RSC: zero swap");
            usdt.safeTransfer(address(internalSwap), netSwapUsdt);
            // Credit only liquidity slice to reserves; quote/pay RACE on full gross USDT.
            raceOut = internalSwap.swapBuyPrepaidQuotedFor(
                msg.sender, netSwapUsdt, usdtAmount, minRaceOut
            );
        }

        require(raceOut >= minRaceOut && raceOut > 0, "RSC: internal buy");
        emit BoughtInternal(msg.sender, usdtAmount, raceOut);
    }

    function sellInternal(
        uint256 raceAmount,
        uint256 minUsdtOut,
        uint256 deadline,
        uint256 authNonce,
        bytes calldata signature
    ) external nonReentrant returns (uint256 usdtOut) {
        require(raceAmount > 0 && minUsdtOut > 0, "RSC: amount");
        require(deadline >= block.timestamp, "RSC: deadline");
        _requireNotFullPause();
        _consumeAuthIfRequired(
            msg.sender, ROUTE_INTERNAL, SIDE_SELL, raceAmount, minUsdtOut, authNonce, deadline, signature
        );
        uint256 raceForQuote = raceAmount;
        if (race.isSellBurnMarket(address(internalSwap))) {
            uint256 burned = race.sellBurnPreview(raceAmount);
            require(burned < raceAmount, "RSC: all burned");
            raceForQuote = raceAmount - burned;
        }
        (, uint256 feeUsdt) = internalSwap.quoteSellUsdtOut(raceForQuote);
        usdtOut = internalSwap.swapSellFor(msg.sender, raceAmount, minUsdtOut);
        require(usdtOut >= minUsdtOut && usdtOut > 0, "RSC: internal sell");
        emit SoldInternal(msg.sender, raceForQuote, usdtOut, feeUsdt);
    }

    function buyPancake(uint256 usdtAmount, uint256 minRaceOut, uint256 deadline) external nonReentrant {
        _requirePancakeOpen();
        require(usdtAmount > 0 && minRaceOut > 0, "RSC: amount");
        require(deadline >= block.timestamp, "RSC: deadline");

        usdt.safeTransferFrom(msg.sender, address(this), usdtAmount);
        uint256 swapUsdt = usdtAmount;
        if (distributionEnabled) {
            swapUsdt = _distributeBuyUsdt(msg.sender, ROUTE_PANCAKE, usdtAmount);
            require(swapUsdt > 0, "RSC: zero swap");
        }
        usdt.forceApprove(address(router), swapUsdt);

        uint256[] memory amounts = router.swapExactTokensForTokens(
            swapUsdt, minRaceOut, _path(address(usdt), address(race)), msg.sender, deadline
        );
        uint256 raceOut = amounts[amounts.length - 1];
        require(raceOut >= minRaceOut, "RSC: slippage");
        emit BoughtPancake(msg.sender, usdtAmount, raceOut);
    }

    function sellPancake(uint256 raceAmount, uint256 minUsdtNet, uint256 deadline) external nonReentrant {
        _requirePancakeOpen();
        require(raceAmount > 0 && minUsdtNet > 0, "RSC: amount");
        require(deadline >= block.timestamp, "RSC: deadline");

        IERC20 raceToken = IERC20(address(race));
        raceToken.safeTransferFrom(msg.sender, address(this), raceAmount);
        // No-op until Multisig setSellBurnMarket(controller). Burns RACE before pair swap.
        uint256 burned = race.takeSellBurn(raceAmount);
        uint256 received = raceAmount - burned;
        require(received > 0, "RSC: all burned");

        race.attributeSell(msg.sender, received);
        raceToken.forceApprove(address(router), received);

        uint256 feeBps = pancakeSellFeeBps;
        require(feeBps < BPS, "RSC: fee bps");
        uint256 minUsdtGross = feeBps == 0
            ? minUsdtNet
            : (minUsdtNet * BPS + (BPS - feeBps) - 1) / (BPS - feeBps);
        uint256[] memory amounts = router.swapExactTokensForTokens(
            received, minUsdtGross, _path(address(race), address(usdt)), address(this), deadline
        );
        uint256 usdtGross = amounts[amounts.length - 1];
        require(usdtGross > 0, "RSC: no usdt");

        uint256 feeUsdt = (usdtGross * feeBps) / BPS;
        uint256 usdtNet = usdtGross - feeUsdt;
        require(usdtNet >= minUsdtNet, "RSC: slippage");

        if (feeUsdt > 0) {
            usdt.safeTransfer(feeRecipient, feeUsdt);
            emit FeePaid(msg.sender, feeRecipient, feeUsdt);
        }
        usdt.safeTransfer(msg.sender, usdtNet);
        emit SoldPancake(msg.sender, received, usdtGross, feeUsdt, usdtNet);
    }

    function rescueToken(address token, address to, uint256 amount) external onlyMultisig nonReentrant {
        require(token != address(0) && to == multisig && amount > 0, "RSC: rescue");
        IERC20(token).safeTransfer(to, amount);
    }

    function _requireNotFullPause() internal view {
        require(race.tradingMode() != race.MODE_FULL_PAUSE(), "RSC: full pause");
    }

    function _requirePancakeOpen() internal view {
        require(pancakeEnabled, "RSC: pancake off");
        require(officialPair != address(0), "RSC: pair not set");
        require(race.tradingMode() == race.MODE_NORMAL(), "RSC: mode");
    }

    function _consumeAuthIfRequired(
        address user,
        uint8 route,
        uint8 side,
        uint256 amount,
        uint256 minOut,
        uint256 authNonce,
        uint256 deadline,
        bytes calldata signature
    ) internal {
        uint8 mode = race.tradingMode();
        require(mode != race.MODE_FULL_PAUSE(), "RSC: full pause");
        require(signature.length == 65, "RSC: auth required");
        require(authNonce == authNonces[user], "RSC: nonce");
        require(deadline >= block.timestamp, "RSC: auth expired");

        uint256 epoch = authEpoch;
        bytes32 structHash = keccak256(
            abi.encode(SWAP_AUTH_TYPEHASH, user, route, side, amount, minOut, authNonce, deadline, epoch)
        );
        bytes32 digest = keccak256(abi.encodePacked("\x19\x01", DOMAIN_SEPARATOR(), structHash));
        address recovered = ECDSA.recover(digest, signature);
        require(recovered != address(0) && recovered == authSigner, "RSC: bad auth");
        require(authEpoch == epoch, "RSC: auth epoch");
        unchecked {
            authNonces[user] = authNonce + 1;
        }
        emit AuthConsumed(user, authNonce);
    }

    function _path(address tokenIn, address tokenOut) internal pure returns (address[] memory path) {
        path = new address[](2);
        path[0] = tokenIn;
        path[1] = tokenOut;
    }

    function _buildDomainSeparator() private view returns (bytes32) {
        return keccak256(
            abi.encode(
                EIP712_DOMAIN_TYPEHASH,
                keccak256(bytes("RaceSwapController")),
                keccak256(bytes("1")),
                block.chainid,
                address(this)
            )
        );
    }

    function _validateDistributionConfig(uint16[5] memory bps, address[5] memory wallets) internal view {
        require(wallets[CAT_LIQUIDITY] == address(0), "RSC: liquidity wallet locked");
        // Fixed cycle only — any other ratio reverts.
        require(
            bps[CAT_LIQUIDITY] == BPS_LIQUIDITY && bps[CAT_TREASURY] == BPS_TREASURY
                && bps[CAT_TRADING] == BPS_TRADING && bps[CAT_EXPENSE] == BPS_EXPENSE
                && bps[CAT_VALIDATOR] == BPS_VALIDATOR,
            "RSC: locked ratio"
        );
        uint256 sumBps;
        for (uint8 i = 0; i < CATEGORY_COUNT; i++) {
            sumBps += bps[i];
            if (i == CAT_LIQUIDITY) {
                continue;
            }
            address w = wallets[i];
            require(w != address(0) && w != address(this), "RSC: wallet");
            require(w != address(usdt) && w != address(race), "RSC: wallet token");
            for (uint8 j = CAT_TREASURY; j < i; j++) {
                require(wallets[j] != w, "RSC: duplicate wallet");
            }
        }
        require(sumBps == BPS, "RSC: bps sum");
    }

    function _splitPreview(uint256 grossUsdt) internal view returns (uint256[5] memory amounts) {
        require(grossUsdt > 0, "RSC: amount");
        uint256 allocated;
        uint8 lastPositive = CATEGORY_COUNT;
        for (uint8 i = 0; i < CATEGORY_COUNT; i++) {
            uint16 b = _distributionBps[i];
            if (b == 0) {
                continue;
            }
            lastPositive = i;
            uint256 part = (grossUsdt * b) / BPS;
            amounts[i] = part;
            allocated += part;
        }
        require(lastPositive < CATEGORY_COUNT, "RSC: empty bps");
        uint256 remainder = grossUsdt - allocated;
        if (remainder > 0) {
            amounts[lastPositive] += remainder;
        }
    }

    
    function _distributeBuyUsdt(address user, uint8 route, uint256 grossUsdt) internal returns (uint256 netSwapUsdt) {
        uint256[5] memory amounts = _splitPreview(grossUsdt);
        netSwapUsdt = amounts[CAT_LIQUIDITY];

        for (uint8 i = CAT_TREASURY; i < CATEGORY_COUNT; i++) {
            uint256 amt = amounts[i];
            if (amt == 0) {
                continue;
            }
            address wallet = _distributionWallets[i];
            usdt.safeTransfer(wallet, amt);
            emit BuyCategoryPaid(user, i, wallet, amt, _distributionBps[i]);
        }

        emit BuyUsdtDistributed(user, route, grossUsdt, netSwapUsdt, amounts);
    }
}

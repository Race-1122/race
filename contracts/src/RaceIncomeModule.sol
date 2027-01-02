// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";
import {ReentrancyGuard} from "@openzeppelin/contracts/utils/ReentrancyGuard.sol";

interface IRaceCoinIncome {
    function incomeMint(address to, uint256 amount, uint8 kind, bytes32 recordId) external;

    function remainingIncome() external view returns (uint256);

    function INCOME_STAKING() external view returns (uint8);

    function INCOME_KIND_MAX() external view returns (uint8);

    function paused() external view returns (bool);

    function getBlackListStatus(address account) external view returns (bool);

    function incomeModule() external view returns (address);
}

/**
 * @title RaceIncomeModule
 * @notice **Production member income path — RACE only (no USDT payout).**
 * @dev Flow:
 *        1) Multisig authorizes `poster`
 *        2) Poster `creditIncome` / `creditStakeUnlockRelease` / `batchCreditIncome` → virtual claimable
 *        3) User `withdraw(amount, kind)` → RaceCoin.incomeMint → real RACE in wallet
 *      Unlock path: lock time done → on-chain + internal component → claimable → later withdraw mint.
 *      Caps: RaceCoin INCOME_ALLOCATION (~118.4M) and MAX_SUPPLY 150M.
 *      Multisig-only ops: poster admin, pause, accounting reduce (unclaimed only), stuck-token rescue.
 *      No single-EOA mint / seize-of-withdrawn-RACE path. RaceIncomeVault is NOT this product path.
 */
contract RaceIncomeModule is ReentrancyGuard {
    using SafeERC20 for IERC20;

    uint8 public constant KIND_STAKING = 1;
    uint8 public constant KIND_REFERRAL = 2;
    uint8 public constant KIND_ROI = 3;
    uint8 public constant KIND_LEADERSHIP = 4;
    uint8 public constant KIND_ROYALTY = 5;
    uint8 public constant KIND_TEAM_REWARDS = 6; // matches RaceCoin.INCOME_TEAM_REWARDS
    uint8 public constant KIND_OTHER = 6; // alias kept for older callers

    address public immutable multisig;
    IRaceCoinIncome public immutable raceToken;

    bool public paused;

    mapping(address => bool) public isPoster;
    mapping(address => uint256) public claimable;
    mapping(address => uint256) public credited;
    mapping(address => uint256) public withdrawn;
    mapping(address => uint256) public withdrawalNonce;
    mapping(bytes32 => bool) public incomeEventUsed;
    mapping(bytes32 => bool) public withdrawalUsed;

    uint256 public totalCredited;
    uint256 public totalWithdrawn;
    /// @notice Multisig accounting corrections (unclaimed only); never mints or seizes wallet RACE.
    uint256 public totalReduced;

    event PosterUpdated(address indexed poster, bool allowed);
    event Paused(bool paused);
    event IncomeCredited(
        address indexed user,
        uint8 indexed kind,
        uint256 amount,
        bytes32 indexed eventId,
        uint256 timestamp
    );
    event IncomeWithdrawn(
        address indexed user,
        uint256 amount,
        uint8 indexed kind,
        bytes32 indexed withdrawalId,
        uint256 nonce,
        uint256 timestamp
    );
    /// @notice Lock/stake time complete → released RACE credited (not minted until user withdraw).
    event StakeUnlockReleased(
        address indexed user,
        bytes32 indexed stakeId,
        uint256 indexed releaseIndex,
        uint256 onChainAmount,
        uint256 internalComponentAmount,
        uint256 totalAmount,
        bytes32 eventId,
        uint256 timestamp
    );
    /// @notice Multisig reduces unclaimed claimable only (poster error / dispute). No token transfer.
    event ClaimableReduced(
        address indexed user, uint256 amount, bytes32 indexed reasonId, address indexed actor, uint256 timestamp
    );
    event TokensRescued(address indexed token, address indexed to, uint256 amount);

    modifier onlyMultisig() {
        require(msg.sender == multisig, "IncomeModule: not multisig");
        _;
    }

    modifier whenNotPaused() {
        require(!paused && !raceToken.paused(), "IncomeModule: paused");
        _;
    }

    constructor(address multisig_, address raceToken_) {
        require(multisig_ != address(0) && multisig_.code.length > 0, "IncomeModule: multisig");
        require(raceToken_ != address(0) && raceToken_.code.length > 0, "IncomeModule: token");
        multisig = multisig_;
        raceToken = IRaceCoinIncome(raceToken_);
        require(raceToken.INCOME_STAKING() == KIND_STAKING, "IncomeModule: kinds");
        require(raceToken.INCOME_KIND_MAX() == KIND_TEAM_REWARDS, "IncomeModule: kinds");
    }

    function availableBalance(address user) external view returns (uint256) {
        return claimable[user];
    }

    /// @notice True when RaceCoin.incomeModule points at this contract (withdraw mint will work).
    function isWired() public view returns (bool) {
        return raceToken.incomeModule() == address(this);
    }

    function isCreditUsed(address user, uint8 kind, bytes32 eventId) external view returns (bool) {
        return incomeEventUsed[creditKey(user, kind, eventId)];
    }

    function unlockTrancheKey(address user, bytes32 stakeId, uint256 releaseIndex) public pure returns (bytes32) {
        return keccak256(abi.encodePacked(user, stakeId, releaseIndex));
    }

    function isUnlockUsed(address user, bytes32 stakeId, uint256 releaseIndex) external view returns (bool) {
        return incomeEventUsed[unlockTrancheKey(user, stakeId, releaseIndex)];
    }

    /// @notice Ops/UI: claimable + caps (all RACE units, 18 decimals).
    function getIncomeStatus(address user)
        external
        view
        returns (
            uint256 userClaimable,
            uint256 userCredited,
            uint256 userWithdrawn,
            uint256 moduleTotalCredited,
            uint256 moduleTotalWithdrawn,
            uint256 tokenRemainingIncome,
            bool isPaused,
            bool wired
        )
    {
        return (
            claimable[user],
            credited[user],
            withdrawn[user],
            totalCredited,
            totalWithdrawn,
            raceToken.remainingIncome(),
            paused || raceToken.paused(),
            isWired()
        );
    }

    function isValidKind(uint8 kind) public pure returns (bool) {
        return kind >= KIND_STAKING && kind <= KIND_TEAM_REWARDS;
    }

    function creditKey(address user, uint8 kind, bytes32 eventId) public pure returns (bytes32) {
        return keccak256(abi.encodePacked(user, kind, eventId));
    }

    function withdrawalKey(address user, uint256 nonce) public view returns (bytes32) {
        return keccak256(abi.encodePacked(address(this), user, nonce));
    }

    function setPoster(address poster, bool allowed) external onlyMultisig {
        require(poster != address(0), "IncomeModule: poster");
        isPoster[poster] = allowed;
        emit PosterUpdated(poster, allowed);
    }

    /// @notice Multisig batch poster rotation / failover.
    function setPosters(address[] calldata posters, bool allowed) external onlyMultisig {
        uint256 len = posters.length;
        require(len > 0, "IncomeModule: empty");
        for (uint256 i = 0; i < len;) {
            address poster = posters[i];
            require(poster != address(0), "IncomeModule: poster");
            isPoster[poster] = allowed;
            emit PosterUpdated(poster, allowed);
            unchecked {
                ++i;
            }
        }
    }

    function setPaused(bool paused_) external onlyMultisig {
        paused = paused_;
        emit Paused(paused_);
    }

    /**
     * @notice Multisig accounting correction: reduce unclaimed claimable only.
     * @dev Does NOT mint, transfer, or seize already-withdrawn wallet RACE. No backdoor payout.
     */
    function reduceClaimable(address user, uint256 amount, bytes32 reasonId) external onlyMultisig nonReentrant {
        require(user != address(0), "IncomeModule: user");
        require(amount > 0, "IncomeModule: amount");
        require(reasonId != bytes32(0), "IncomeModule: reason");
        require(amount <= claimable[user], "IncomeModule: balance");
        bytes32 key = keccak256(abi.encodePacked("reduce", user, reasonId));
        require(!incomeEventUsed[key], "IncomeModule: duplicate reduce");

        incomeEventUsed[key] = true;
        claimable[user] -= amount;
        // Keep credited history; track reductions separately for audit.
        totalReduced += amount;
        // Free income-cap headroom for future legitimate credits (credited was never minted).
        if (totalCredited >= amount) {
            totalCredited -= amount;
        }
        if (credited[user] >= amount) {
            credited[user] -= amount;
        }

        emit ClaimableReduced(user, amount, reasonId, msg.sender, block.timestamp);
    }

    /// @notice Multisig rescue of tokens accidentally sent to this module (claimable is virtual — not held here).
    function rescueERC20(address token, address to, uint256 amount) external onlyMultisig nonReentrant {
        require(token != address(0) && to != address(0), "IncomeModule: zero");
        require(amount > 0, "IncomeModule: amount");
        IERC20(token).safeTransfer(to, amount);
        emit TokensRescued(token, to, amount);
    }

    /// @notice Credit virtual RACE income. Does NOT mint. No USDT involved.
    function creditIncome(address user, uint8 kind, uint256 amount, bytes32 eventId)
        external
        nonReentrant
        whenNotPaused
    {
        _credit(user, kind, amount, eventId);
    }

    /**
     * @notice Poster batch credit (same-day / multi-user ops). All-or-nothing in one tx.
     * @dev Arrays must be equal length; each row follows the same rules as `creditIncome`.
     */
    function batchCreditIncome(
        address[] calldata users,
        uint8[] calldata kinds,
        uint256[] calldata amounts,
        bytes32[] calldata eventIds
    ) external nonReentrant whenNotPaused {
        uint256 len = users.length;
        require(len > 0, "IncomeModule: empty");
        require(kinds.length == len && amounts.length == len && eventIds.length == len, "IncomeModule: length");
        for (uint256 i = 0; i < len;) {
            _credit(users[i], kinds[i], amounts[i], eventIds[i]);
            unchecked {
                ++i;
            }
        }
    }

    /**
     * @notice Stake/lock time complete → release RACE into claimable (still virtual until withdraw).
     * @param onChainAmount RACE unlocked from on-chain locked/staked position (18 decimals).
     * @param internalComponentAmount RACE from internal component stake release (18 decimals).
     * @param stakeId Off-chain/on-chain stake reference (bytes32).
     * @param releaseIndex EMI / period index (0,1,2…) so each tranche is unique.
     * @param eventId Global unique id (backend); also keyed with stakeId+releaseIndex.
     * @dev Poster verifies unlock off-chain / indexer, then posts. User later `withdraw` → real RACE mint.
     *      Total credited = onChainAmount + internalComponentAmount (at least one > 0).
     */
    function creditStakeUnlockRelease(
        address user,
        uint256 onChainAmount,
        uint256 internalComponentAmount,
        bytes32 stakeId,
        uint256 releaseIndex,
        bytes32 eventId
    ) external nonReentrant whenNotPaused {
        require(stakeId != bytes32(0), "IncomeModule: stake");
        uint256 total = onChainAmount + internalComponentAmount;
        require(total > 0, "IncomeModule: amount");

        bytes32 trancheKey = unlockTrancheKey(user, stakeId, releaseIndex);
        require(!incomeEventUsed[trancheKey], "IncomeModule: duplicate unlock");
        incomeEventUsed[trancheKey] = true;

        _credit(user, KIND_STAKING, total, eventId);

        emit StakeUnlockReleased(
            user, stakeId, releaseIndex, onChainAmount, internalComponentAmount, total, eventId, block.timestamp
        );
    }

    function _credit(address user, uint8 kind, uint256 amount, bytes32 eventId) internal {
        require(isPoster[msg.sender], "IncomeModule: not poster");
        require(user != address(0), "IncomeModule: user");
        require(amount > 0, "IncomeModule: amount");
        require(isValidKind(kind), "IncomeModule: kind");
        require(eventId != bytes32(0), "IncomeModule: event");
        require(!raceToken.getBlackListStatus(user), "IncomeModule: blacklisted");
        bytes32 key = creditKey(user, kind, eventId);
        require(!incomeEventUsed[key], "IncomeModule: duplicate credit");
        require(totalCredited + amount <= raceToken.remainingIncome() + totalWithdrawn, "IncomeModule: income cap");

        incomeEventUsed[key] = true;
        claimable[user] += amount;
        credited[user] += amount;
        totalCredited += amount;
        emit IncomeCredited(user, kind, amount, eventId, block.timestamp);
    }

    /// @notice Claim RACE to wallet. Mint only here — asset is always RACE, never USDT.
    function withdraw(uint256 amount, uint8 kind) external nonReentrant whenNotPaused {
        _withdrawTo(msg.sender, amount, kind);
    }

    /**
     * @notice Poster settles income in one tx: credit + mint to user wallet (same UX as legacy minter).
     * @dev Same caps / blacklist / duplicate eventId rules as credit+withdraw. Poster cannot mint without eventId uniqueness.
     */
    function settleTo(address user, uint8 kind, uint256 amount, bytes32 eventId)
        external
        nonReentrant
        whenNotPaused
    {
        _credit(user, kind, amount, eventId);
        _withdrawTo(user, amount, kind);
    }

    function _withdrawTo(address user, uint256 amount, uint8 kind) internal {
        require(amount > 0, "IncomeModule: amount");
        require(amount <= claimable[user], "IncomeModule: balance");
        require(isValidKind(kind), "IncomeModule: kind");
        require(!raceToken.getBlackListStatus(user), "IncomeModule: blacklisted");
        require(isWired(), "IncomeModule: not wired");

        uint256 nonce = withdrawalNonce[user];
        bytes32 id = withdrawalKey(user, nonce);
        require(!withdrawalUsed[id], "IncomeModule: duplicate withdraw");

        withdrawalUsed[id] = true;
        withdrawalNonce[user] = nonce + 1;
        claimable[user] -= amount;
        withdrawn[user] += amount;
        totalWithdrawn += amount;

        raceToken.incomeMint(user, amount, kind, id);

        emit IncomeWithdrawn(user, amount, kind, id, nonce, block.timestamp);
    }
}

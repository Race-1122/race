<?php

namespace App\Http\Middleware;

use App\Support\BlockchainMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks Laravel routes that create off-chain stakes / platform ROI mutations
 * when blockchain is the only rewards engine.
 *
 * Keep OPEN (verified elsewhere):
 * - participation.verify_onchain / blockchain.sync_tx (index real chain stakes)
 * - withdrawals.store (fee + RACE mint after checks)
 * - deposits.verify_onchain (USDT transfer verifier)
 * - virtual_income.compound_to_stake (off-chain compound only)
 */
class RejectCentralizedRewardWrites
{
    /** @var list<string> */
    private const ROUTES = [
        'investments.store',
        'investments.unlock',
        'investments.compound',
        'income.claim',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (
            BlockchainMode::blockchainOnly()
            && $request->isMethod('POST')
            && in_array($request->route()?->getName(), self::ROUTES, true)
        ) {
            abort(403, __('Rewards are on-chain only. Use your wallet to interact with the smart contract.'));
        }

        // Always reject internal stake create even in hybrid if flag is off.
        if (
            $request->isMethod('POST')
            && $request->route()?->getName() === 'investments.store'
            && ! BlockchainMode::allowInternalStakeCreate()
        ) {
            abort(403, __('Staking is on-chain only. Connect your wallet and purchase via the smart contract.'));
        }

        return $next($request);
    }
}

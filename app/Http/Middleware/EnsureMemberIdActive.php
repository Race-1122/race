<?php

namespace App\Http\Middleware;

use App\Services\Member\MemberActivationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inactive Member IDs cannot browse the app (except activation / auth essentials).
 * Income + withdraw are gated separately in services; this blocks page access.
 */
class EnsureMemberIdActive
{
    /** Route names inactive IDs may still hit (stake / activate / session). */
    private const ALLOWED_ROUTE_NAMES = [
        'dashboard',
        'investment',
        'investments.store',
        'investments.unlock',
        'investments.compound',
        'income.claim',
        'blockchain.sync_tx',
        'participation.verify_onchain',
        'stake_mint_claim.status',
        'stake_mint_claim.claim',
        'ico',
        'isu',
        'race-ico',
        'swap',
        'swap.verify_onchain',
        'swap.authorize_trade',
        'swap.record_transaction',
        'swap.buy_make_whole',
        'swap.activate_id',
        'race-token',
        'profile.edit',
        'profile.update',
        'profile.destroy',
        'wallet.connect.nonce',
        'wallet.connect',
        'wallet.disconnect',
        'logout',
        'admin.view_as.exit',
    ];

    public function __construct(
        protected MemberActivationService $activation,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        if ($this->activation->isIdActive($user)) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        if ($routeName !== null && in_array($routeName, self::ALLOWED_ROUTE_NAMES, true)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => __('Your Member ID is inactive. Activate with staking first.'),
                'id_status' => 'pending',
            ], 403);
        }

        return redirect()
            ->route('investment')
            ->with('error', __('Your Member ID is inactive. Stake to activate — then income, withdraw, and all pages unlock.'));
    }
}

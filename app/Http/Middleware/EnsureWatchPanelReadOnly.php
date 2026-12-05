<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users with only platform.watch (no platform.data) may GET Orchid screens
 * but cannot mutate anything — third "Watch Panel".
 */
class EnsureWatchPanelReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $isWatcher = method_exists($user, 'hasAccess')
            && $user->hasAccess('platform.watch')
            && ! $user->hasAccess('platform.data');

        if (! $isWatcher) {
            return $next($request);
        }

        // Allow logout / login switch only.
        if ($request->routeIs('platform.login', 'platform.main.logout', 'logout', 'platform.switch.logout')) {
            return $next($request);
        }

        // Multisig / money-move screens: watchers cannot open even as GET.
        if ($request->routeIs([
            'platform.data.multisig-*',
            'platform.data.add-liquidity',
            'platform.data.income-race-settle',
            'platform.data.income-minter-multisig',
            'platform.data.stake-fee-exempt-multisig',
            'platform.data.v3-golive-multisig',
            'platform.data.admin-deposit',
            'platform.data.change-sponsor',
            'platform.data.member-withdrawals',
            'platform.data.income-jobs',
            'platform.data.member-popup',
            'platform.data.treasury',
            'platform.systems.roles*',
            'platform.systems.users*',
        ])) {
            abort(403, __('Watch panel cannot open admin action screens.'));
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $message = __('Watch panel is view-only. Editing is disabled.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }
}

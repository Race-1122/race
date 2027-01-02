<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users with only platform.watch (no platform.data) may GET Filament but cannot POST.
 */
class EnsureWatchPanelReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $isWatcher = $user->hasAccess('platform.watch')
            && ! $user->hasAccess('platform.data');

        if (! $isWatcher) {
            return $next($request);
        }

        if ($request->routeIs('filament.*.auth.*', 'logout')) {
            return $next($request);
        }

        if ($request->is('livewire/*')) {
            return $next($request);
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
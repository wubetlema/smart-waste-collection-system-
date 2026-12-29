<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applied to the whole authenticated API group so that pending, suspended and
 * deactivated accounts are refused on EVERY protected endpoint, including the
 * ones that declare no role (auth/me, bins, notifications, report history…).
 */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            return response()->json(['message' => 'Your account is not active.'], 403);
        }

        return $next($request);
    }
}

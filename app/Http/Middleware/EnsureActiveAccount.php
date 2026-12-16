<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After auth:api: a token is no good once its account is not active (suspended, pending, rejected).
 * The token is invalidated (blacklisted), so a later reactivation needs a fresh login.
 * Same 403 body as the login gives.
 */
class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $refusal = auth('api')->user()?->status->apiRefusal();

        if ($refusal) {
            try {
                auth('api')->invalidate();
            } catch (\Throwable) {
                // already invalid or expired: the refusal below is the same
            }

            return response()->json($refusal, 403);
        }

        return $next($request);
    }
}

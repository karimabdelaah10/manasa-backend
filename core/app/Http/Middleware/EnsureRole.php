<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API: `EnsureRole::class.':teacher'` or `:student,guardian` — any of the roles listed; otherwise 403 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user('api')?->hasAnyRole($roles)) {
            return response()->json(['message' => 'مش مسموحلك بالعملية دي.', 'code' => 'forbidden_role'], 403);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** only active admins and super admins get into the dashboard */
class EnsureDashboardAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isActive() || ! $user->canUseDashboard()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('dashboard.login')->withErrors(['phone' => 'الحساب ده مالوش صلاحية على لوحة التحكم.']);
        }

        return $next($request);
    }
}

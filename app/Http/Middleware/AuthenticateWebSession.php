<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Dashboard sessions: a session is closed when the password changed elsewhere (logoutOtherDevices).
 * Laravel's own middleware follows the default guard, which turns into "api" after any auth:api call in
 * the same process (tests), so this one always uses "web".
 */
class AuthenticateWebSession extends AuthenticateSession
{
    protected function guard()
    {
        return $this->auth->guard('web');
    }
}

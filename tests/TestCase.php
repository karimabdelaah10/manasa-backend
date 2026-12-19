<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The dashboard closes a session whose password hash changed (AuthenticateWebSession). A test that acts as
     * one user and then as another is a new browser, so it starts with a fresh session.
     */
    public function actingAs(UserContract $user, $guard = null)
    {
        $this->flushSession();

        return parent::actingAs($user, $guard);
    }
}

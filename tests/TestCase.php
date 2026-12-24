<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Changing the user mid-test is a new sign-in: the password mark of the previous one goes. Staff use the
     * `web` guard, also after Sanctum::actingAs() has made its own the default.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->startSession();
        $this->app['session']->forget('password_hash_web');

        return parent::actingAs($user, $guard ?? 'web');
    }
}

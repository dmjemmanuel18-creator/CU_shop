<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Create an already email-verified user for feature tests that do not test activation itself.
     *
     * @param array<string, mixed> $attributes
     */
    protected function verifiedUser(array $attributes): User
    {
        $user = User::create($attributes);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}

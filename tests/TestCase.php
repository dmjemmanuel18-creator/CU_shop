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

    /**
     * Create an email-verified vendor with an active Basic or Pro shop subscription.
     *
     * @param array<string, mixed> $attributes
     */
    protected function subscribedVendor(array $attributes = [], string $tier = 'basic'): User
    {
        $isPro = in_array($tier, ['pro', 'paid'], true);

        return $this->verifiedUser(array_merge([
            'role' => 'vendor',
            'seller_tier' => $isPro ? 'paid' : 'basic',
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
        ], $attributes));
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionCancellationTest extends TestCase
{
    use RefreshDatabase;

    private function makeVendor(array $overrides = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Seller Account',
            'email' => 'seller-' . Str::random(8) . '@cushop.edu',
            'role' => 'vendor',
            'password' => Hash::make('password123'),
        ], $overrides));
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    public function test_vendor_can_view_and_cancel_shop_pro_and_direct_plus_subscriptions(): void
    {
        $vendor = $this->makeVendor([
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addDays(20),
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addDays(15),
        ]);

        $this->actingAs($vendor)->get('/subscriptions')->assertOk();

        $this->actingAs($vendor)
            ->post('/subscriptions/cancel', ['plan_type' => 'shop', 'reason' => 'Taking a break'])
            ->assertRedirect();

        $vendor->refresh();
        $this->assertSame('non_renewing', $vendor->paystack_subscription_status);
        $this->assertTrue($vendor->hasActiveProPlan());

        $this->actingAs($vendor)
            ->post('/subscriptions/cancel', ['plan_type' => 'direct'])
            ->assertRedirect();

        $vendor->refresh();
        $this->assertSame('non_renewing', $vendor->direct_paystack_subscription_status);
        $this->assertTrue($vendor->hasActiveDirectPlusPlan());
    }

    public function test_vendor_on_direct_free_cannot_cancel_free_tier(): void
    {
        $vendor = $this->makeVendor([
            'seller_tier' => 'none',
            'direct_tier' => 'free',
        ]);

        $this->actingAs($vendor)
            ->post('/subscriptions/cancel', ['plan_type' => 'direct'])
            ->assertSessionHasErrors('plan_type');
    }
}

<?php

namespace Tests\Feature;

use App\Models\FreeTrial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RedeemCodeTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, array $overrides = []): User
    {
        $user = User::create(array_merge([
            'name' => ucfirst($role) . ' Account',
            'email' => $role . '-' . Str::random(8) . '@cushop.edu',
            'role' => $role,
            'password' => Hash::make('password123'),
        ], $overrides));
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    public function test_all_authenticated_roles_can_open_redeem_code_page_without_403(): void
    {
        $customer = $this->makeUser('customer');
        $vendor = $this->makeUser('vendor');
        $admin = $this->makeUser('admin');

        $this->actingAs($customer)->get('/redeem-code?code=TEST14')->assertOk();
        $this->actingAs($vendor)->get('/redeem-code?code=TEST14')->assertOk();
        $this->actingAs($admin)->get('/redeem-code?code=TEST14')->assertOk();
    }

    public function test_existing_shop_pro_subscriber_extends_next_payment_date_and_preserves_paystack_code(): void
    {
        $admin = $this->makeUser('admin');
        $initialNextPayment = now()->addDays(20)->startOfMinute();

        $vendor = $this->makeUser('vendor', [
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_code' => 'SUB_real_paystack_123',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => $initialNextPayment,
        ]);

        FreeTrial::create([
            'name' => 'Pro Launch Bonus',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'code' => 'PRO14',
            'eligibility' => 'all',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(10),
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($vendor)
            ->post('/redeem-code', ['code' => 'pro14'])
            ->assertRedirect();

        $vendor->refresh();
        $this->assertSame('SUB_real_paystack_123', $vendor->paystack_subscription_code);
        $this->assertTrue(
            $vendor->paystack_subscription_next_payment_at->equalTo($initialNextPayment->copy()->addDays(14)),
            'Expected next payment date to be extended by 14 days.',
        );

        // Cannot double redeem
        $this->actingAs($vendor)
            ->post('/redeem-code', ['code' => 'PRO14'])
            ->assertSessionHasErrors('code');
    }

    public function test_existing_direct_plus_subscriber_extends_next_payment_date(): void
    {
        $admin = $this->makeUser('admin');
        $initialNextPayment = now()->addDays(10)->startOfMinute();

        $vendor = $this->makeUser('vendor', [
            'direct_tier' => 'plus',
            'direct_paystack_subscription_code' => 'SUB_direct_999',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => $initialNextPayment,
        ]);

        FreeTrial::create([
            'name' => 'Direct Plus Extension',
            'plan_key' => 'direct_plus',
            'target_type' => 'campaign',
            'code' => 'DPLUS7',
            'eligibility' => 'all',
            'duration_value' => 7,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(10),
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($vendor)
            ->post('/redeem-code', ['code' => 'DPLUS7'])
            ->assertRedirect();

        $vendor->refresh();
        $this->assertSame('SUB_direct_999', $vendor->direct_paystack_subscription_code);
        $this->assertTrue(
            $vendor->direct_paystack_subscription_next_payment_at->equalTo($initialNextPayment->copy()->addDays(7)),
        );
    }

    public function test_customer_redeeming_shop_basic_code_becomes_vendor_and_goes_to_shop_setup(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        FreeTrial::create([
            'name' => 'Basic Launch Trial',
            'plan_key' => 'basic',
            'target_type' => 'campaign',
            'code' => 'BASIC14',
            'eligibility' => 'all',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(10),
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($customer)
            ->post('/redeem-code', ['code' => 'BASIC14'])
            ->assertRedirect(route('stores.create'));

        $customer->refresh();
        $this->assertSame('vendor', $customer->role);
        $this->assertTrue($customer->hasActiveBasicPlan());
    }
}

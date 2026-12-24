<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerStartSellingTest extends TestCase
{
    use RefreshDatabase;

    private function makeVerifiedUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' Account',
            'email' => $role . '-' . Str::random(8) . '@cushop.edu',
            'role' => $role,
            'password' => Hash::make('password123'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    public function test_customer_can_access_seller_plan_and_selling_options(): void
    {
        $customer = $this->makeVerifiedUser('customer');

        $this->actingAs($customer)->get('/seller-plan')->assertOk();
        $this->actingAs($customer)->get('/seller-plan?mode=direct')->assertOk();
        $this->actingAs($customer)->get('/selling-options')->assertOk();
    }

    public function test_customer_is_redirected_instead_of_403_on_seller_entry_routes(): void
    {
        $customer = $this->makeVerifiedUser('customer');

        $this->actingAs($customer)->get('/stores/create')
            ->assertRedirect(route('seller-plan.show', ['from' => 'signup']));

        $this->actingAs($customer)->get('/seller-admin')
            ->assertRedirect(route('selling-options.show'));

        $this->actingAs($customer)->get('/direct-admin')
            ->assertRedirect(route('seller-plan.show', ['mode' => 'direct', 'from' => 'sell']));

        $this->actingAs($customer)->get('/sell')
            ->assertRedirect(route('selling-options.show'));
    }

    public function test_customer_choosing_direct_free_plan_becomes_vendor(): void
    {
        $customer = $this->makeVerifiedUser('customer');

        $this->actingAs($customer)
            ->post('/seller-plan', ['tier' => 'direct_free', 'source' => 'signup'])
            ->assertRedirect(route('sell.index'));

        $customer->refresh();
        $this->assertSame('vendor', $customer->role);
        $this->assertSame('free', $customer->direct_tier);
    }

    public function test_customer_choosing_with_shop_becomes_vendor_and_goes_to_seller_plan(): void
    {
        $customer = $this->makeVerifiedUser('customer');

        $this->actingAs($customer)
            ->post('/selling-options', ['choice' => 'with_shop'])
            ->assertRedirect(route('seller-plan.show', ['from' => 'signup']));

        $this->assertSame('vendor', $customer->fresh()->role);
    }

    public function test_admin_is_not_downgraded_when_posting_selling_options(): void
    {
        $admin = $this->makeVerifiedUser('admin');

        $this->actingAs($admin)
            ->post('/selling-options', ['choice' => 'with_shop'])
            ->assertRedirect();

        $this->assertSame('admin', $admin->fresh()->role);
    }
}

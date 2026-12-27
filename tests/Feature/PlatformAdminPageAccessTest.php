<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformAdminPageAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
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

    public function test_platform_admin_is_not_forbidden_from_seller_plan_onboarding_direct_or_order_pages(): void
    {
        $admin = $this->makeUser('admin');
        $vendor = $this->makeUser('vendor');
        $buyer = $this->makeUser('customer');

        $store = Store::create([
            'user_id' => $vendor->id,
            'name' => 'Vendor Store',
            'slug' => 'vendor-store-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
        ]);

        $order = Order::create([
            'order_number' => 'ORD-' . strtoupper(Str::random(8)),
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'buyer_name' => $buyer->name,
            'buyer_email' => $buyer->email,
            'buyer_phone' => '08012345678',
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Daniel Hall',
            'payment_method' => 'whatsapp',
            'payment_status' => 'pending',
            'subtotal' => 5000,
            'delivery_fee' => 0,
            'total' => 5000,
            'status' => 'pending',
        ]);

        $this->assertTrue($store->isManagedBy($admin));

        foreach ([
            '/seller-plan',
            '/seller-plan?mode=direct',
            '/stores/create',
            '/sell',
            '/direct-admin',
            '/seller-admin',
            '/redeem-code',
            '/subscriptions',
            '/support',
            '/admin',
            '/admin/free-trials',
            "/orders/{$order->order_number}",
        ] as $url) {
            $response = $this->actingAs($admin)->get($url);
            $this->assertNotSame(403, $response->getStatusCode(), "Platform admin unexpectedly received 403 on {$url}");
        }

        // Submitting plan/promo forms as admin gives a validation error instead of 403 or mutating role
        $this->actingAs($admin)
            ->post('/seller-plan', ['tier' => 'pro'])
            ->assertSessionHasErrors('tier');

        $this->actingAs($admin)
            ->post('/seller-plan/claim-trial', ['code' => 'ANYCODE'])
            ->assertSessionHasErrors('trial_code');

        $this->assertSame('admin', $admin->fresh()->role);
    }
}

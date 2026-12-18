<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDemoStoreTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, string $email): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' Test User',
            'email' => $email,
            'role' => $role,
            'password' => 'password123',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    public function test_platform_admin_can_enter_seller_admin_with_auto_provisioned_demo_store(): void
    {
        $admin = $this->createUser('admin', 'admin-demo@cu-shop.test');

        $response = $this->actingAs($admin)->get('/seller-admin');
        $response->assertOk();

        $demoStore = Store::where('user_id', $admin->id)->where('is_demo', true)->first();
        $this->assertNotNull($demoStore);
        $this->assertSame('paid', $demoStore->billing_tier);
        $this->assertSame('verified', $demoStore->verification_status);
        $this->assertGreaterThanOrEqual(3, $demoStore->products()->count());

        $this->actingAs($admin)->get('/seller-admin/products')->assertOk();
        $this->actingAs($admin)->get('/seller-admin/design')->assertOk();
        $this->actingAs($admin)->get('/seller-admin/settings')->assertOk();
    }

    public function test_demo_store_and_products_are_hidden_from_frontend_and_non_admins(): void
    {
        $admin = $this->createUser('admin', 'admin-visibility@cu-shop.test');
        $buyer = $this->createUser('customer', 'buyer-visibility@cu-shop.test');

        // Provision the demo store by visiting seller admin as platform admin.
        $this->actingAs($admin)->get('/seller-admin')->assertOk();
        $demoStore = Store::where('user_id', $admin->id)->where('is_demo', true)->firstOrFail();
        $demoProduct = $demoStore->products()->firstOrFail();

        // Landing and marketplace JSON responses must not expose the demo store or its products.
        $landing = $this->getJson('/')->assertOk()->json();
        $this->assertEmpty($landing['featured_stores']);
        $this->assertEmpty($landing['featured_products']);

        $explore = $this->getJson('/explore')->assertOk()->json();
        $this->assertEmpty($explore['stores']);

        $this->assertFalse(Store::active()->whereKey($demoStore->id)->exists());

        // Guests and non-admin buyers get 404 on direct storefront and product URLs (checkout requires auth and returns 404 for buyers).
        auth()->logout();
        $this->get('/' . $demoStore->slug)->assertNotFound();
        $this->get('/' . $demoStore->slug . '/products/' . $demoProduct->slug)->assertNotFound();
        $this->get('/' . $demoStore->slug . '/checkout')->assertRedirect();

        $this->actingAs($buyer)->get('/' . $demoStore->slug)->assertNotFound();
        $this->actingAs($buyer)->get('/' . $demoStore->slug . '/products/' . $demoProduct->slug)->assertNotFound();
        $this->actingAs($buyer)->get('/' . $demoStore->slug . '/checkout')->assertNotFound();

        // Platform admin can preview the demo storefront and editor preview.
        $this->actingAs($admin)->get('/' . $demoStore->slug)->assertOk();
        $this->actingAs($admin)->get('/' . $demoStore->slug . '?shop_editor_preview=1')->assertOk();
        $this->actingAs($admin)->get('/' . $demoStore->slug . '/products/' . $demoProduct->slug)->assertOk();
    }

    public function test_admin_with_2fa_must_verify_2fa_before_entering_seller_admin(): void
    {
        $admin = $this->createUser('admin', 'admin-2fa@cu-shop.test');
        $admin->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->get('/seller-admin')
            ->assertRedirect(route('admin.2fa.show'));

        $this->actingAs($admin)
            ->withSession(['admin_2fa_verified_user_id' => $admin->id])
            ->get('/seller-admin')
            ->assertOk();
    }
}

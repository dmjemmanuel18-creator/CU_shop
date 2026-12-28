<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UnpublishedShopSellerAdminTest extends TestCase
{
    use RefreshDatabase;

    private function makeShopPlanVendor(string $tier = 'paid'): User
    {
        $user = User::create([
            'name' => 'Draft Seller',
            'email' => 'draft-' . Str::random(8) . '@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => $tier,
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => Hash::make('password123'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    public function test_vendor_with_active_shop_plan_and_no_store_can_open_seller_admin_as_unpublished_draft(): void
    {
        $vendor = $this->makeShopPlanVendor('paid');
        $this->assertSame(0, $vendor->stores()->count());

        $this->actingAs($vendor)
            ->get('/seller-admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->where('activeStore.status', 'draft')
                ->where('activeStore.isActive', false)
                ->where('activeStore.billingTier', 'paid')
                ->where('auth.user.hasActiveShopPlan', true)
                ->where('auth.user.storeIsPublished', false)
            );

        $draftStore = $vendor->stores()->first();
        $this->assertNotNull($draftStore);
        $this->assertSame('draft', $draftStore->status);
        $this->assertFalse((bool) $draftStore->is_active);

        // QR codes page works on the active Pro draft store too
        $this->actingAs($vendor)
            ->get('/seller-admin/qr-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/QrCodes')
                ->where('canUseQrCodes', true)
                ->where('activeStore.status', 'draft')
            );

        // Public guest cannot view the unpublished draft store
        $this->app['auth']->forgetGuards();
        $this->get('/' . $draftStore->slug)->assertNotFound();

        // Owner can preview draft store
        $this->actingAs($vendor)
            ->get('/' . $draftStore->slug . '?preview_draft=1')
            ->assertOk();

        // Owner can still open /stores/create and finish onboarding using the draft store
        $this->actingAs($vendor)
            ->get('/stores/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stores/Create')
                ->where('draftStore.slug', $draftStore->slug)
            );
    }

    public function test_vendor_with_saved_draft_store_can_access_seller_admin_without_redirect(): void
    {
        $vendor = $this->makeShopPlanVendor('basic');
        $draft = Store::create([
            'user_id' => $vendor->id,
            'name' => 'Half Finished Shop',
            'slug' => 'half-finished-' . Str::lower(Str::random(6)),
            'category' => 'Apparel',
            'billing_tier' => 'basic',
            'status' => 'draft',
            'is_active' => false,
        ]);

        $this->actingAs($vendor)
            ->get('/seller-admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->where('activeStore.slug', $draft->slug)
                ->where('activeStore.status', 'draft')
                ->where('activeStore.isActive', false)
                ->where('auth.user.storeIsPublished', false)
            );

        $draft->update(['status' => 'active', 'is_active' => true]);

        $this->actingAs($vendor)
            ->get('/seller-admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeStore.status', 'active')
                ->where('activeStore.isActive', true)
                ->where('auth.user.storeIsPublished', true)
            );
    }

    public function test_unpublished_shop_pro_products_go_live_as_standalone_and_direct_listings_auto_fill_when_shop_publishes(): void
    {
        $vendor = $this->makeShopPlanVendor('paid');
        $vendor->update([
            'whatsapp_number' => '08012345678',
            'pickup_location' => 'Daniel Hall',
            'offers_pickup' => true,
        ]);

        // 1. Vendor opens /seller-admin (creates unpublished draft store)
        $this->actingAs($vendor)->get('/seller-admin')->assertOk();
        $draftStore = $vendor->stores()->firstOrFail();

        // 2. Vendor creates a product inside /seller-admin/products while shop is unpublished
        $this->actingAs($vendor)
            ->postJson("/seller-admin/stores/{$draftStore->slug}/products", [
                'name' => 'Draft Shop Hoodie',
                'description' => 'Available immediately before shop launch',
                'price' => 15000,
                'stock' => 6,
                'is_active' => true,
            ])
            ->assertCreated();

        $draftProduct = Product::where('name', 'Draft Shop Hoodie')->firstOrFail();
        $this->assertTrue($draftProduct->isSoldAsStandalone());

        // 3. Vendor ALSO has a direct listing created without a shop (store_id = null)
        $directProduct = Product::create([
            'user_id' => $vendor->id,
            'store_id' => null,
            'name' => 'Pre-Shop Sneakers',
            'slug' => 'pre-shop-sneakers-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'price' => 25000,
            'stock' => 2,
            'is_active' => true,
        ]);

        // 4. Shop Pro vendor can access /sell/qr-codes directly too
        $this->actingAs($vendor)
            ->get('/sell/qr-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Selling/QrCodes')
                ->where('canUseQrCodes', true)
            );

        // 5. Public guest can view & buy the unpublished shop's product via /items/{slug} AND sees it on /stores
        $this->app['auth']->forgetGuards();
        $this->get('/items/' . $draftProduct->slug)->assertOk();
        $this->get('/stores')->assertOk()->assertSee('Draft Shop Hoodie');
        // Shop page itself is still hidden (404) until published
        $this->get('/' . $draftStore->slug)->assertNotFound();

        // 6. When vendor finishes onboarding and publishes their shop, direct listings auto-fill into the shop!
        $this->actingAs($vendor)
            ->post('/stores', [
                'name' => 'Launched Studio',
                'slug' => 'launched-' . Str::lower(Str::random(6)),
                'category' => 'Apparel',
                'business_type' => 'products',
                'whatsapp_number' => '08012345678',
                'campus_zone' => 'Daniel Hall',
                'pickup_location' => 'Daniel Hall',
                'offers_pickup' => true,
                'offers_delivery' => false,
                'status' => 'active',
                'agreement' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $draftStore->refresh();
        $directProduct->refresh();
        $draftProduct->refresh();

        $this->assertSame('active', $draftStore->status);
        $this->assertTrue((bool) $draftStore->is_active);
        $this->assertSame($draftStore->id, $directProduct->store_id);
        $this->assertSame($draftStore->id, $draftProduct->store_id);
        $this->assertFalse($directProduct->isSoldAsStandalone());
        $this->assertFalse($draftProduct->isSoldAsStandalone());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerQrCodesSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_seller_admin_has_dedicated_qr_codes_section_with_per_product_data(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Shop QR Owner',
            'email' => 'shop-qr@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'QR Hub Shop',
            'slug' => 'qr-hub-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $productA = Product::create([
            'store_id' => $store->id,
            'name' => 'Emerald Hoodie',
            'slug' => 'emerald-hoodie',
            'price' => 15000,
            'stock' => 4,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        Product::create([
            'store_id' => $store->id,
            'name' => 'Canvas Tote',
            'slug' => 'canvas-tote',
            'price' => 5000,
            'stock' => 10,
            'is_active' => false,
            'moderation_status' => 'approved',
        ]);

        $this->actingAs($owner)
            ->get('/seller-admin/qr-codes?store=' . $store->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/QrCodes')
                ->where('canUseQrCodes', true)
                ->where('stats.total', 2)
                ->where('stats.active', 1)
                ->has('products.data', 2));

        $this->actingAs($owner)
            ->get('/seller-admin/qr-codes?store=' . $store->slug . '&status=active&q=Hoodie')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.slug', $productA->slug));

        // Shop Basic is gated from generating QR codes.
        $basicOwner = $this->verifiedUser([
            'name' => 'Basic QR Owner',
            'email' => 'basic-qr@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'basic',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $basicStore = Store::create([
            'user_id' => $basicOwner->id,
            'name' => 'Basic Shop',
            'slug' => 'basic-qr-shop',
            'whatsapp_number' => '08011113333',
            'category' => 'Apparel',
            'billing_tier' => 'basic',
            'status' => 'active',
            'is_active' => true,
        ]);

        Product::create([
            'store_id' => $basicStore->id,
            'name' => 'Basic Tee',
            'slug' => 'basic-tee',
            'price' => 5000,
            'stock' => 5,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $this->actingAs($basicOwner)
            ->get('/seller-admin/qr-codes?store=' . $basicStore->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/QrCodes')
                ->where('canUseQrCodes', false)
                ->has('products.data', 0));
    }

    public function test_direct_plus_and_direct_free_have_dedicated_qr_codes_sections(): void
    {
        $directPlus = $this->verifiedUser([
            'name' => 'Direct Plus QR',
            'email' => 'direct-plus-qr@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $plusProduct = Product::create([
            'store_id' => null,
            'user_id' => $directPlus->id,
            'category' => 'Electronics',
            'name' => 'USB Microphone',
            'slug' => 'usb-microphone',
            'price' => 28000,
            'stock' => 3,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $this->actingAs($directPlus)
            ->get('/direct-admin/qr-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('DirectAdmin/Workspace')
                ->where('section', 'qr-codes')
                ->has('products.data', 1)
                ->where('products.data.0.slug', $plusProduct->slug));

        $directFree = $this->verifiedUser([
            'name' => 'Direct Free QR',
            'email' => 'direct-free-qr@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'free',
            'password' => 'password123',
        ]);

        $freeProduct = Product::create([
            'store_id' => null,
            'user_id' => $directFree->id,
            'category' => 'Books',
            'name' => 'Calculus Textbook',
            'slug' => 'calculus-textbook',
            'price' => 4500,
            'stock' => 2,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $this->actingAs($directFree)
            ->get('/sell/qr-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Selling/QrCodes')
                ->where('canUseQrCodes', false)
                ->where('isPlusTier', false)
                ->where('stats.total', 1)
                ->where('stats.active', 1)
                ->has('products.data', 0));

        $this->actingAs($directFree)
            ->get('/direct-admin/qr-codes')
            ->assertRedirect();

        $this->actingAs($directPlus)
            ->get('/sell/qr-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Selling/QrCodes')
                ->where('canUseQrCodes', true)
                ->where('isPlusTier', true)
                ->has('products.data', 1)
                ->where('products.data.0.slug', $plusProduct->slug));
    }
}

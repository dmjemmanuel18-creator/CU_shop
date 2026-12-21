<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase3ExperienceAndProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_views_increment_once_per_session_and_trending_excludes_own_listings(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Shop Owner',
            'email' => 'p3-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $otherOwner = $this->verifiedUser([
            'name' => 'Other Owner',
            'email' => 'p3-other@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $storeA = Store::create([
            'user_id' => $owner->id,
            'name' => 'Store Alpha',
            'slug' => 'store-alpha',
            'whatsapp_number' => '08011112222',
            'category' => 'Electronics',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $storeB = Store::create([
            'user_id' => $otherOwner->id,
            'name' => 'Store Beta',
            'slug' => 'store-beta',
            'whatsapp_number' => '08011113333',
            'category' => 'Electronics',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $productA = Product::create([
            'store_id' => $storeA->id,
            'name' => 'Alpha Powerbank',
            'slug' => 'alpha-powerbank',
            'price' => 15000,
            'stock' => 5,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $productB = Product::create([
            'store_id' => $storeB->id,
            'name' => 'Beta Earbuds',
            'slug' => 'beta-earbuds',
            'price' => 9500,
            'stock' => 5,
            'views_count' => 12,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        // Viewing as guest increments views_count once per session.
        $this->get("/{$storeA->slug}/products/{$productA->slug}")->assertOk();
        $this->assertSame(1, $productA->fresh()->views_count);

        // Refresh in same session does NOT double-count.
        $this->get("/{$storeA->slug}/products/{$productA->slug}")->assertOk();
        $this->assertSame(1, $productA->fresh()->views_count);

        // Trending on Explore excludes the authenticated owner's own products.
        $this->actingAs($owner)
            ->get('/explore')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('trendingProducts', 1)
                ->where('trendingProducts.0.slug', $productB->slug));
    }

    public function test_direct_seller_public_profile_page_shows_contacts_listings_and_own_profile_flag(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Chidi Gadgets',
            'email' => 'chidi@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now(),
            'direct_verification_expires_at' => now()->addYear(),
            'whatsapp_number' => '08055556666',
            'telegram_handle' => 'chidigadgets',
            'campus_zone' => 'Daniel Hall',
            'password' => 'password123',
        ]);

        $product = Product::create([
            'store_id' => null,
            'user_id' => $seller->id,
            'category' => 'Electronics',
            'name' => 'Laptop Stand',
            'slug' => 'laptop-stand',
            'price' => 7500,
            'stock' => 4,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $slug = $seller->ensureSellerSlug();
        $this->assertNotEmpty($slug);

        // Guest sees verified seller, contacts, and active listing; isOwnProfile is false.
        $this->get("/sellers/{$slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketplace/DirectSeller')
                ->where('seller.slug', $slug)
                ->where('seller.verified', true)
                ->where('seller.isOwnProfile', false)
                ->has('seller.contacts', 2)
                ->has('products', 1)
                ->where('products.0.slug', $product->slug));

        // Seller viewing own profile sees isOwnProfile = true.
        $this->actingAs($seller)
            ->get("/sellers/{$slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('seller.isOwnProfile', true));

        // Direct Free sellers do not have a public /sellers/{slug} profile page.
        $freeSeller = $this->verifiedUser([
            'name' => 'Free Seller',
            'email' => 'free-seller-p3@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'free',
            'password' => 'password123',
        ]);
        $freeSlug = $freeSeller->ensureSellerSlug();
        $this->get("/sellers/{$freeSlug}")->assertNotFound();
    }
}

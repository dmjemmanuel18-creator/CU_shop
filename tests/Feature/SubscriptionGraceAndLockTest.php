<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubscriptionGraceAndLockTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedUser(string $role, string $email, array $extra = []): User
    {
        $user = User::create(array_merge([
            'name' => ucfirst($role) . ' User',
            'email' => $email,
            'role' => $role,
            'password' => 'password123',
        ], $extra));

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    public function test_missed_payment_reverts_pro_editor_designs_to_basic_grace_then_locks_shop_with_individual_products_and_restores_on_renewal(): void
    {
        $seller = $this->createVerifiedUser('vendor', 'pro-seller@cu-shop.test');
        $seller->forceFill([
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_code' => 'SUB_pro_grace_test',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->subMinute(),
        ])->save();

        $customLayoutConfig = [
            'version' => 2,
            'sections' => [
                ['id' => 'hero-1', 'type' => 'hero', 'title' => 'Custom Pro Hero', 'image' => 'stores/sections/hero.webp'],
            ],
            'stickers' => [
                ['id' => 'sticker-1', 'src' => '/storage/stores/stickers/star.webp', 'x' => 25, 'y' => 30],
            ],
        ];

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Covenant Couture',
            'slug' => 'covenant-couture',
            'tagline' => 'Custom campus fashion',
            'bio' => 'Tailored fits for campus life.',
            'category' => Store::CATEGORIES[0],
            'status' => 'active',
            'is_active' => true,
            'billing_tier' => 'paid',
            'verification_status' => 'verified',
            'whatsapp_number' => '2348012345678',
            'campus_zone' => Store::CAMPUS_ZONES[0],
            'offers_pickup' => true,
            'pickup_location' => Store::CAMPUS_ZONES[0],
            // Preserved assets & Basic styling:
            'logo_path' => 'stores/logos/couture-logo.webp',
            'cover_image_path' => 'stores/covers/couture-banner.webp',
            'landing_card_image_path' => 'stores/cards/couture-card.webp',
            'accent_color' => '#7C3AED',
            // Pro Store Editor custom styling to archive & revert:
            'background_color' => '#0F172A',
            'surface_color' => '#1E293B',
            'text_color' => '#F8FAFC',
            'muted_text_color' => '#94A3B8',
            'border_color' => '#334155',
            'banner_style' => array_keys(Store::BANNER_STYLES)[1] ?? 'emerald',
            'layout_style' => array_keys(Store::LAYOUT_STYLES)[1] ?? 'grid',
            'layout_config' => $customLayoutConfig,
            'announcement_banner' => 'Flash sale: 15% off hoodies today!',
        ]);

        $productOne = Product::create([
            'store_id' => $store->id,
            'user_id' => $seller->id,
            'name' => 'Signature Varsity Jacket',
            'slug' => 'signature-varsity-jacket',
            'category' => Store::CATEGORIES[0],
            'description' => 'Heavyweight embroidered varsity jacket.',
            'promo_tag' => 'Bestseller',
            'price' => 18500,
            'stock' => 6,
            'image_path' => 'products/varsity-jacket.webp',
            'is_active' => true,
        ]);

        $productTwo = Product::create([
            'store_id' => $store->id,
            'user_id' => $seller->id,
            'name' => 'Classic Tote Bag',
            'slug' => 'classic-tote-bag',
            'category' => Store::CATEGORIES[0],
            'description' => 'Canvas everyday tote.',
            'promo_tag' => 'Limited',
            'price' => 4500,
            'stock' => 10,
            'image_path' => 'products/tote-bag.webp',
            'is_active' => true,
        ]);

        // 1) Missed payment window -> 7-day Basic grace period
        $this->artisan('seller-plans:expire')->assertExitCode(0);

        $seller->refresh();
        $store->refresh();
        $productOne->refresh();
        $productTwo->refresh();

        $this->assertTrue($seller->isInSubscriptionGracePeriod());
        $this->assertSame('basic', $seller->seller_tier);
        $this->assertSame('paid', $seller->previous_seller_tier);
        $this->assertSame('grace_period', $seller->paystack_subscription_status);
        $this->assertNotNull($seller->subscription_grace_ends_at);
        $this->assertNull($store->locked_at);
        $this->assertSame('basic', $store->billing_tier);

        // Images, logos, banners, and Basic accent color MUST remain intact
        $this->assertSame('stores/logos/couture-logo.webp', $store->logo_path);
        $this->assertSame('stores/covers/couture-banner.webp', $store->cover_image_path);
        $this->assertSame('stores/cards/couture-card.webp', $store->landing_card_image_path);
        $this->assertSame('#7C3AED', $store->accent_color);
        $this->assertSame('products/varsity-jacket.webp', $productOne->image_path);

        // Pro Store Editor styling & promo tags MUST be reverted to Basic defaults and archived
        $this->assertNull($store->layout_config);
        $this->assertNull($store->announcement_banner);
        $this->assertSame('#F8FAFC', $store->background_color);
        $this->assertSame('#FFFFFF', $store->surface_color);
        $this->assertSame('#0F172A', $store->text_color);
        $this->assertSame('pending', $store->verification_status);
        $this->assertNull($productOne->promo_tag);
        $this->assertNull($productTwo->promo_tag);
        $this->assertIsArray($store->archived_pro_design);
        $this->assertSame($customLayoutConfig, $store->archived_pro_design['layout_config']);

        // Warning notification created and shop remains accessible during the 7-day grace week
        $this->assertTrue(
            UserNotification::where('user_id', $seller->id)
                ->where('type', 'subscription_grace_warning')
                ->exists()
        );
        $this->get('/' . $store->slug)->assertOk();
        $this->actingAs($seller)->get('/seller-admin')->assertOk();

        // 2) After 7 days without renewal -> shop is locked & hidden, products remain purchasable individually
        $this->travel(8)->days();
        $this->artisan('seller-plans:expire')->assertExitCode(0);

        $seller->refresh();
        $store->refresh();

        $this->assertFalse($seller->isInSubscriptionGracePeriod());
        $this->assertSame('none', $seller->seller_tier);
        $this->assertSame('expired', $seller->paystack_subscription_status);
        $this->assertNotNull($store->locked_at);
        $this->assertTrue(
            UserNotification::where('user_id', $seller->id)
                ->where('type', 'shop_locked')
                ->exists()
        );

        // Seller visiting /seller-admin is redirected to /seller-plan to renew
        $this->actingAs($seller)
            ->get('/seller-admin')
            ->assertRedirect(route('seller-plan.show', ['from' => 'seller-admin', 'store' => $store->slug]));

        // Storefront is hidden from buyers and guests (404), and excluded from active store listings
        auth()->logout();
        $this->get('/' . $store->slug)->assertNotFound();
        $this->get('/' . $store->slug . '/products/' . $productOne->slug)->assertNotFound();

        $this->get('/explore')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketplace/Explore')
                ->has('stores', 0)
                ->has('products', 2)
                ->where('products.0.store.isStandalone', true)
                ->where('products.0.store.slug', 'seller-' . $seller->id));

        // Buyer can view and purchase the locked shop's products as individual items
        $buyer = $this->createVerifiedUser('customer', 'buyer-lock@cu-shop.test');
        $this->actingAs($buyer)->get('/items/' . $productOne->slug)->assertOk();

        $orderResponse = $this->actingAs($buyer)->postJson('/items/' . $productOne->slug . '/orders', [
            'buyer_name' => 'Tolu Buyer',
            'buyer_phone' => '08099998888',
            'buyer_email' => 'buyer-lock@cu-shop.test',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'quantities' => [
                $productOne->id => 1,
                $productTwo->id => 2,
            ],
        ]);
        $orderResponse->assertCreated()
            ->assertJsonPath('payment_method', 'contact');

        $this->assertSame(5, $productOne->fresh()->stock);
        $this->assertSame(8, $productTwo->fresh()->stock);

        // 3) Renewing on Basic unlocks the shop on Basic while keeping archived Pro design safe
        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        $lifecycle->activatePlan($seller, 'basic', 'SUB_basic_renew', now()->addMonth());

        $store->refresh();
        $this->assertNull($store->locked_at);
        $this->assertSame('basic', $store->billing_tier);
        $this->assertIsArray($store->archived_pro_design);
        auth()->logout();
        $this->get('/' . $store->slug)->assertOk();
        $this->get('/items/' . $productOne->slug)->assertNotFound();

        // 4) Renewing / upgrading back to Pro restores all custom Store Editor styling & promo tags
        $lifecycle->activatePlan($seller, 'paid', 'SUB_pro_renew', now()->addMonth());

        $seller->refresh();
        $store->refresh();
        $productOne->refresh();
        $productTwo->refresh();

        $this->assertSame('paid', $seller->seller_tier);
        $this->assertSame('paid', $store->billing_tier);
        $this->assertNull($store->locked_at);
        $this->assertNull($store->archived_pro_design);
        $this->assertSame($customLayoutConfig, $store->layout_config);
        $this->assertSame('#0F172A', $store->background_color);
        $this->assertSame('#1E293B', $store->surface_color);
        $this->assertSame('#F8FAFC', $store->text_color);
        $this->assertSame('#94A3B8', $store->muted_text_color);
        $this->assertSame('#334155', $store->border_color);
        $this->assertSame('Flash sale: 15% off hoodies today!', $store->announcement_banner);
        $this->assertSame('verified', $store->verification_status);
        $this->assertSame('stores/logos/couture-logo.webp', $store->logo_path);
        $this->assertSame('stores/covers/couture-banner.webp', $store->cover_image_path);
        $this->assertSame('#7C3AED', $store->accent_color);
        $this->assertSame('Bestseller', $productOne->promo_tag);
        $this->assertSame('Limited', $productTwo->promo_tag);
    }

    public function test_basic_seller_missed_payment_also_gets_seven_day_grace_period_before_locking(): void
    {
        $seller = $this->createVerifiedUser('vendor', 'basic-seller@cu-shop.test');
        $seller->forceFill([
            'seller_tier' => 'basic',
            'seller_plan_selected' => true,
            'paystack_subscription_code' => 'SUB_basic_grace_test',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->subHour(),
        ])->save();

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Basic Snacks Hub',
            'slug' => 'basic-snacks-hub',
            'category' => Store::CATEGORIES[0],
            'status' => 'active',
            'is_active' => true,
            'billing_tier' => 'basic',
            'accent_color' => '#059669',
            'whatsapp_number' => '2348022223333',
        ]);

        Product::create([
            'store_id' => $store->id,
            'user_id' => $seller->id,
            'name' => 'Chin Chin Jar',
            'slug' => 'chin-chin-jar',
            'category' => Store::CATEGORIES[0],
            'price' => 2500,
            'stock' => 12,
            'is_active' => true,
        ]);

        $this->artisan('seller-plans:expire')->assertExitCode(0);

        $seller->refresh();
        $store->refresh();

        $this->assertTrue($seller->isInSubscriptionGracePeriod());
        $this->assertNull($store->locked_at);
        $this->get('/' . $store->slug)->assertOk();

        $this->travel(8)->days();
        $this->artisan('seller-plans:expire')->assertExitCode(0);

        $store->refresh();
        $this->assertNotNull($store->locked_at);
        $this->get('/' . $store->slug)->assertNotFound();
        $this->get('/items/chin-chin-jar')->assertOk();
    }
}

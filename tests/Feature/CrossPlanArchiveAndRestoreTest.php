<?php

namespace Tests\Feature;

use App\Models\PlanBenefit;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\PlanBenefitService;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrossPlanArchiveAndRestoreTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'vendor', array $overrides = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Cross Plan Seller',
            'email' => 'seller-' . Str::random(8) . '@cushop.edu',
            'role' => $role,
            'password' => Hash::make('password123'),
        ], $overrides));
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    public function test_shop_pro_to_basic_archives_promos_preorders_design_and_verification_then_restores_on_pro(): void
    {
        $user = $this->makeUser('vendor', [
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
        ]);

        $store = Store::create([
            'user_id' => $user->id,
            'name' => 'Dorm Gadgets',
            'slug' => 'dorm-gadgets-' . Str::lower(Str::random(5)),
            'category' => 'Tech & Gadgets',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
            'accent_color' => '#0F766E',
            'background_color' => '#102030',
            'surface_color' => '#182838',
            'banner_style' => 'night',
            'layout_style' => 'menu',
            'announcement_banner' => 'Flash sale live!',
            'verification_status' => 'verified',
            'verification_expires_at' => now()->addYear(),
            'logo_path' => 'stores/logo.png',
            'cover_image_path' => 'stores/cover.png',
            'landing_card_image_path' => 'stores/card.png',
            'whatsapp_number' => '08012345678',
            'pickup_location' => 'Daniel Hall Lobby',
        ]);

        $promoStart = now()->subDay()->startOfMinute();
        $promoEnd = now()->addDays(10)->startOfMinute();
        $releaseDate = now()->addDays(20)->toDateString();

        $product = Product::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'name' => 'Mechanical Keyboard',
            'slug' => 'mech-kb-' . Str::lower(Str::random(5)),
            'description' => 'Wireless compact keyboard.',
            'category' => 'Tech & Gadgets',
            'price' => 45000,
            'promo_price' => 39000,
            'promo_tag' => 'WEEKEND DEAL',
            'promo_starts_at' => $promoStart,
            'promo_ends_at' => $promoEnd,
            'is_preorder' => true,
            'preorder_date' => $releaseDate,
            'stock' => 6,
            'is_active' => true,
        ]);

        $lifecycle = app(SellerSubscriptionLifecycleService::class);

        // Switch/renew from Shop Pro down to Shop Basic.
        $lifecycle->activatePlan($user, 'basic', 'SUB_basic_1', now()->addMonth());

        $store->refresh();
        $product->refresh();

        // Shared details remain live.
        $this->assertSame('basic', $store->billing_tier);
        $this->assertSame('#0F766E', $store->accent_color);
        $this->assertSame('stores/logo.png', $store->logo_path);
        $this->assertSame('stores/cover.png', $store->cover_image_path);
        $this->assertSame('stores/card.png', $store->landing_card_image_path);
        $this->assertSame('08012345678', $store->whatsapp_number);
        $this->assertSame('Daniel Hall Lobby', $store->pickup_location);

        // Pro-only features are paused & archived cleanly.
        $this->assertSame('#F8FAFC', $store->background_color);
        $this->assertSame('grid', $store->layout_style);
        $this->assertNull($store->announcement_banner);
        $this->assertSame('pending', $store->verification_status);
        $this->assertNull($product->promo_tag);
        $this->assertNull($product->promo_price);
        $this->assertNull($product->promo_starts_at);
        $this->assertNull($product->promo_ends_at);
        $this->assertFalse((bool) $product->is_preorder);
        $this->assertNull($product->preorder_date);

        $this->assertIsArray($store->archived_pro_design);
        $this->assertSame('#102030', $store->archived_pro_design['background_color']);
        $this->assertSame('WEEKEND DEAL', $store->archived_pro_design['product_promos'][$product->id]['promo_tag'] ?? null);
        $this->assertSame('39000.00', $store->archived_pro_design['product_promos'][$product->id]['promo_price'] ?? null);
        $this->assertSame($releaseDate, $store->archived_pro_design['preorders'][$product->id]['preorder_date'] ?? null);

        // Switch/renew back to Shop Pro -> everything archived returns intact.
        $lifecycle->activatePlan($user->fresh(), 'paid', 'SUB_pro_2', now()->addMonth());

        $store->refresh();
        $product->refresh();

        $this->assertNull($store->archived_pro_design);
        $this->assertSame('paid', $store->billing_tier);
        $this->assertSame('#102030', $store->background_color);
        $this->assertSame('#182838', $store->surface_color);
        $this->assertSame('night', $store->banner_style);
        $this->assertSame('menu', $store->layout_style);
        $this->assertSame('Flash sale live!', $store->announcement_banner);
        $this->assertSame('verified', $store->verification_status);
        $this->assertSame('WEEKEND DEAL', $product->promo_tag);
        $this->assertSame('39000.00', (string) $product->promo_price);
        $this->assertTrue($product->promo_starts_at->equalTo($promoStart));
        $this->assertTrue($product->promo_ends_at->equalTo($promoEnd));
        $this->assertTrue((bool) $product->is_preorder);
        $this->assertSame($releaseDate, $product->preorder_date->toDateString());
    }

    public function test_shared_benefit_enabled_on_both_plans_stays_live_during_downgrade(): void
    {
        $benefits = app(PlanBenefitService::class);
        $benefits->ensureDefaultsSeeded();
        PlanBenefit::query()->where('key', 'preorder_listings')->update([
            'free_value' => 'true',
            'paid_value' => 'true',
            'is_customized' => true,
        ]);
        $benefits->flushCache();

        $user = $this->makeUser('vendor', ['seller_tier' => 'paid', 'seller_plan_selected' => true]);
        $store = Store::create([
            'user_id' => $user->id,
            'name' => 'Both Support Shop',
            'slug' => 'both-support-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
            'announcement_banner' => 'Pro banner only',
        ]);

        $releaseDate = now()->addDays(15)->toDateString();
        $product = Product::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'name' => 'Custom Jersey',
            'slug' => 'custom-jersey-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'price' => 12000,
            'stock' => 20,
            'is_preorder' => true,
            'preorder_date' => $releaseDate,
            'is_active' => true,
        ]);

        app(SellerSubscriptionLifecycleService::class)->activatePlan($user, 'basic', 'SUB_basic_shared', now()->addMonth());

        $store->refresh();
        $product->refresh();

        // Announcement banner (Pro-only) was archived; preorder (supported by BOTH plans) stayed live!
        $this->assertNull($store->announcement_banner);
        $this->assertSame('Pro banner only', $store->archived_pro_design['announcement_banner'] ?? null);
        $this->assertTrue((bool) $product->is_preorder);
        $this->assertSame($releaseDate, $product->preorder_date->toDateString());
        $this->assertArrayNotHasKey('preorders', $store->archived_pro_design ?? []);
    }

    public function test_direct_plus_to_free_archives_standalone_preorders_and_verification_then_restores(): void
    {
        $user = $this->makeUser('vendor', [
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now()->subMonth(),
            'direct_verification_expires_at' => now()->addMonths(11),
        ]);

        $releaseDate = now()->addDays(12)->toDateString();
        $standalone = Product::create([
            'store_id' => null,
            'user_id' => $user->id,
            'name' => 'Limited Sneakers',
            'slug' => 'limited-sneakers-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'price' => 30000,
            'stock' => 3,
            'is_preorder' => true,
            'preorder_date' => $releaseDate,
            'is_active' => true,
        ]);

        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        $lifecycle->expireDirectPlusToFree($user, 'expired');

        $user->refresh();
        $standalone->refresh();

        $this->assertSame('free', $user->direct_tier);
        $this->assertSame('pending', $user->direct_verification_status);
        $this->assertFalse((bool) $standalone->is_preorder);
        $this->assertNull($standalone->preorder_date);
        $this->assertSame($releaseDate, $user->archived_direct_features['preorders'][$standalone->id]['preorder_date'] ?? null);

        // Renew back to Direct Plus -> restores both verification & preorder settings.
        $lifecycle->activateDirectPlusPlan($user->fresh(), 'SUB_direct_renew', now()->addMonth());

        $user->refresh();
        $standalone->refresh();

        $this->assertSame('plus', $user->direct_tier);
        $this->assertSame('verified', $user->direct_verification_status);
        $this->assertNull($user->archived_direct_features);
        $this->assertTrue((bool) $standalone->is_preorder);
        $this->assertSame($releaseDate, $standalone->preorder_date->toDateString());
    }

    public function test_cross_plan_sync_carries_shared_contact_and_payout_details_without_overwriting(): void
    {
        // Shop -> Direct Plus
        $shopUser = $this->makeUser('vendor', [
            'whatsapp_number' => '08099990000', // explicitly set on user -> must NOT be overwritten
        ]);

        Store::create([
            'user_id' => $shopUser->id,
            'name' => 'Sync Shop',
            'slug' => 'sync-shop-' . Str::lower(Str::random(5)),
            'category' => 'Books & Study',
            'billing_tier' => 'basic',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
            'whatsapp_number' => '08011112222',
            'instagram_handle' => '@syncshop',
            'campus_zone' => 'Paul Hall',
            'bank_code' => '058',
            'bank_name' => 'GTBank',
            'account_number' => '0123456789',
            'account_name' => 'Sync Shop Ltd',
            'paystack_subaccount_code' => 'ACCT_sync123',
            'accepts_online_payment' => true,
        ]);

        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        $lifecycle->activateDirectPlusPlan($shopUser, 'SUB_dp_sync', now()->addMonth());

        $shopUser->refresh();
        $this->assertSame('08099990000', $shopUser->whatsapp_number);
        $this->assertSame('@syncshop', $shopUser->instagram_handle);
        $this->assertSame('Paul Hall', $shopUser->campus_zone);
        $this->assertSame('058', $shopUser->bank_code);
        $this->assertSame('0123456789', $shopUser->account_number);
        $this->assertSame('ACCT_sync123', $shopUser->paystack_subaccount_code);
        $this->assertTrue((bool) $shopUser->accepts_online_payment);

        // Direct Plus -> Shop Basic
        $directUser = $this->makeUser('vendor', [
            'telegram_handle' => '@directtg',
            'pickup_location' => 'John Hall Gate',
            'bank_code' => '044',
            'bank_name' => 'Access Bank',
            'account_number' => '9876543210',
            'account_name' => 'Direct Seller',
            'paystack_subaccount_code' => 'ACCT_direct456',
            'accepts_online_payment' => true,
            'offers_pickup' => true,
        ]);

        $newStore = Store::create([
            'user_id' => $directUser->id,
            'name' => 'New Shop From Direct',
            'slug' => 'new-shop-direct-' . Str::lower(Str::random(5)),
            'category' => 'Hostel & Essentials',
            'billing_tier' => 'basic',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
            'telegram_handle' => '@customshoptg', // explicitly set on store -> must NOT be overwritten
        ]);

        $lifecycle->activatePlan($directUser, 'basic', 'SUB_basic_sync', now()->addMonth());

        $newStore->refresh();
        $this->assertSame('@customshoptg', $newStore->telegram_handle);
        $this->assertSame('John Hall Gate', $newStore->pickup_location);
        $this->assertSame('044', $newStore->bank_code);
        $this->assertSame('9876543210', $newStore->account_number);
        $this->assertSame('ACCT_direct456', $newStore->paystack_subaccount_code);
        $this->assertTrue((bool) $newStore->accepts_online_payment);
        $this->assertTrue((bool) $newStore->offers_pickup);
    }

    public function test_after_shop_pro_promo_ends_choosing_direct_free_syncs_shared_details_and_preserves_archive(): void
    {
        $user = $this->makeUser('vendor', [
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_code' => 'TRIAL-99',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->subHour(),
        ]);

        $store = Store::create([
            'user_id' => $user->id,
            'name' => 'Promo Shop',
            'slug' => 'promo-shop-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
            'whatsapp_number' => '08055556666',
            'pickup_location' => 'Peter Hall',
            'bank_code' => '058',
            'bank_name' => 'GTBank',
            'account_number' => '0223344556',
            'account_name' => 'Promo Seller',
            'paystack_subaccount_code' => 'ACCT_promo_end',
            'accepts_online_payment' => true,
            'announcement_banner' => 'Promo only banner',
        ]);

        $product = Product::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'name' => 'Promo Cap',
            'slug' => 'promo-cap-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'price' => 5000,
            'stock' => 10,
            'is_preorder' => true,
            'preorder_date' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        $lifecycle->processExpirations();

        // After Shop Pro promo ends, user opts for Direct Free instead of renewing Shop Pro.
        $this->actingAs($user->fresh())
            ->post('/seller-plan', [
                'tier' => 'direct_free',
                'source' => 'sell',
            ])
            ->assertRedirect(route('sell.index'));

        $user->refresh();
        $store->refresh();
        $product->refresh();

        $this->assertSame('free', $user->direct_tier);
        $this->assertSame('08055556666', $user->whatsapp_number);
        $this->assertSame('Peter Hall', $user->pickup_location);
        $this->assertSame('058', $user->bank_code);
        $this->assertSame('0223344556', $user->account_number);
        $this->assertSame('ACCT_promo_end', $user->paystack_subaccount_code);
        $this->assertTrue((bool) $user->accepts_online_payment);

        // Shop Pro-only details remain safely archived in case they return later.
        $this->assertSame('Promo only banner', $store->archived_pro_design['announcement_banner'] ?? null);
        $this->assertArrayHasKey((string) $product->id, $store->archived_pro_design['preorders'] ?? []);
    }

    public function test_after_direct_plus_promo_ends_choosing_direct_free_archives_features_and_new_shop_prefills_shared_details(): void
    {
        $user = $this->makeUser('vendor', [
            'direct_tier' => 'plus',
            'direct_paystack_subscription_code' => 'TRIAL-101',
            'direct_paystack_subscription_status' => 'grace_period',
            'direct_subscription_grace_ends_at' => now()->addDays(5),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now()->subDays(14),
            'direct_verification_expires_at' => now()->addMonths(11),
            'whatsapp_number' => '08077778888',
            'instagram_handle' => '@dp_seller',
            'campus_zone' => 'Mary Hall',
            'bank_code' => '044',
            'bank_name' => 'Access Bank',
            'account_number' => '1122334455',
            'account_name' => 'DP Seller',
            'paystack_subaccount_code' => 'ACCT_dp_end',
            'accepts_online_payment' => true,
        ]);

        $standalone = Product::create([
            'store_id' => null,
            'user_id' => $user->id,
            'name' => 'Direct Preorder Item',
            'slug' => 'dp-preorder-' . Str::lower(Str::random(5)),
            'category' => 'Tech & Gadgets',
            'price' => 25000,
            'stock' => 2,
            'is_preorder' => true,
            'preorder_date' => now()->addDays(14)->toDateString(),
            'is_active' => true,
        ]);

        // Explicitly opting for Direct Free after the promo ended archives Direct Plus-only features.
        $this->actingAs($user)
            ->post('/seller-plan', [
                'tier' => 'direct_free',
                'source' => 'sell',
            ])
            ->assertRedirect(route('sell.index'));

        $user->refresh();
        $standalone->refresh();
        $this->assertSame('free', $user->direct_tier);
        $this->assertSame('pending', $user->direct_verification_status);
        $this->assertFalse((bool) $standalone->is_preorder);
        $this->assertArrayHasKey((string) $standalone->id, $user->archived_direct_features['preorders'] ?? []);

        // Now user opts for a Shop Basic plan instead -> /stores/create prefills shared Direct details!
        app(SellerSubscriptionLifecycleService::class)->activatePlan($user, 'basic', 'SUB_shop_after_dp', now()->addMonth());

        $this->actingAs($user->fresh())
            ->withSession(['shop_setup_available' => true])
            ->get('/stores/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Stores/Create')
                ->where('prefillDefaults.whatsappNumber', '08077778888')
                ->where('prefillDefaults.instagramHandle', '@dp_seller')
                ->where('prefillDefaults.campusZone', 'Mary Hall')
                ->where('prefillDefaults.bankCode', '044')
                ->where('prefillDefaults.payoutAccountLastFour', '4455'));
    }
}

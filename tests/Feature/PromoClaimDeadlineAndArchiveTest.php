<?php

namespace Tests\Feature;

use App\Models\FreeTrial;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\FreeTrialService;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PromoClaimDeadlineAndArchiveTest extends TestCase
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

    public function test_admin_validates_claim_deadline_against_start_and_end_dates(): void
    {
        $admin = $this->makeUser('admin');
        $start = now();

        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Invalid Cutoff After End',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'claim_deadline_at' => $start->copy()->addDays(20)->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addDays(14)->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('claim_deadline_at');

        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Invalid Cutoff Before Start',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => $start->copy()->addDays(2)->format('Y-m-d\TH:i'),
            'claim_deadline_at' => $start->copy()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addDays(14)->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('claim_deadline_at');

        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Valid Split Dates Launch',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'code' => 'SPLITPRO',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'claim_deadline_at' => $start->copy()->addDays(3)->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addDays(14)->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $trial = FreeTrial::query()->where('code', 'SPLITPRO')->first();
        $this->assertNotNull($trial);
        $this->assertNotNull($trial->claim_deadline_at);
        $this->assertNotNull($trial->ends_at);
    }

    public function test_claim_deadline_closes_new_claims_while_existing_users_keep_access_and_shop_data_is_archived_and_restored(): void
    {
        $admin = $this->makeUser('admin');
        $userA = $this->makeUser('customer');
        $userB = $this->makeUser('customer');

        $claimDeadline = now()->addDay()->startOfMinute();
        $promoEnd = now()->addDays(14)->startOfMinute();

        $trial = FreeTrial::create([
            'name' => 'Launch Pro Pass',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'code' => 'LAUNCHEND',
            'eligibility' => 'all',
            'duration_value' => 30,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'claim_deadline_at' => $claimDeadline,
            'ends_at' => $promoEnd,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        // Before cutoff, User A sees banner and claims; access lasts until promoEnd (not +30d).
        $trialService = app(FreeTrialService::class);
        $bannersBefore = $trialService->activeSiteBannerOffers($userB);
        $this->assertNotNull($bannersBefore['promoCodeOffer']);
        $this->assertSame('LAUNCHEND', $bannersBefore['promoCodeOffer']['code']);

        $this->actingAs($userA)
            ->post('/redeem-code', ['code' => 'LAUNCHEND'])
            ->assertRedirect();

        $userA->refresh();
        $this->assertTrue($userA->hasActiveProPlan());
        $this->assertTrue(
            $userA->paystack_subscription_next_payment_at->equalTo($promoEnd),
            'Expected campaign claimer to keep access until the promo end date.',
        );

        // User A builds a customized Pro shop with products, images, and promo tags.
        $store = Store::create([
            'user_id' => $userA->id,
            'name' => 'Campus Atelier',
            'slug' => 'campus-atelier-' . Str::lower(Str::random(5)),
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
            'accent_color' => '#D97706',
            'background_color' => '#112233',
            'surface_color' => '#223344',
            'text_color' => '#F8FAFC',
            'banner_style' => 'night',
            'layout_style' => 'menu',
            'announcement_banner' => 'Launch week drop!',
            'verification_status' => 'verified',
            'verification_expires_at' => now()->addYear(),
            'logo_path' => 'stores/logo-test.png',
            'cover_image_path' => 'stores/cover-test.png',
            'landing_card_image_path' => 'stores/card-test.png',
        ]);

        $product = Product::create([
            'store_id' => $store->id,
            'user_id' => $userA->id,
            'name' => 'Varsity Hoodie',
            'slug' => 'varsity-hoodie-' . Str::lower(Str::random(5)),
            'description' => 'Warm campus hoodie.',
            'category' => 'Apparel',
            'price' => 15000,
            'stock' => 12,
            'promo_tag' => 'LAUNCH DEAL',
            'image_path' => 'products/hoodie.png',
            'is_active' => true,
        ]);

        // Travel past claim_deadline_at (still before promoEnd).
        $this->travelTo($claimDeadline->copy()->addHours(2));

        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        $lifecycle->processExpirations();

        $trial->refresh();
        $userA->refresh();

        $this->assertSame('active', $trial->status);
        $this->assertSame('active', $trial->effectiveStatus());
        $this->assertTrue($trial->hasClaimDeadlinePassed());
        $this->assertFalse($trial->isClaimWindowOpen());

        // New users and guests cannot see the banner or claim the promo.
        $this->assertNull($trialService->activeSiteBannerOffers(null)['promoCodeOffer']);
        $this->assertNull($trialService->activeSiteBannerOffers($userB)['promoCodeOffer']);
        $this->assertSame([], $trialService->availableOffersForUser($userB));

        $this->actingAs($userB)
            ->post('/redeem-code', ['code' => 'LAUNCHEND'])
            ->assertSessionHasErrors('code');

        // User A keeps full active Pro access until promoEnd.
        $this->assertTrue($userA->hasActiveProPlan());
        $this->assertFalse($userA->isInSubscriptionGracePeriod());

        // Travel past promoEnd -> trial expires, grace period starts, Pro design is archived with zero data loss.
        $this->travelTo($promoEnd->copy()->addHour());
        $lifecycle->processExpirations();

        $trial->refresh();
        $userA->refresh();
        $store->refresh();
        $product->refresh();

        $this->assertSame('expired', $trial->status);
        $this->assertTrue($userA->isInSubscriptionGracePeriod());
        $this->assertIsArray($store->archived_pro_design);
        $this->assertSame('#112233', $store->archived_pro_design['background_color']);
        $this->assertSame('Launch week drop!', $store->archived_pro_design['announcement_banner']);
        $this->assertSame('menu', $store->archived_pro_design['layout_style']);
        $this->assertSame('verified', $store->archived_pro_design['verification_status']);
        $this->assertSame('LAUNCH DEAL', $store->archived_pro_design['promo_tags'][$product->id] ?? null);

        // Core branding and product data are preserved intact.
        $this->assertSame('stores/logo-test.png', $store->logo_path);
        $this->assertSame('stores/cover-test.png', $store->cover_image_path);
        $this->assertSame('stores/card-test.png', $store->landing_card_image_path);
        $this->assertSame('#D97706', $store->accent_color);
        $this->assertNotNull(Product::find($product->id));
        $this->assertSame('products/hoodie.png', $product->image_path);
        $this->assertNull($product->promo_tag);

        // Travel past 7-day grace window -> shop locks, archive and products still preserved.
        $this->travelTo($userA->subscription_grace_ends_at->copy()->addHour());
        $lifecycle->processExpirations();

        $userA->refresh();
        $store->refresh();
        $this->assertNotNull($store->locked_at);
        $this->assertIsArray($store->archived_pro_design);
        $this->assertNotNull(Product::find($product->id));

        // Renew User A to Pro -> shop unlocks and archived Pro design + promo tag + verification return cleanly.
        $lifecycle->activatePlan($userA, 'paid', 'SUB_renewed_pro', now()->addMonth());

        $store->refresh();
        $product->refresh();
        $this->assertNull($store->locked_at);
        $this->assertNull($store->archived_pro_design);
        $this->assertSame('paid', $store->billing_tier);
        $this->assertSame('#112233', $store->background_color);
        $this->assertSame('#223344', $store->surface_color);
        $this->assertSame('night', $store->banner_style);
        $this->assertSame('menu', $store->layout_style);
        $this->assertSame('Launch week drop!', $store->announcement_banner);
        $this->assertSame('verified', $store->verification_status);
        $this->assertSame('LAUNCH DEAL', $product->promo_tag);
    }
}

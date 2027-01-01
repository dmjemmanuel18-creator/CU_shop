<?php

namespace Tests\Feature;

use App\Models\FreeTrial;
use App\Models\FreeTrialRedemption;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PromoModuleDiscountTest extends TestCase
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

    public function test_percentage_determines_free_trial_vs_discount_and_header_tag_default_is_editable(): void
    {
        $admin = $this->makeUser('admin');

        // Validation rejects out-of-range percentages
        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Invalid Zero',
            'plan_key' => 'pro',
            'discount_percentage' => 0,
            'target_type' => 'campaign',
            'duration_value' => 7,
            'duration_unit' => 'days',
        ])->assertSessionHasErrors('discount_percentage');

        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Invalid Over 100',
            'plan_key' => 'pro',
            'discount_percentage' => 150,
            'target_type' => 'campaign',
            'duration_value' => 7,
            'duration_unit' => 'days',
        ])->assertSessionHasErrors('discount_percentage');

        // 100% promo defaults to Free trial available
        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Launch Free Trial',
            'plan_key' => 'pro',
            'discount_percentage' => 100,
            'target_type' => 'campaign',
            'code' => null,
            'duration_value' => 14,
            'duration_unit' => 'days',
        ])->assertRedirect();

        $freeTrial = FreeTrial::query()->where('name', 'Launch Free Trial')->firstOrFail();
        $this->assertTrue($freeTrial->isFreeTrial());
        $this->assertSame('Free trial available', $freeTrial->resolvedHeaderTagLabel());

        // 50% promo defaults to Promo available
        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Half Off Pro',
            'plan_key' => 'pro',
            'discount_percentage' => 50,
            'target_type' => 'campaign',
            'code' => 'HALF50',
            'duration_value' => 30,
            'duration_unit' => 'days',
        ])->assertRedirect();

        $discountPromo = FreeTrial::query()->where('code', 'HALF50')->firstOrFail();
        $this->assertFalse($discountPromo->isFreeTrial());
        $this->assertSame('Promo available', $discountPromo->resolvedHeaderTagLabel());

        // Inertia shares both with their automatic default labels for eligible non-admin users
        $shopper = $this->makeUser('vendor');
        $this->actingAs($shopper)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('promoTrialBanners.openOffer.discountPercentage', 100)
                ->where('promoTrialBanners.openOffer.isFreeTrial', true)
                ->where('promoTrialBanners.openOffer.headerTagLabel', 'Free trial available')
                ->where('promoTrialBanners.promoCodeOffer.discountPercentage', 50)
                ->where('promoTrialBanners.promoCodeOffer.isFreeTrial', false)
                ->where('promoTrialBanners.promoCodeOffer.headerTagLabel', 'Promo available')
            );

        // Admin overrides the notification label in CRUD
        $this->actingAs($admin)->put("/admin/free-trials/{$freeTrial->id}", [
            'name' => 'Launch Free Trial',
            'plan_key' => 'pro',
            'discount_percentage' => 100,
            'header_tag_label' => 'Free Pro week live!',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'status' => 'active',
            'reason' => 'Customized default notification pill label.',
        ])->assertRedirect();

        $this->assertSame('Free Pro week live!', $freeTrial->fresh()->resolvedHeaderTagLabel());

        $this->actingAs($shopper)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('promoTrialBanners.openOffer.headerTagLabel', 'Free Pro week live!')
            );
    }

    public function test_discount_promo_applies_percentage_to_next_subscription_and_can_be_revoked(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        $promo = FreeTrial::create([
            'name' => 'Save 40% Pro',
            'plan_key' => 'pro',
            'discount_percentage' => 40,
            'target_type' => 'campaign',
            'code' => 'SAVE40',
            'eligibility' => 'all',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(10),
            'status' => 'active',
            'notify_user' => true,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($customer)
            ->post('/redeem-code', ['code' => 'SAVE40'])
            ->assertRedirect(route('seller-plan.show'));

        $customer->refresh();
        $this->assertSame(40, (int) $customer->next_subscription_discount_percent);
        $this->assertSame('customer', $customer->role);
        $this->assertFalse($customer->hasActiveProPlan());

        $redemption = FreeTrialRedemption::query()
            ->where('free_trial_id', $promo->id)
            ->where('user_id', $customer->id)
            ->firstOrFail();
        $this->assertSame(40, (int) $redemption->discount_percentage);

        $this->assertTrue(
            UserNotification::query()
                ->where('user_id', $customer->id)
                ->where('type', 'promo_discount_applied')
                ->exists()
        );

        // Revoking removes the discount cleanly
        $this->actingAs($admin)
            ->post("/admin/free-trial-redemptions/{$redemption->id}/revoke", [
                'reason' => 'Revoking test discount.',
            ])
            ->assertRedirect();

        $this->assertSame(0, (int) $customer->fresh()->next_subscription_discount_percent);
    }

    public function test_multi_plan_promo_supports_choosing_any_eligible_plan_and_blocks_ineligible_plans(): void
    {
        $admin = $this->makeUser('admin');
        $userA = $this->makeUser('customer');
        $userB = $this->makeUser('customer');

        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Shop Basic or Pro Trial',
            'applicable_plans' => ['basic', 'pro'],
            'discount_percentage' => 100,
            'target_type' => 'campaign',
            'code' => 'SHOPS14',
            'duration_value' => 14,
            'duration_unit' => 'days',
        ])->assertRedirect();

        $trial = FreeTrial::query()->where('code', 'SHOPS14')->firstOrFail();
        $this->assertTrue($trial->isMultiPlan());
        $this->assertSame(['basic', 'pro'], $trial->planKeys());
        $this->assertSame('Shop Basic & Shop Pro', $trial->planLabel());

        // Submitting multi-plan code without plan_key prompts user to pick a plan
        $this->actingAs($userA)
            ->post('/redeem-code', ['code' => 'SHOPS14'])
            ->assertRedirect()
            ->assertSessionHas('choose_promo_plan');

        // Choosing an ineligible plan (direct_plus) is rejected
        $this->actingAs($userA)
            ->post('/redeem-code', ['code' => 'SHOPS14', 'plan_key' => 'direct_plus'])
            ->assertSessionHasErrors('code');

        // User A chooses Shop Basic
        $this->actingAs($userA)
            ->post('/redeem-code', ['code' => 'SHOPS14', 'plan_key' => 'basic'])
            ->assertRedirect(route('stores.create'));
        $this->assertTrue($userA->fresh()->hasActiveBasicPlan());
        $this->assertFalse($userA->fresh()->hasActiveProPlan());

        // User B chooses Shop Pro from the same promo
        $this->actingAs($userB)
            ->post('/redeem-code', ['code' => 'SHOPS14', 'plan_key' => 'pro'])
            ->assertRedirect(route('stores.create'));
        $this->assertTrue($userB->fresh()->hasActiveProPlan());
    }

    public function test_discount_promo_is_plan_scoped_and_not_treated_as_active_free_trial(): void
    {
        $user = $this->makeUser('customer');
        $admin = $this->makeUser('admin');

        $trial = FreeTrial::create([
            'name' => 'Basic Half Off',
            'plan_key' => 'basic',
            'applicable_plans' => ['basic'],
            'discount_percentage' => 50,
            'target_type' => 'campaign',
            'code' => 'BASIC50ONLY',
            'eligibility' => 'all',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(14),
            'status' => 'active',
            'notify_user' => false,
        ]);

        $this->assertFalse($trial->isClaimableBy($admin));

        $service = app(\App\Services\FreeTrialService::class);
        $service->activateForUser($trial, $user, selectedPlanKey: 'basic');

        $freshUser = $user->fresh();
        $this->assertSame(50, $freshUser->nonReferralPromoDiscountPercent('basic'));
        $this->assertSame(0, $freshUser->nonReferralPromoDiscountPercent('pro'));
        $this->assertSame(0, $freshUser->nonReferralPromoDiscountPercent('direct_plus'));
        $this->assertNull($service->activeRedemptionForUser($freshUser));
    }
}

<?php

namespace Tests\Feature;

use App\Models\PlanBenefit;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreBenefitOverride;
use App\Models\User;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanBenefitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_crud_global_plan_benefits_and_protect_core_benefits(): void
    {
        $admin = $this->verifiedUser([
            'name' => 'Benefits Admin',
            'email' => 'benefits.admin@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $vendor = $this->verifiedUser([
            'name' => 'Vendor',
            'email' => 'vendor.benefits@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $this->actingAs($vendor)->get('/admin/benefits')->assertForbidden();

        $this->actingAs($admin)->get('/admin/benefits')->assertOk();
        $this->assertDatabaseHas('plan_benefits', ['key' => 'listing_limit']);

        $this->actingAs($admin)->post('/admin/benefits', [
            'key' => 'priority_support',
            'name' => 'Priority WhatsApp Support',
            'description' => 'Dedicated seller support queue',
            'value_type' => 'boolean',
            'free_value' => 'false',
            'paid_value' => 'true',
            'sort_order' => 10,
            'is_active' => true,
            'reason' => 'Add Pro support perk',
        ])->assertRedirect();

        $custom = PlanBenefit::where('key', 'priority_support')->firstOrFail();
        $this->assertTrue($custom->is_customized);

        $this->actingAs($admin)->put("/admin/benefits/{$custom->id}", [
            'name' => '24/7 Priority Support',
            'description' => 'Updated perk label',
            'value_type' => 'boolean',
            'free_value' => 'false',
            'paid_value' => 'true',
            'sort_order' => 10,
            'is_active' => true,
            'reason' => 'Clarify support hours',
        ])->assertRedirect();

        $this->assertSame('24/7 Priority Support', $custom->fresh()->name);

        $core = PlanBenefit::where('key', 'listing_limit')->firstOrFail();
        $this->actingAs($admin)->delete("/admin/benefits/{$core->id}", [
            'reason' => 'Attempt delete core',
        ])->assertSessionHasErrors('reason');

        $this->actingAs($admin)->delete("/admin/benefits/{$custom->id}", [
            'reason' => 'Retire custom perk',
        ])->assertRedirect();

        $this->assertDatabaseMissing('plan_benefits', ['id' => $custom->id]);
    }

    public function test_admin_can_override_benefits_for_specific_shops_and_enforce_live(): void
    {
        $admin = $this->verifiedUser([
            'name' => 'Override Admin',
            'email' => 'override.admin@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Free Seller',
            'email' => 'free.seller@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $freeStore = Store::create([
            'user_id' => $seller->id,
            'name' => 'Special Free Shop',
            'slug' => 'special-free-shop',
            'whatsapp_number' => '+2348011122233',
            'category' => 'Apparel',
            'billing_tier' => 'free',
            'paystack_subaccount_code' => 'ACCT_free_123',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->get('/admin/benefits')->assertOk();

        $commissionBenefit = PlanBenefit::where('key', 'commission_percentage')->firstOrFail();
        $promoBenefit = PlanBenefit::where('key', 'promo_tags')->firstOrFail();
        $verifyBenefit = PlanBenefit::where('key', 'shop_verification')->firstOrFail();

        // Grant special 5% commission, promo tags, and shop verification to this specific free shop.
        $this->actingAs($admin)->post('/admin/store-benefits', [
            'store_id' => $freeStore->id,
            'plan_benefit_id' => $commissionBenefit->id,
            'value' => '5',
            'note' => 'Campus partner rate',
            'reason' => 'Partner commission discount',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/store-benefits', [
            'store_id' => $freeStore->id,
            'plan_benefit_id' => $promoBenefit->id,
            'value' => 'true',
            'reason' => 'Enable promo tags for launch partner',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/store-benefits', [
            'store_id' => $freeStore->id,
            'plan_benefit_id' => $verifyBenefit->id,
            'value' => 'true',
            'reason' => 'Allow verification without paid plan',
        ])->assertRedirect();

        $this->assertEquals(5.0, app(PaystackService::class)->checkoutCommissionPercentage($freeStore));
        $this->assertTrue(app(PlanBenefitService::class)->hasPromoTags($freeStore));
        $this->assertTrue(app(PlanBenefitService::class)->hasShopVerification($freeStore));

        // Product creation with promo_tag now succeeds for this free shop.
        $this->actingAs($seller)->postJson("/seller-admin/stores/{$freeStore->slug}/products", [
            'name' => 'Partner Hoodie',
            'price' => 5000,
            'stock' => 4,
            'promo_tag' => 'Partner Pick',
            'is_active' => true,
        ])->assertCreated();

        $this->assertDatabaseHas('products', ['store_id' => $freeStore->id, 'promo_tag' => 'Partner Pick']);

        // Removing the commission override reverts the shop back to the Free tier rate.
        $override = StoreBenefitOverride::where('store_id', $freeStore->id)
            ->where('plan_benefit_id', $commissionBenefit->id)
            ->firstOrFail();

        $this->actingAs($admin)->delete("/admin/store-benefits/{$override->id}", [
            'reason' => 'Partnership ended',
        ])->assertRedirect();

        $this->assertEquals(
            (float) config('paystack.tier_commission_percentages.free'),
            app(PaystackService::class)->checkoutCommissionPercentage($freeStore),
        );
    }
}

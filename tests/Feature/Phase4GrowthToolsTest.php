<?php

namespace Tests\Feature;

use App\Models\FreeTrial;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FreeTrialService;
use App\Services\PaystackService;
use App\Services\ReferralService;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase4GrowthToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_csv_export_and_import_respects_plan_limits_and_upserts(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Bulk Pro Owner',
            'email' => 'bulk-pro@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'Bulk Mart',
            'slug' => 'bulk-mart',
            'whatsapp_number' => '08011112222',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $existing = Product::create([
            'store_id' => $store->id,
            'name' => 'Old Cap',
            'slug' => 'old-cap',
            'price' => 3000,
            'stock' => 2,
            'is_active' => true,
        ]);

        // Export CSV returns 200 with CSV header and existing product.
        $exportResponse = $this->actingAs($owner)
            ->get("/seller-admin/stores/{$store->slug}/products/export.csv")
            ->assertOk();
        $csvContent = $exportResponse->streamedContent();
        $this->assertStringContainsString('slug,name,subcategory,price,stock', $csvContent);
        $this->assertStringContainsString('old-cap', $csvContent);

        // Import CSV updates existing row by slug and creates a new product.
        $uploadCsv = "slug,name,subcategory,price,stock,description,active\n"
            . "old-cap,Updated Cap,,4500,8,Fresh batch,yes\n"
            . ",New Jacket,,18000,5,Warm hoodie,yes\n";
        $file = UploadedFile::fake()->createWithContent('products.csv', $uploadCsv);

        $this->actingAs($owner)
            ->post("/seller-admin/stores/{$store->slug}/products/import-csv", [
                'csv_file' => $file,
            ])
            ->assertRedirect("/seller-admin/products?store={$store->slug}");

        $existing->refresh();
        $this->assertSame('Updated Cap', $existing->name);
        $this->assertSame(4500.0, (float) $existing->price);
        $this->assertSame(8, $existing->stock);

        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'name' => 'New Jacket',
            'stock' => 5,
        ]);
    }

    public function test_scheduled_flash_sale_computes_effective_price_and_auto_clears_when_expired(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Flash Pro Owner',
            'email' => 'flash-pro@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'Flash Shop',
            'slug' => 'flash-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Food',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $activePromo = Product::create([
            'store_id' => $store->id,
            'name' => 'Shawarma Special',
            'slug' => 'shawarma-special',
            'price' => 4000,
            'promo_price' => 3000,
            'promo_tag' => 'Flash Sale',
            'promo_starts_at' => now()->subHour(),
            'promo_ends_at' => now()->addHours(2),
            'stock' => 10,
            'is_active' => true,
        ]);

        $expiredPromo = Product::create([
            'store_id' => $store->id,
            'name' => 'Old Promo Burger',
            'slug' => 'old-promo-burger',
            'price' => 5000,
            'promo_price' => 3500,
            'promo_tag' => 'Weekend Deal',
            'promo_starts_at' => now()->subDays(2),
            'promo_ends_at' => now()->subMinute(),
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->assertTrue($activePromo->isPromoActive());
        $this->assertSame(3000.0, $activePromo->effectivePrice());
        $this->assertSame('Flash Sale', $activePromo->activePromoTag());

        $this->assertFalse($expiredPromo->isPromoActive());
        $this->assertSame(5000.0, $expiredPromo->effectivePrice());
        $this->assertNull($expiredPromo->activePromoTag());

        $summary = app(SellerSubscriptionLifecycleService::class)->processExpirations();
        $this->assertSame(1, $summary['expired_promos_cleared']);

        $expiredPromo->refresh();
        $this->assertNull($expiredPromo->promo_tag);
        $this->assertNull($expiredPromo->promo_price);
        $this->assertNull($expiredPromo->promo_ends_at);
        $this->assertSame('Flash Sale', $activePromo->fresh()->promo_tag);
    }

    public function test_referral_rewards_grant_commission_free_week_to_free_users_and_50_percent_off_to_paid_members(): void
    {
        $freeBuyer = $this->verifiedUser([
            'name' => 'Free Referrer',
            'email' => 'free-ref@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $freeCode = $freeBuyer->ensureReferralCode();

        $paidSeller = $this->verifiedUser([
            'name' => 'Paid Referrer',
            'email' => 'paid-ref@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);
        $paidCode = $paidSeller->ensureReferralCode();

        // New signup attributed to Free referrer
        $newUserA = User::create([
            'name' => 'Friend A',
            'email' => 'friend-a@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $referrals = app(ReferralService::class);
        $refA = $referrals->attributeSignup($newUserA, $freeCode);
        $this->assertNotNull($refA);
        $this->assertSame('pending', $refA->status);

        $referrals->qualifyAndRewardForUser($newUserA, 'Email verified');
        $freeBuyer->refresh();
        $this->assertTrue($freeBuyer->hasActiveCommissionFreeWeek());
        $this->assertSame('commission_free_week', $refA->fresh()->reward_type);

        // Commission-free week waives buyer half of Paystack commission without hurting seller.
        $store = Store::create([
            'user_id' => $paidSeller->id,
            'name' => 'Ref Test Shop',
            'slug' => 'ref-test-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'paystack_subaccount_code' => 'ACCT_test123',
            'status' => 'active',
            'is_active' => true,
        ]);

        $paystack = app(PaystackService::class);
        $this->assertSame(10000.0, $paystack->customerTotal(10000.0, $store, $freeBuyer));

        // New signup attributed to Paid plan member gets 50% off next subscription payment.
        $newUserB = User::create([
            'name' => 'Friend B',
            'email' => 'friend-b@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $refB = $referrals->attributeSignup($newUserB, $paidCode);
        $referrals->qualifyAndRewardForUser($newUserB, 'Email verified');

        $paidSeller->refresh();
        $this->assertSame(50, $paidSeller->next_subscription_discount_percent);
        $this->assertSame('subscription_50_off', $refB->fresh()->reward_type);

        // Platform admin referrals page renders stats & ambassador leaderboard.
        $admin = $this->verifiedUser([
            'name' => 'Platform Admin',
            'email' => 'ref-admin@cushop.edu',
            'role' => 'admin',
            'password' => 'password123',
        ]);

        $this->actingAs($admin)
            ->get('/admin/referrals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Referrals')
                ->where('stats.total', 2)
                ->where('stats.rewarded', 2)
                ->where('stats.commissionFreeRewards', 1)
                ->where('stats.subscriptionDiscountRewards', 1));

        // Referral cap: freeBuyer already has 1 rewarded referral; 2 more succeed, 4th is blocked.
        for ($i = 2; $i <= 3; $i++) {
            $friend = User::create([
                'name' => "Friend Extra {$i}",
                'email' => "friend-extra-{$i}@cushop.edu",
                'role' => 'customer',
                'password' => 'password123',
            ]);
            $ref = $referrals->attributeSignup($friend, $freeCode);
            $this->assertNotNull($ref);
            $referrals->qualifyAndRewardForUser($friend, 'Email verified');
        }

        $this->assertSame(3, $freeBuyer->referralsMade()->where('status', 'rewarded')->count());

        $fourthFriend = User::create([
            'name' => 'Friend Fourth',
            'email' => 'friend-fourth@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $this->assertNull($referrals->attributeSignup($fourthFriend, $freeCode));
    }

    public function test_referral_credits_queue_across_trials_and_auto_renewals_with_three_use_cap_and_updated_notices(): void
    {
        config([
            'paystack.secret_key' => 'sk_test_referral_auto',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.pro_plan_code' => 'PLN_pro_test',
            'paystack.pro_plan_price' => 5000,
        ]);

        // Referrer starts on a 100% Free Trial (Shop Pro).
        $referrer = $this->verifiedUser([
            'name' => 'Trial Referrer',
            'email' => 'trial-referrer@cushop.edu',
            'role' => 'vendor',
            'password' => 'password123',
        ]);
        $refCode = $referrer->ensureReferralCode();

        $trial = FreeTrial::create([
            'name' => 'Launch Free Trial',
            'target_type' => 'campaign',
            'plan_key' => 'pro',
            'discount_percentage' => 100,
            'duration_value' => 14,
            'duration_unit' => 'days',
            'status' => 'active',
            'eligibility' => 'all',
            'notify_user' => false,
        ]);
        app(FreeTrialService::class)->activateForUser($trial, $referrer);

        $referrer->refresh();
        $this->assertTrue($referrer->hasActiveProPlan());
        $this->assertTrue($referrer->hasActivePromoOrTrial());

        $referrals = app(ReferralService::class);

        // Two friends use referrer's code in quick succession while referrer is on a free trial.
        $friend1 = User::create(['name' => 'Buddy One', 'email' => 'buddy1@cushop.edu', 'role' => 'customer', 'password' => 'password123']);
        $friend2 = User::create(['name' => 'Buddy Two', 'email' => 'buddy2@cushop.edu', 'role' => 'customer', 'password' => 'password123']);

        $referrals->attributeSignup($friend1, $refCode);
        $referrals->qualifyAndRewardForUser($friend1, 'Verified');
        $referrer->refresh();

        $this->assertSame(1, $referrer->referral_discount_credits);
        $this->assertSame(0, $friend1->fresh()->referral_discount_credits); // Referrer gets reward, not friend
        $notif1 = UserNotification::where('user_id', $referrer->id)->where('type', 'referral.rewarded')->latest('id')->first();
        $this->assertNotNull($notif1);
        $this->assertStringContainsString('50% off', $notif1->title);
        $this->assertStringContainsString('after your current trial/promo', $notif1->body);

        $referrals->attributeSignup($friend2, $refCode);
        $referrals->qualifyAndRewardForUser($friend2, 'Verified');
        $referrer->refresh();

        $this->assertSame(2, $referrer->referral_discount_credits);
        $notif2 = UserNotification::where('user_id', $referrer->id)->where('type', 'referral.rewarded')->latest('id')->first();
        $this->assertStringContainsString('2 due payments at 50% off', $notif2->title);
        $this->assertStringContainsString('next 2 due full subscription payments', $notif2->body);

        // Extending or activating another free trial does NOT wipe queued referral credits!
        $trial2 = FreeTrial::create([
            'name' => 'Bonus Follow-up Trial',
            'target_type' => 'campaign',
            'plan_key' => 'pro',
            'discount_percentage' => 100,
            'duration_value' => 7,
            'duration_unit' => 'days',
            'status' => 'active',
            'eligibility' => 'all',
            'notify_user' => false,
        ]);
        app(FreeTrialService::class)->activateForUser($trial2, $referrer);
        $this->assertSame(2, $referrer->fresh()->referral_discount_credits);

        // Referrer transitions to auto-renewing Pro plan with a saved reusable card authorization and due date now.
        $referrer->forceFill([
            'paystack_subscription_code' => 'REF-AUTO-' . $referrer->id,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->subMinute(),
            'paystack_authorization_code' => 'AUTH_reusable_test',
            'paystack_auto_renew' => true,
        ])->save();

        Http::fake([
            'https://api.paystack.co/transaction/charge_authorization' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 250000, // 50% of ₦5,000 in kobo
                    'authorization' => [
                        'authorization_code' => 'AUTH_reusable_test',
                        'reusable' => true,
                    ],
                ],
            ], 200),
            'https://api.paystack.co/subscription' => Http::response([
                'status' => true,
                'data' => [
                    'subscription_code' => 'SUB_restored_123',
                ],
            ], 200),
        ]);

        $lifecycle = app(SellerSubscriptionLifecycleService::class);

        // 1st due auto-renewal: charges 50% off (250000 kobo), decrements credits 2 -> 1, notifies remaining credit.
        $summary1 = $lifecycle->processExpirations();
        $this->assertSame(1, $summary1['auto_renewed']);
        $referrer->refresh();
        $this->assertSame(1, $referrer->referral_discount_credits);
        $this->assertSame(50, $referrer->next_subscription_discount_percent);
        $this->assertTrue($referrer->paystack_subscription_next_payment_at->isFuture());

        $autoNotif1 = UserNotification::where('user_id', $referrer->id)->where('type', 'subscription_auto_renewed_discount')->latest('id')->first();
        $this->assertNotNull($autoNotif1);
        $this->assertStringContainsString('50% off', $autoNotif1->title);
        $this->assertStringContainsString('1 referral reward queued', $autoNotif1->body);

        // 2nd due auto-renewal: charges 50% off again, decrements credits 1 -> 0, restores Paystack recurring SUB_restored_123.
        $referrer->forceFill(['paystack_subscription_next_payment_at' => now()->subMinute()])->save();
        $summary2 = $lifecycle->processExpirations();
        $this->assertSame(1, $summary2['auto_renewed']);
        $referrer->refresh();
        $this->assertSame(0, $referrer->referral_discount_credits);
        $this->assertSame(0, $referrer->next_subscription_discount_percent);
        $this->assertSame('SUB_restored_123', $referrer->paystack_subscription_code);

        // 3rd friend succeeds (reaches 3/3 cap); 4th friend is rejected by validateCode and attributeSignup!
        $friend3 = User::create(['name' => 'Buddy Three', 'email' => 'buddy3@cushop.edu', 'role' => 'customer', 'password' => 'password123']);
        $referrals->attributeSignup($friend3, $refCode);
        $referrals->qualifyAndRewardForUser($friend3, 'Verified');
        $referrer->refresh();
        $this->assertSame(1, $referrer->referral_discount_credits);
        $this->assertSame(3, $referrer->referralsMade()->where('status', 'rewarded')->count());

        $this->assertNotNull($referrals->validateCode($refCode));
        $friend4 = User::create(['name' => 'Buddy Four', 'email' => 'buddy4@cushop.edu', 'role' => 'customer', 'password' => 'password123']);
        $this->assertNull($referrals->attributeSignup($friend4, $refCode));
    }
}

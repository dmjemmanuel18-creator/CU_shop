<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DirectSellerPlanFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_exposes_direct_free_and_plus_tiers_and_routes_after_email_activation(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.direct_free_product_limit' => 10,
            'paystack.direct_free_commission_percentage' => 20,
            'paystack.direct_plus_commission_percentage' => 15,
            'paystack.direct_plus_plan_code' => 'PLN_direct_plus_live',
            'paystack.direct_plus_plan_price' => 2000,
        ]);

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('sellerPlans.direct.free.price', 0)
                ->where('sellerPlans.direct.free.listingLimit', 10)
                ->where('sellerPlans.direct.free.commissionPercentage', 20)
                ->has('sellerPlans.direct.free.benefits', 5)
                ->where('sellerPlans.direct.plus.price', 2000)
                ->where('sellerPlans.direct.plus.commissionPercentage', 15)
                ->where('sellerPlans.direct.plus.available', true)
                ->has('sellerPlans.direct.plus.benefits', 5));

        // 1) Selecting Direct Free on signup lands on /sell after email activation
        $this->post('/register', [
            'role' => 'vendor',
            'open_shop' => false,
            'selected_plan' => 'direct_free',
            'name' => 'Free Direct Signup',
            'email' => 'free-direct-signup@cushop.edu',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $freeUser = User::where('email', 'free-direct-signup@cushop.edu')->firstOrFail();
        $freeVerifyUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $freeUser->id,
            'hash' => sha1($freeUser->getEmailForVerification()),
        ]);

        $this->get($freeVerifyUrl)->assertRedirect(route('sell.index'));
        auth()->logout();

        // 2) Selecting Direct Plus on signup lands on /seller-plan?mode=direct after email activation
        $this->post('/register', [
            'role' => 'vendor',
            'open_shop' => false,
            'selected_plan' => 'direct_plus',
            'name' => 'Plus Direct Signup',
            'email' => 'plus-direct-signup@cushop.edu',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $plusUser = User::where('email', 'plus-direct-signup@cushop.edu')->firstOrFail();
        $plusVerifyUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $plusUser->id,
            'hash' => sha1($plusUser->getEmailForVerification()),
        ]);

        $this->get($plusVerifyUrl)->assertRedirect(route('seller-plan.show', [
            'mode' => 'direct',
            'from' => 'signup',
            'selected' => 'plus',
        ]));
    }

    public function test_direct_plus_paystack_checkout_and_callback_activates_plus_plan(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.direct_plus_plan_code' => 'PLN_direct_plus_2000',
            'paystack.direct_plus_plan_price' => 2000,
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Direct Checkout Seller',
            'email' => 'direct-checkout@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'free',
            'password' => 'password123',
        ]);

        $this->actingAs($seller)
            ->get('/seller-plan?mode=direct&from=sell')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/SellerPlan')
                ->where('mode', 'direct')
                ->where('directCurrentTier', 'free')
                ->where('directPlusPrice', 2000)
                ->where('directPlusAvailable', true));

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/direct-plus-pay'],
            ]),
        ]);

        $this->actingAs($seller)
            ->post('/seller-plan', ['tier' => 'direct_plus', 'source' => 'sell'])
            ->assertRedirect('https://checkout.paystack.com/direct-plus-pay');

        Http::assertSent(fn (HttpClientRequest $req) => str_ends_with($req->url(), '/transaction/initialize')
            && $req['plan'] === 'PLN_direct_plus_2000'
            && (int) $req['amount'] === 200000
            && ($req['metadata']['seller_plan'] ?? null) === 'direct_plus');

        $reference = (string) $seller->fresh()->direct_paystack_pending_plan_reference;
        $this->assertStringStartsWith('CS-DPLUS-', $reference);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $reference,
                    'currency' => 'NGN',
                    'amount' => 200000,
                    'plan_object' => ['plan_code' => 'PLN_direct_plus_2000'],
                    'customer' => ['email' => $seller->email],
                    'metadata' => [
                        'seller_plan' => 'direct_plus',
                        'seller_user_id' => $seller->id,
                        'source' => 'sell',
                    ],
                    'subscription' => [
                        'subscription_code' => 'SUB_direct_plus_active',
                        'next_payment_date' => now()->addMonth()->toIso8601String(),
                    ],
                ],
            ]),
        ]);

        $this->actingAs($seller)
            ->get(route('seller-plan.callback', ['reference' => $reference]))
            ->assertRedirect(route('sell.index'));

        $seller->refresh();
        $this->assertSame('plus', $seller->direct_tier);
        $this->assertSame('active', $seller->direct_paystack_subscription_status);
        $this->assertSame('SUB_direct_plus_active', $seller->direct_paystack_subscription_code);
        $this->assertNull($seller->direct_paystack_pending_plan_reference);
        $this->assertTrue($seller->hasActiveDirectPlusPlan());
        $this->assertNull($seller->directListingLimit());
    }

    public function test_direct_plus_missed_payment_gives_seven_day_grace_then_reverts_to_free_and_restores_verification_on_renewal(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.webhook_secret' => '',
            'paystack.direct_plus_plan_code' => 'PLN_direct_plus_2000',
            'paystack.direct_free_product_limit' => 2,
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Grace Direct Seller',
            'email' => 'grace-direct@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_code' => 'SUB_direct_grace',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now()->subDays(10),
            'password' => 'password123',
        ]);

        foreach (['Alpha Item', 'Beta Item', 'Gamma Item'] as $idx => $name) {
            Product::create([
                'store_id' => null,
                'user_id' => $seller->id,
                'name' => $name,
                'slug' => 'grace-item-' . $idx,
                'category' => Store::CATEGORIES[3],
                'price' => 3000,
                'stock' => 4,
                'is_active' => true,
            ]);
        }

        // 1) Paystack invoice.payment_failed webhook starts the 7-day Direct Plus grace period
        $rawPayload = json_encode([
            'event' => 'invoice.payment_failed',
            'data' => [
                'plan_code' => 'PLN_direct_plus_2000',
                'subscription_code' => 'SUB_direct_grace',
                'customer' => ['email' => $seller->email],
            ],
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha512', $rawPayload, 'paystack-test-secret');

        $this->call('POST', '/payments/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ], $rawPayload)->assertOk()->assertJson(['received' => true]);

        $seller->refresh();
        $this->assertTrue($seller->isInDirectGracePeriod());
        $this->assertTrue($seller->hasActiveDirectPlusPlan());
        $this->assertTrue($seller->isDirectVerified());
        $this->assertTrue(
            UserNotification::where('user_id', $seller->id)
                ->where('type', 'direct_subscription_grace_warning')
                ->exists()
        );

        $this->actingAs($seller)
            ->get('/sell')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Selling/Index')
                ->where('directPlan.tier', 'plus')
                ->where('directPlan.grace.daysRemaining', 7));

        // 2) After 7 days without renewal, seller reverts to Direct Free, verified badge pauses, existing 3 items stay live, 4th item blocked
        $this->travel(8)->days();
        $this->artisan('seller-plans:expire')->assertExitCode(0);

        $seller->refresh();
        $this->assertFalse($seller->isInDirectGracePeriod());
        $this->assertFalse($seller->hasActiveDirectPlusPlan());
        $this->assertSame('free', $seller->direct_tier);
        $this->assertSame('expired', $seller->direct_paystack_subscription_status);
        $this->assertSame('pending', $seller->direct_verification_status);
        $this->assertNotNull($seller->direct_verified_at);
        $this->assertFalse($seller->isDirectVerified());
        $this->assertSame(3, Product::whereNull('store_id')->where('user_id', $seller->id)->where('is_active', true)->count());

        $this->actingAs($seller)
            ->from('/sell')
            ->post('/sell/products', [
                'name' => 'Fourth Blocked Item',
                'category' => Store::CATEGORIES[3],
                'price' => 2000,
                'stock' => 2,
            ])
            ->assertSessionHasErrors('listing_limit');

        // 3) Renewing Direct Plus restores Plus tier and automatically restores the paused Verified badge
        app(SellerSubscriptionLifecycleService::class)->activateDirectPlusPlan($seller, 'SUB_direct_renewed', now()->addMonth());

        $seller->refresh();
        $this->assertSame('plus', $seller->direct_tier);
        $this->assertSame('active', $seller->direct_paystack_subscription_status);
        $this->assertSame('verified', $seller->direct_verification_status);
        $this->assertTrue($seller->isDirectVerified());
        $this->assertNull($seller->directListingLimit());
    }

    public function test_direct_seller_verification_is_plus_only_and_surfaces_verified_badge_across_marketplace(): void
    {
        Storage::fake('local');

        $freeSeller = $this->verifiedUser([
            'name' => 'Free Direct Unverified',
            'email' => 'free-verify@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'free',
            'password' => 'password123',
        ]);

        // Free direct sellers cannot submit verification
        $this->actingAs($freeSeller)
            ->from('/sell')
            ->post('/sell/verification', [
                'method' => 'student_email',
                'student_email' => 'free@stu.cu.edu.ng',
            ])
            ->assertSessionHasErrors('verification');

        $this->assertSame(0, StoreVerificationRequest::whereNull('store_id')->where('user_id', $freeSeller->id)->count());

        // Upgrade to Direct Plus and list a standalone item
        $plusSeller = $this->verifiedUser([
            'name' => 'Plus Verified Direct',
            'email' => 'plus-verify@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'whatsapp_number' => '+2348012345678',
            'password' => 'password123',
        ]);

        $product = Product::create([
            'store_id' => null,
            'user_id' => $plusSeller->id,
            'name' => 'Verified Casio Calculator',
            'slug' => 'verified-casio-calculator',
            'category' => Store::CATEGORIES[3],
            'price' => 12000,
            'stock' => 5,
            'is_active' => true,
        ]);

        // Rejects non-CU student email domain
        $this->actingAs($plusSeller)
            ->from('/sell')
            ->post('/sell/verification', [
                'method' => 'student_email',
                'student_email' => 'seller@gmail.com',
            ])
            ->assertSessionHasErrors('student_email');

        // Submits valid @stu.cu.edu.ng email and confirms with token
        $this->actingAs($plusSeller)
            ->post('/sell/verification', [
                'method' => 'student_email',
                'student_email' => 'student.plus@stu.cu.edu.ng',
            ])
            ->assertRedirect(route('sell.index'));

        $verificationReq = StoreVerificationRequest::whereNull('store_id')
            ->where('user_id', $plusSeller->id)
            ->latest()
            ->firstOrFail();
        $this->assertSame('pending', $verificationReq->status);
        $this->assertSame('pending', $plusSeller->fresh()->direct_verification_status);

        // Set a known raw token to test confirmation endpoint cleanly
        $rawToken = 'direct-plus-verify-token-1234567890';
        $verificationReq->update(['verification_token_hash' => hash('sha256', $rawToken)]);

        $this->actingAs($plusSeller)
            ->get(route('seller-verification.confirm', [
                'verificationRequest' => $verificationReq->id,
                'token' => $rawToken,
            ]))
            ->assertRedirect(route('sell.index'));

        $plusSeller->refresh();
        $this->assertSame('verified', $plusSeller->direct_verification_status);
        $this->assertNotNull($plusSeller->direct_verified_at);
        $this->assertTrue($plusSeller->isDirectVerified());

        // Verified badge surfaces across buyer-facing views: Explore, Item Page, and Cart
        auth()->logout();
        $this->get('/explore')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketplace/Explore')
                ->where('products.0.slug', $product->slug)
                ->where('products.0.store.isStandalone', true)
                ->where('products.0.store.verified', true));

        $this->get('/items/' . $product->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Product')
                ->where('store.isStandalone', true)
                ->where('store.verified', true));

        $this->getJson('/cart')
            ->assertOk()
            ->assertJsonPath('stores.0.slug', 'seller-' . $plusSeller->id)
            ->assertJsonPath('stores.0.verified', true);

        // Plus seller can also submit student document verification
        $docSeller = $this->verifiedUser([
            'name' => 'Plus Doc Seller',
            'email' => 'plus-doc@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $this->actingAs($docSeller)
            ->post('/sell/verification', [
                'method' => 'document',
                'document_type' => 'student_id',
                'matric_number' => '25AB01234',
                'document' => UploadedFile::fake()->create('student-id.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect(route('sell.index'));

        $docReq = StoreVerificationRequest::whereNull('store_id')
            ->where('user_id', $docSeller->id)
            ->latest()
            ->firstOrFail();
        $this->assertSame('document', $docReq->method);
        $this->assertSame('pending', $docReq->status);
        $this->assertSame('25AB01234', $docSeller->fresh()->student_id);
        Storage::disk('local')->assertExists((string) $docReq->document_path);
    }

    public function test_platform_admin_can_review_direct_verification_and_manage_direct_tier(): void
    {
        $admin = $this->verifiedUser([
            'name' => 'Platform Admin',
            'email' => 'admin-direct-test@cushop.edu',
            'role' => 'admin',
            'password' => 'password123',
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Managed Direct Seller',
            'email' => 'managed-direct@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'free',
            'password' => 'password123',
        ]);

        // Admin promotes vendor to Direct Plus
        $this->actingAs($admin)
            ->put("/admin/direct-subscriptions/{$seller->id}", [
                'direct_tier' => 'plus',
                'direct_subscription_status' => 'active',
                'direct_next_payment_at' => now()->addMonth()->format('Y-m-d'),
                'reason' => 'Manual Direct Plus grant',
            ])
            ->assertRedirect();

        $seller->refresh();
        $this->assertSame('plus', $seller->direct_tier);
        $this->assertTrue($seller->hasActiveDirectPlusPlan());

        // Create a pending direct seller verification request and approve it via Admin Stores
        $vr = StoreVerificationRequest::create([
            'store_id' => null,
            'user_id' => $seller->id,
            'method' => 'document',
            'document_type' => 'student_id',
            'matric_number' => '25CD09876',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->put("/admin/verification-requests/{$vr->id}", [
                'status' => 'approved',
                'review_note' => 'CU ID verified by admin',
            ])
            ->assertRedirect();

        $seller->refresh();
        $this->assertSame('approved', $vr->fresh()->status);
        $this->assertSame('verified', $seller->direct_verification_status);
        $this->assertNotNull($seller->direct_verified_at);
        $this->assertTrue($seller->isDirectVerified());

        // Admin downgrades back to Direct Free -> pauses verified badge
        $this->actingAs($admin)
            ->put("/admin/direct-subscriptions/{$seller->id}", [
                'direct_tier' => 'free',
                'direct_subscription_status' => 'expired',
                'reason' => 'Direct Plus ended',
            ])
            ->assertRedirect();

        $seller->refresh();
        $this->assertSame('free', $seller->direct_tier);
        $this->assertSame('pending', $seller->direct_verification_status);
        $this->assertFalse($seller->isDirectVerified());
    }
}

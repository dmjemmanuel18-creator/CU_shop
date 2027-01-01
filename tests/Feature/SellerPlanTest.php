<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsubscribed_vendor_has_no_shop_access_even_after_declining_paid_plans(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Unpaid Seller',
            'email' => 'unpaid-seller@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'seller_plan_selected' => false,
            'password' => 'password123',
        ]);

        $this->actingAs($seller)->get('/stores/create')
            ->assertRedirect(route('seller-plan.show', ['from' => 'signup']));
        $this->postJson('/stores', [])->assertForbidden();
        $this->get('/seller-admin')->assertRedirect('/selling-options');

        // Choosing legacy "free" tier is rejected.
        $this->from('/seller-plan')
            ->post('/seller-plan', ['tier' => 'free'])
            ->assertSessionHasErrors('tier');

        // Choosing not to pay completes without granting shop access.
        $this->post('/seller-plan', ['tier' => 'none'])
            ->assertRedirect(route('explore'));

        $this->assertSame('none', $seller->fresh()->seller_tier);
        $this->assertFalse($seller->fresh()->seller_plan_selected);
        $this->get('/stores/create')->assertRedirect(route('seller-plan.show', ['from' => 'signup']));
        $this->postJson('/stores', [])->assertForbidden();
    }

    public function test_signup_exposes_both_paid_tiers_with_configured_prices(): void
    {
        config([
            'paystack.basic_plan_price' => 2500,
            'paystack.basic_plan_code' => 'PLN_9tlnvxnpbcyd1o0',
            'paystack.pro_plan_price' => 5000,
            'paystack.pro_plan_code' => 'PLN_uitc3v2q8478xkg',
            'paystack.tier_commission_percentages.basic' => 18,
            'paystack.tier_commission_percentages.paid' => 12,
        ]);

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('sellerPlans.basic.price', 2500)
                ->where('sellerPlans.basic.commissionPercentage', 18)
                ->has('sellerPlans.basic.benefits', 10)
                ->where('sellerPlans.pro.price', 5000)
                ->where('sellerPlans.pro.commissionPercentage', 12)
                ->has('sellerPlans.pro.benefits', 10));
    }

    public function test_basic_plan_payment_uses_configured_paystack_plan_and_unlocks_shop_creation(): void
    {
        config([
            'paystack.basic_plan_price' => 2500,
            'paystack.basic_plan_code' => 'PLN_9tlnvxnpbcyd1o0',
            'paystack.pro_plan_price' => 5000,
            'paystack.pro_plan_code' => 'PLN_uitc3v2q8478xkg',
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Basic Plan Seller',
            'email' => 'basic-plan@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'seller_plan_selected' => false,
            'password' => 'password123',
        ]);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/basic-3500'],
            ]),
        ]);

        $this->actingAs($seller)
            ->post('/seller-plan', ['tier' => 'basic', 'source' => 'signup'])
            ->assertRedirect('https://checkout.paystack.com/basic-3500');

        Http::assertSent(fn (HttpClientRequest $request) => str_ends_with($request->url(), '/transaction/initialize')
            && $request['plan'] === 'PLN_9tlnvxnpbcyd1o0'
            && $request['amount'] === 250000
            && ($request['metadata']['seller_plan'] ?? null) === 'basic');

        $reference = (string) $seller->fresh()->paystack_pending_plan_reference;
        $this->assertStringStartsWith('CS-BASIC-', $reference);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $reference,
                    'currency' => 'NGN',
                    'amount' => 250000,
                    'plan_object' => ['plan_code' => 'PLN_9tlnvxnpbcyd1o0'],
                    'customer' => ['email' => $seller->email],
                    'metadata' => [
                        'seller_plan' => 'basic',
                        'seller_user_id' => $seller->id,
                        'source' => 'signup',
                    ],
                    'subscription' => [
                        'subscription_code' => 'SUB_basic_3500',
                        'next_payment_date' => now()->addMonth()->toIso8601String(),
                    ],
                ],
            ]),
        ]);

        $this->actingAs($seller)
            ->get(route('seller-plan.callback', ['reference' => $reference]))
            ->assertRedirect(route('stores.create'));

        $seller->refresh();
        $this->assertSame('basic', $seller->seller_tier);
        $this->assertTrue($seller->seller_plan_selected);
        $this->assertSame('active', $seller->paystack_subscription_status);
        $this->assertSame('SUB_basic_3500', $seller->paystack_subscription_code);
        $this->assertTrue(session('shop_setup_available'));

        $this->actingAs($seller)
            ->get(route('stores.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stores/Create')
                ->where('proPlan', false));
    }

    public function test_verified_pro_payment_activates_the_subscription_and_shop_tier(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.pro_plan_price' => 5000,
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
        ]);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $reference = 'CS-PRO-VERIFIED-REFERENCE';
        $seller->forceFill([
            'seller_plan_selected' => false,
            'paystack_pending_plan_reference' => $reference,
        ])->save();

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $reference,
                    'currency' => 'NGN',
                    'amount' => 500000,
                    'customer' => ['email' => $seller->email],
                    'metadata' => ['seller_user_id' => $seller->id, 'seller_plan' => 'pro'],
                    'subscription' => [
                        'subscription_code' => 'SUB_test_pro',
                        'next_payment_date' => now()->addMonth()->toIso8601String(),
                    ],
                ],
            ]),
        ]);

        config(['paystack.webhook_secret' => '']);
        $webhookPayload = [
            'event' => 'charge.success',
            'data' => ['reference' => $reference],
        ];
        $rawWebhookPayload = json_encode($webhookPayload, JSON_THROW_ON_ERROR);
        $this->call('POST', '/payments/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $rawWebhookPayload, 'paystack-test-secret'),
        ], $rawWebhookPayload)->assertOk()->assertJson(['received' => true]);
        $this->assertNull($seller->fresh()->paystack_pending_plan_reference);

        $this->get(route('seller-plan.callback', ['reference' => $reference]))
            ->assertRedirect(route('seller-admin.home', ['store' => $store->slug]));

        $this->assertSame('paid', $seller->fresh()->seller_tier);
        $this->assertSame('active', $seller->fresh()->paystack_subscription_status);
        $this->assertSame('SUB_test_pro', $seller->fresh()->paystack_subscription_code);
        $this->assertSame('paid', $store->fresh()->billing_tier);
        $this->assertNull($seller->fresh()->paystack_pending_plan_reference);
        $this->actingAs($seller)->get(route('seller-admin.home', ['store' => $store->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard/Home'));
    }

    public function test_already_activated_pro_callback_returns_sellers_to_onboarding_or_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $newSeller = $this->subscribedVendor([
            'name' => 'New Pro Seller',
            'email' => 'new-pro-seller@cushop.edu',
            'password' => 'password123',
        ], 'pro');

        $this->actingAs($newSeller)->get(route('seller-plan.callback'))
            ->assertRedirect(route('stores.create'));
        $this->assertTrue(session('shop_setup_available'));

        $existingSeller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $existingSeller->forceFill([
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
        ])->save();
        $store->update(['billing_tier' => 'paid']);

        $this->actingAs($existingSeller)->get(route('seller-plan.callback'))
            ->assertRedirect(route('seller-admin.home', ['store' => $store->slug]));
    }

    public function test_failed_subscription_renewal_disables_shop_access_and_removes_pro_only_tags(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();
        config([
            'paystack.pro_plan_code' => 'PLN_test_pro',
            'paystack.secret_key' => 'paystack-test-secret',
        ]);
        config(['paystack.webhook_secret' => '']);
        $seller->forceFill([
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_code' => 'SUB_test_pro',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
        ])->save();
        $store->update([
            'billing_tier' => 'paid',
            'background_color' => '#123456',
            'layout_config' => ['version' => 1, 'sections' => []],
        ]);
        $product->update(['promo_tag' => 'New']);

        $payload = [
            'event' => 'invoice.payment_failed',
            'data' => [
                'plan_code' => 'PLN_test_pro',
                'subscription_code' => 'SUB_test_pro',
                'customer' => ['email' => $seller->email],
            ],
        ];
        $rawPayload = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha512', $rawPayload, 'paystack-test-secret');

        $this->call('POST', '/payments/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ], $rawPayload)->assertOk()->assertJson(['received' => true]);

        // Enters 7-day Basic grace period first, archiving Pro editor designs while preserving Basic shop access.
        $this->assertSame('basic', $seller->fresh()->seller_tier);
        $this->assertFalse($seller->fresh()->seller_plan_selected);
        $this->assertSame('grace_period', $seller->fresh()->paystack_subscription_status);
        $this->assertNotNull($seller->fresh()->subscription_grace_ends_at);
        $this->assertSame('basic', $store->fresh()->billing_tier);
        $this->assertNull($store->fresh()->locked_at);
        $this->assertSame('#F8FAFC', $store->fresh()->background_color);
        $this->assertNull($store->fresh()->layout_config);
        $this->assertIsArray($store->fresh()->archived_pro_design);
        $this->assertNull($product->fresh()->promo_tag);

        $this->actingAs($seller->fresh())->get("/seller-admin?store={$store->slug}")
            ->assertOk();

        // After 7 days without renewal, the shop is locked and seller loses shop admin access until re-subscribing.
        $this->travel(8)->days();
        $this->artisan('seller-plans:expire')->assertExitCode(0);

        $this->assertSame('none', $seller->fresh()->seller_tier);
        $this->assertSame('expired', $seller->fresh()->paystack_subscription_status);
        $this->assertNotNull($store->fresh()->locked_at);

        $this->actingAs($seller->fresh())->get("/seller-admin?store={$store->slug}")
            ->assertRedirect(route('seller-plan.show', ['from' => 'seller-admin', 'store' => $store->slug]));
    }

    public function test_expired_basic_and_pro_subscriptions_are_deactivated_by_the_scheduled_command(): void
    {
        $this->seed(DatabaseSeeder::class);
        $maya = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $cuTees = Store::where('slug', 'cu-tees')->firstOrFail();
        $maya->forceFill([
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'non_renewing',
            'paystack_subscription_next_payment_at' => now()->subMinute(),
        ])->save();
        $cuTees->update(['billing_tier' => 'paid']);

        $daniel = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $byteHub = Store::where('slug', 'byte-hub')->firstOrFail();
        $daniel->forceFill([
            'seller_tier' => 'basic',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->subMinute(),
        ])->save();

        $this->artisan('seller-plans:expire')
            ->expectsOutput('Started 2 grace period(s) and locked 0 expired shop(s).')
            ->assertExitCode(0);

        $this->assertSame('basic', $maya->fresh()->seller_tier);
        $this->assertSame('grace_period', $maya->fresh()->paystack_subscription_status);
        $this->assertSame('basic', $cuTees->fresh()->billing_tier);
        $this->assertNull($cuTees->fresh()->locked_at);
        $this->assertSame('basic', $daniel->fresh()->seller_tier);
        $this->assertSame('grace_period', $daniel->fresh()->paystack_subscription_status);
        $this->assertNull($byteHub->fresh()->locked_at);

        $this->travel(8)->days();

        $this->artisan('seller-plans:expire')
            ->expectsOutput('Started 0 grace period(s) and locked 2 expired shop(s).')
            ->assertExitCode(0);

        $this->assertSame('none', $maya->fresh()->seller_tier);
        $this->assertNotNull($cuTees->fresh()->locked_at);
        $this->assertSame('none', $daniel->fresh()->seller_tier);
        $this->assertNotNull($byteHub->fresh()->locked_at);
    }

    public function test_basic_shops_cannot_exceed_listing_limit_but_pro_shops_can_set_promo_tags(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $limit = 10;
        config(['paystack.basic_product_limit' => $limit]);

        while ($store->products()->count() < $limit) {
            $index = $store->products()->count() + 1;
            $store->products()->create([
                'name' => "Basic tier item {$index}",
                'slug' => "basic-tier-item-{$index}",
                'price' => 100,
                'stock' => 1,
                'is_active' => true,
            ]);
        }

        $this->actingAs($seller)->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'One too many',
            'price' => 100,
            'stock' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('listing_limit');

        $store->update(['billing_tier' => 'paid']);
        $this->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Pro promo item',
            'price' => 100,
            'stock' => 1,
            'promo_tag' => 'New',
        ])->assertCreated();

        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'name' => 'Pro promo item',
            'promo_tag' => 'New',
        ]);
    }

    public function test_basic_shop_uses_limited_appearance_editor_and_cannot_save_pro_layout(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        $this->actingAs($seller)->get('/seller-admin/design')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard/FreeDesign'));

        $this->post("/seller-admin/stores/{$store->slug}/design", [
            'accent_color' => '#123456',
            'layout_config' => json_encode(['version' => 1, 'sections' => []], JSON_THROW_ON_ERROR),
            'layout_style' => 'list',
        ])->assertRedirect();

        $this->assertSame('#123456', $store->fresh()->accent_color);
        $this->assertNull($store->fresh()->layout_config);
        $this->assertSame('grid', $store->fresh()->layout_style);
    }

    public function test_pro_payment_from_signup_redirects_to_onboarding_with_pro_enabled(): void
    {
        config([
            'paystack.pro_plan_price' => 5000,
            'paystack.pro_plan_code' => 'PLN_test_pro',
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Signup Pro Seller',
            'email' => 'signup-pro@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'seller_plan_selected' => false,
            'password' => 'password123',
        ]);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/pro-signup'],
            ]),
        ]);

        $this->actingAs($seller)
            ->post('/seller-plan', ['tier' => 'pro', 'source' => 'signup'])
            ->assertRedirect('https://checkout.paystack.com/pro-signup');

        $reference = (string) $seller->fresh()->paystack_pending_plan_reference;
        $this->assertNotSame('', $reference);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $reference,
                    'currency' => 'NGN',
                    'amount' => 517500,
                    'fees' => 17500,
                    'plan_object' => ['plan_code' => 'PLN_test_pro'],
                    'customer' => ['email' => $seller->email],
                    'metadata' => [
                        'seller_plan' => 'pro',
                        'seller_user_id' => $seller->id,
                        'source' => 'signup',
                    ],
                    'subscription' => [
                        'subscription_code' => 'SUB_signup_pro',
                        'next_payment_date' => now()->addMonth()->toIso8601String(),
                    ],
                ],
            ]),
        ]);

        $this->actingAs($seller)
            ->get(route('seller-plan.callback', ['reference' => $reference]))
            ->assertRedirect(route('stores.create'));

        $this->assertTrue(session('shop_setup_available'));
        $this->assertSame('paid', $seller->fresh()->seller_tier);
        $this->assertTrue($seller->fresh()->seller_plan_selected);

        $this->actingAs($seller->fresh())
            ->get(route('stores.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stores/Create')
                ->where('proPlan', true));
    }

    public function test_pro_payment_from_seller_admin_redirects_to_pro_seller_admin_with_pro_benefits(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.pro_plan_price' => 5000,
            'paystack.pro_plan_code' => 'PLN_test_pro',
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
        ]);

        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'study-press')->firstOrFail();

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/pro-admin'],
            ]),
        ]);

        $this->actingAs($seller)
            ->post('/seller-plan', [
                'tier' => 'pro',
                'source' => 'seller-admin',
                'store_slug' => $store->slug,
            ])
            ->assertRedirect('https://checkout.paystack.com/pro-admin');

        $reference = (string) $seller->fresh()->paystack_pending_plan_reference;
        $this->assertNotSame('', $reference);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $reference,
                    'currency' => 'NGN',
                    'amount' => 500000,
                    'plan_object' => ['plan_code' => 'PLN_test_pro'],
                    'customer' => ['email' => $seller->email],
                    'metadata' => [
                        'seller_plan' => 'pro',
                        'seller_user_id' => $seller->id,
                        'source' => 'seller-admin',
                        'store_slug' => $store->slug,
                    ],
                    'subscription' => [
                        'subscription_code' => 'SUB_admin_pro',
                        'next_payment_date' => now()->addMonth()->toIso8601String(),
                    ],
                ],
            ]),
        ]);

        $this->actingAs($seller)
            ->get(route('seller-plan.callback', ['reference' => $reference]))
            ->assertRedirect(route('seller-admin.home', ['store' => $store->slug]));

        $this->assertSame('paid', $store->fresh()->billing_tier);

        $this->actingAs($seller)
            ->get(route('seller-admin.home', ['store' => $store->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->where('activeStore.slug', $store->slug)
                ->where('activeStore.billingTier', 'paid'));

        $this->actingAs($seller)
            ->get(route('seller-admin.design', ['store' => $store->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard/Design'));
    }

    public function test_seller_plan_page_reads_commission_percentages_from_config(): void
    {
        config([
            'paystack.tier_commission_percentages.basic' => 20,
            'paystack.tier_commission_percentages.paid' => 15,
            'paystack.basic_plan_price' => 2500,
            'paystack.pro_plan_price' => 5000,
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Plan Rate Seller',
            'email' => 'plan-rates@cushop.edu',
            'role' => 'vendor',
            'seller_plan_selected' => false,
            'password' => 'password123',
        ]);

        $this->actingAs($seller)
            ->get(route('seller-plan.show', ['from' => 'signup']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/SellerPlan')
                ->where('basicPrice', 2500)
                ->where('proPrice', 5000)
                ->where('basicCommissionPercentage', 20)
                ->where('proCommissionPercentage', 15));
    }

    public function test_dedicated_checkout_page_and_receipt_show_buyer_vat_from_commission(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.secret_key' => 'sk_test_123456',
            'paystack.tier_commission_percentages.basic' => 20,
        ]);

        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->update([
            'status' => 'active',
            'is_active' => true,
            'billing_tier' => 'basic',
            'accepts_online_payment' => true,
            'paystack_subaccount_code' => 'ACCT_test_subaccount',
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Plan Checkout Buyer',
            'email' => 'plan.buyer@example.test',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $this->actingAs($buyer)
            ->get(route('storefront.checkout', ['store' => $store->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Checkout')
                ->where('store.slug', $store->slug)
                ->where('store.paystackCommissionPercentage', 20));

        $product = Product::where('store_id', $store->id)->firstOrFail();
        $order = Order::create([
            'store_id' => $store->id,
            'order_number' => 'CS-RECEIPT-001',
            'buyer_name' => 'Tobi Ade',
            'buyer_phone' => '08012345678',
            'buyer_email' => 'tobi@cushop.edu',
            'status' => 'confirmed',
            'payment_method' => 'paystack',
            'payment_status' => 'paid',
            'payment_reference' => 'CS-PAY-RECEIPT-001',
            'paid_at' => now(),
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Student Union',
            'subtotal' => 10000,
            'delivery_fee' => 0,
            'total' => 10000,
            'payment_total' => 11000,
            'payment_fee' => 0,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 10000,
            'quantity' => 1,
            'line_total' => 10000,
        ]);

        $this->get(route('storefront.order-confirmation', ['store' => $store->slug, 'order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/OrderConfirmation')
                ->where('order.vatAmount', 1000)
                ->where('order.amountPaid', 11000)
                ->where('order.receiptUrl', route('storefront.order-receipt', ['store' => $store->slug, 'order' => $order->order_number])));

        $this->get(route('storefront.order-receipt', ['store' => $store->slug, 'order' => $order->order_number]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="receipt-CS-RECEIPT-001.html"')
            ->assertSee('CS-RECEIPT-001')
            ->assertSee('VAT')
            ->assertSee('1,000.00')
            ->assertSee('11,000.00');
    }
}

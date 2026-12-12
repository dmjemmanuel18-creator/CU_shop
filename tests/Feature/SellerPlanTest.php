<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_selection_marks_plan_selected_and_allows_shop_onboarding(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'New Seller',
            'email' => 'new-seller@cushop.edu',
            'role' => 'vendor',
            'seller_plan_selected' => false,
            'password' => 'password123',
        ]);

        $this->actingAs($seller)->get('/stores/create')->assertRedirect(route('seller-plan.show', ['from' => 'signup']));
        $this->postJson('/stores', [])->assertForbidden();

        $this->actingAs($seller)->post('/seller-plan', ['tier' => 'free'])
            ->assertRedirect(route('stores.create'));

        $this->assertTrue($seller->fresh()->seller_plan_selected);
        $this->assertTrue(session('shop_setup_available'));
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
                    'metadata' => ['seller_user_id' => $seller->id],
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
        $newSeller = $this->verifiedUser([
            'name' => 'New Pro Seller',
            'email' => 'new-pro-seller@cushop.edu',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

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

    public function test_failed_subscription_renewal_downgrades_shop_and_removes_pro_only_tags(): void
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

        $this->assertSame('free', $seller->fresh()->seller_tier);
        $this->assertSame('past_due', $seller->fresh()->paystack_subscription_status);
        $this->assertSame('free', $store->fresh()->billing_tier);
        $this->assertSame('#F8FAFC', $store->fresh()->background_color);
        $this->assertNull($store->fresh()->layout_config);
        $this->assertNull($product->fresh()->promo_tag);
    }

    public function test_expired_pro_subscriptions_are_downgraded_by_the_scheduled_command(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $seller->forceFill([
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'non_renewing',
            'paystack_subscription_next_payment_at' => now()->subMinute(),
        ])->save();
        $store->update(['billing_tier' => 'paid']);

        $this->artisan('seller-plans:expire')
            ->expectsOutput('Downgraded 1 expired Pro subscription(s).')
            ->assertExitCode(0);

        $this->assertSame('free', $seller->fresh()->seller_tier);
        $this->assertSame('free', $store->fresh()->billing_tier);
    }

    public function test_free_shops_cannot_exceed_listing_limit_but_pro_shops_can_set_promo_tags(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $limit = 10;
        config(['paystack.free_product_limit' => $limit]);

        while ($store->products()->count() < $limit) {
            $index = $store->products()->count() + 1;
            $store->products()->create([
                'name' => "Free tier item {$index}",
                'slug' => "free-tier-item-{$index}",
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

    public function test_free_shop_uses_limited_appearance_editor_and_cannot_save_pro_layout(): void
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
            'paystack.tier_commission_percentages.free' => 20,
            'paystack.tier_commission_percentages.paid' => 15,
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
                ->where('freeCommissionPercentage', 20)
                ->where('proCommissionPercentage', 15));
    }

    public function test_dedicated_checkout_page_and_receipt_show_buyer_vat_from_commission(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.secret_key' => 'sk_test_123456',
            'paystack.tier_commission_percentages.free' => 20,
        ]);

        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->update([
            'status' => 'active',
            'is_active' => true,
            'billing_tier' => 'free',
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
        $order = \App\Models\Order::create([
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
        \App\Models\OrderItem::create([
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

<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Services\PayoutReconciliationService;
use App\Services\PaystackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StandaloneSellingTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_shop_seller_routes_to_sell_workspace_and_keeps_shop_access_locked(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Direct Seller',
            'email' => 'direct-seller@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'seller_plan_selected' => false,
            'password' => 'password123',
        ]);

        $this->actingAs($seller)
            ->post('/selling-options', ['choice' => 'without_shop'])
            ->assertRedirect(route('seller-plan.show', ['mode' => 'direct', 'from' => 'signup']));

        $this->actingAs($seller)
            ->post('/seller-plan', ['tier' => 'direct_free', 'source' => 'signup'])
            ->assertRedirect(route('sell.index'));

        $this->get('/sell')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Selling/Index')
                ->where('commissionPercentage', 20)
                ->where('listingLimit', 5)
                ->where('directPlan.tier', 'free')
                ->where('directPlan.freeListingLimit', 5)
                ->where('directPlan.plusCommissionPercentage', 15)
                ->where('directPlan.plusPrice', 3000));

        $this->get('/stores/create')
            ->assertRedirect(route('seller-plan.show', ['from' => 'signup']));
        $this->postJson('/stores', [])->assertForbidden();
        $this->get('/seller-admin')->assertRedirect('/selling-options');
    }

    public function test_standalone_seller_can_list_items_up_to_limit_and_publish_to_marketplace(): void
    {
        config(['paystack.direct_free_product_limit' => 2]);

        $seller = $this->verifiedUser([
            'name' => 'Solo Campus Seller',
            'email' => 'solo@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'seller_plan_selected' => false,
            'whatsapp_number' => '+2348011112222',
            'password' => 'password123',
        ]);

        $this->actingAs($seller)->post('/sell/products', [
            'name' => 'TI-84 Graphing Calculator',
            'category' => Store::CATEGORIES[3],
            'description' => 'Works perfectly for MTH and ENG courses.',
            'specifications' => [
                ['label' => 'Condition', 'value' => 'Like new'],
                ['label' => 'Battery', 'value' => 'Included'],
            ],
            'useful_info' => 'Meetup at Daniel Hall lobby.',
            'price' => 25000,
            'stock' => 3,
            'is_active' => true,
        ])->assertRedirect(route('sell.index'));

        $product = Product::whereNull('store_id')->where('user_id', $seller->id)->firstOrFail();

        $this->post('/sell/products', [
            'name' => 'Engineering Drawing Kit',
            'category' => Store::CATEGORIES[3],
            'price' => 8000,
            'stock' => 2,
            'is_active' => true,
        ])->assertRedirect(route('sell.index'));

        $this->from('/sell')->post('/sell/products', [
            'name' => 'Third Overflow Item',
            'category' => Store::CATEGORIES[3],
            'price' => 1500,
            'stock' => 1,
        ])->assertSessionHasErrors('listing_limit');

        $this->assertSame(2, Product::whereNull('store_id')->where('user_id', $seller->id)->count());

        $this->get("/items/{$product->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Product')
                ->where('store.isStandalone', true)
                ->where('product.usefulInfo', 'Meetup at Daniel Hall lobby.')
                ->where('product.specifications.0.label', 'Condition'));

        // Sellers do not see their own listings in the public marketplace feed.
        $this->get('/stores')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketplace/Stores')
                ->has('products', 0));

        // Buyers/guests DO see the published standalone listing.
        auth()->logout();
        $this->get('/stores')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketplace/Stores')
                ->where('products.0.store.isStandalone', true));

        $this->get('/shops')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketplace/Shops')
                ->has('shops', 0));
    }

    public function test_standalone_paystack_checkout_applies_20_percent_split_commission_and_reconciles(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.direct_free_commission_percentage' => 20,
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Ada Direct',
            'email' => 'ada-direct@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'password' => 'password123',
        ]);

        Http::fake([
            'api.paystack.co/bank/resolve*' => Http::response([
                'status' => true,
                'data' => ['account_name' => 'ADA DIRECT', 'account_number' => '0123456789'],
            ]),
            'api.paystack.co/bank*' => Http::response([
                'status' => true,
                'data' => [['name' => 'GTBank', 'code' => '058', 'active' => true]],
            ]),
            'api.paystack.co/subaccount' => Http::response([
                'status' => true,
                'data' => ['subaccount_code' => 'ACCT_direct_seller'],
            ]),
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/direct-11000'],
            ]),
        ]);

        $this->actingAs($seller)->put('/sell/settings', [
            'whatsapp_number' => '+2348099990000',
            'campus_zone' => 'Daniel Hall',
            'offers_pickup' => true,
            'pickup_location' => 'Daniel Hall',
            'bank_code' => '058',
            'account_number' => '0123456789',
        ])->assertRedirect();

        $seller->refresh();
        $this->assertSame('ACCT_direct_seller', $seller->paystack_subaccount_code);

        $product = Product::create([
            'store_id' => null,
            'user_id' => $seller->id,
            'name' => 'Casio Scientific FX-991EX',
            'slug' => 'casio-scientific-fx-991ex',
            'category' => Store::CATEGORIES[3],
            'price' => 10000,
            'stock' => 4,
            'is_active' => true,
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Campus Buyer',
            'email' => 'buyer-direct@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $response = $this->actingAs($buyer)->postJson("/items/{$product->slug}/orders", [
            'buyer_name' => 'Campus Buyer',
            'buyer_phone' => '+2348000001234',
            'buyer_email' => 'buyer-direct@cushop.edu',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'paystack',
            'quantities' => [$product->id => 1],
        ])->assertCreated();

        $orderNumber = $response->json('order_number');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $this->assertNull($order->store_id);
        $this->assertSame($seller->id, $order->seller_user_id);
        $this->assertEquals(10000.0, (float) $order->total);
        // 10% buyer VAT added on top of N10,000 -> N11,000
        $this->assertEquals(11000.0, (float) $order->payment_total);

        Http::assertSent(function (HttpClientRequest $req): bool {
            if (! str_contains($req->url(), '/transaction/initialize')) {
                return true;
            }

            $payload = $req->data();

            return (int) $payload['amount'] === 1100000
                && $payload['subaccount'] === 'ACCT_direct_seller'
                && (int) $payload['transaction_charge'] === 200000
                && $payload['bearer'] === 'subaccount';
        });

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $order->payment_reference,
                    'currency' => 'NGN',
                    'amount' => 1100000,
                    'fees' => 25000,
                    'customer' => ['email' => 'buyer-direct@cushop.edu'],
                    'metadata' => ['order_id' => $order->id],
                ],
            ]),
        ]);

        $this->get('/payments/paystack/callback?reference=' . $order->payment_reference)
            ->assertRedirect(route('items.order-confirmation', [
                'productSlug' => $product->slug,
                'orderNumber' => $order->order_number,
            ]));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);

        $this->actingAs($buyer)
            ->get(route('items.order-receipt', ['productSlug' => $product->slug, 'orderNumber' => $order->order_number]))
            ->assertOk()
            ->assertSee('VAT')
            ->assertSee('1,000.00');

        $reconciliation = app(PayoutReconciliationService::class);
        $sellerSummary = $reconciliation->forStandaloneSeller($seller);
        $this->assertEquals(10000.0, $sellerSummary['summary']['grossSales']);
        $this->assertEquals(1000.0, $sellerSummary['summary']['buyerVatCollected']);
        $this->assertEquals(2000.0, $sellerSummary['summary']['platformCommission']);
        $this->assertEquals(1000.0, $sellerSummary['summary']['sellerCommissionShare']);
        $this->assertEquals(250.0, $sellerSummary['summary']['paystackFees']);
        $this->assertEquals(8750.0, $sellerSummary['summary']['estimatedNetSellerPayout']);
        $this->assertEquals(20.0, $sellerSummary['summary']['commissionRate']);

        $platformSummary = $reconciliation->forPlatform();
        $this->assertEquals(10000.0, $platformSummary['grossSales']);
        $this->assertEquals(2000.0, $platformSummary['platformCommission']);
    }

    public function test_multistore_checkout_handles_standalone_seller_group_at_20_percent_split(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.tier_commission_percentages.basic' => 18,
            'paystack.direct_free_commission_percentage' => 20,
        ]);

        $shopOwner = $this->subscribedVendor([
            'name' => 'Shop Owner',
            'email' => 'shop-owner-multi@cushop.edu',
            'password' => 'password123',
        ], 'basic');
        $store = Store::create([
            'user_id' => $shopOwner->id,
            'name' => 'Shop One',
            'slug' => 'shop-one',
            'whatsapp_number' => '+2348055550000',
            'category' => Store::CATEGORIES[0],
            'billing_tier' => 'basic',
            'status' => 'active',
            'is_active' => true,
            'accepts_online_payment' => true,
            'paystack_subaccount_code' => 'ACCT_shop_one',
        ]);
        $shopProduct = Product::create([
            'store_id' => $store->id,
            'user_id' => $shopOwner->id,
            'name' => 'Campus Hoodie',
            'slug' => 'campus-hoodie',
            'price' => 10000,
            'stock' => 5,
            'is_active' => true,
        ]);

        $directSeller = $this->verifiedUser([
            'name' => 'Direct Multi Seller',
            'email' => 'direct-multi@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'paystack_subaccount_code' => 'ACCT_direct_multi',
            'password' => 'password123',
        ]);
        $directProduct = Product::create([
            'store_id' => null,
            'user_id' => $directSeller->id,
            'name' => 'USB-C Hub',
            'slug' => 'usb-c-hub',
            'category' => Store::CATEGORIES[3],
            'price' => 10000,
            'stock' => 5,
            'is_active' => true,
        ]);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/multi-group'],
            ]),
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Multi Buyer',
            'email' => 'multi-buyer@cushop.edu',
            'password' => 'password123',
        ]);

        $response = $this->actingAs($buyer)->postJson('/cart/checkout-multi', [
            'buyer_name' => 'Multi Buyer',
            'buyer_phone' => '+2348055551111',
            'buyer_email' => 'multi-buyer@cushop.edu',
            'items' => [
                ['store_slug' => 'shop-one', 'product_id' => $shopProduct->id, 'quantity' => 1],
                ['store_slug' => 'seller-' . $directSeller->id, 'product_id' => $directProduct->id, 'quantity' => 1],
            ],
            'shops' => [
                'shop-one' => [
                    'fulfillment_type' => 'campus_pickup',
                    'payment_method' => 'paystack',
                ],
                'seller-' . $directSeller->id => [
                    'fulfillment_type' => 'campus_pickup',
                    'payment_method' => 'paystack',
                ],
            ],
        ])->assertCreated()
            ->assertJsonStructure(['group_id', 'group_url', 'orders']);

        $groupId = $response->json('group_id');
        $shopOrder = Order::where('store_id', $store->id)->firstOrFail();
        $directOrder = Order::whereNull('store_id')->where('seller_user_id', $directSeller->id)->firstOrFail();

        // 18% split -> +9% buyer VAT (10,900)
        $this->assertEquals(10900.0, (float) $shopOrder->payment_total);
        // 20% split -> +10% buyer VAT (11,000)
        $this->assertEquals(11000.0, (float) $directOrder->payment_total);

        $this->postJson("/checkout-groups/{$groupId}/orders/{$directOrder->order_number}/pay")
            ->assertOk()
            ->assertJson(['authorization_url' => 'https://checkout.paystack.com/multi-group']);

        Http::assertSent(function (HttpClientRequest $req): bool {
            if (! str_contains($req->url(), '/transaction/initialize')) {
                return true;
            }

            $payload = $req->data();

            return (int) $payload['amount'] === 1100000
                && $payload['subaccount'] === 'ACCT_direct_multi'
                && (int) $payload['transaction_charge'] === 200000;
        });
    }

    public function test_direct_plus_seller_has_unlimited_listings_15_percent_split_commission_and_verification_eligibility(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.direct_free_product_limit' => 2,
            'paystack.direct_free_commission_percentage' => 20,
            'paystack.direct_plus_commission_percentage' => 15,
            'paystack.direct_plus_plan_price' => 3000,
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Plus Direct Seller',
            'email' => 'plus-direct@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now(),
            'paystack_subaccount_code' => 'ACCT_direct_plus',
            'whatsapp_number' => '+2348099991111',
            'password' => 'password123',
        ]);

        $this->assertTrue($seller->hasActiveDirectPlusPlan());
        $this->assertSame('plus', $seller->effectiveDirectTier());
        $this->assertNull($seller->directListingLimit());
        $this->assertTrue($seller->isDirectVerified());

        $this->actingAs($seller)
            ->get('/sell')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Selling/Index')
                ->where('listingLimit', null)
                ->where('commissionPercentage', 15)
                ->where('directPlan.tier', 'plus')
                ->where('directPlan.verified', true));

        // Plus seller can list past the Free cap (configured to 2 above)
        foreach (['Item One', 'Item Two', 'Item Three'] as $itemName) {
            $this->actingAs($seller)->post('/sell/products', [
                'name' => $itemName,
                'category' => Store::CATEGORIES[3],
                'price' => 10000,
                'stock' => 4,
                'is_active' => true,
            ])->assertRedirect(route('sell.index'));
        }

        $this->assertSame(3, Product::whereNull('store_id')->where('user_id', $seller->id)->count());

        // Paystack checkout applies 15% split (7.5% buyer VAT = ₦10,750 customer total, ₦1,500 platform charge)
        $paystack = app(PaystackService::class);
        $this->assertEquals(15.0, $paystack->checkoutCommissionPercentage($seller));
        $this->assertEquals(10750.0, $paystack->customerTotal(10000, $seller));
        $this->assertSame(150000, $paystack->transactionCharge(10000, $seller));

        // Direct 7-day grace window keeps Plus active until grace expires, then reverts to Free & pauses verification
        $seller->forceFill([
            'direct_paystack_subscription_status' => 'grace_period',
            'direct_paystack_subscription_next_payment_at' => null,
            'direct_subscription_grace_ends_at' => now()->addDays(7),
        ])->save();
        $this->assertTrue($seller->isInDirectGracePeriod());
        $this->assertTrue($seller->hasActiveDirectPlusPlan());
        $this->assertTrue($seller->isDirectVerified());

        $seller->forceFill([
            'direct_subscription_grace_ends_at' => now()->subMinute(),
        ])->save();
        $this->assertFalse($seller->hasActiveDirectPlusPlan());
        $this->assertSame('free', $seller->effectiveDirectTier());
        $this->assertSame(2, $seller->directListingLimit());
        $this->assertFalse($seller->isDirectVerified());
        $this->assertEquals(20.0, $paystack->checkoutCommissionPercentage($seller));
    }

    public function test_direct_plus_subscription_initialization_uses_configured_plan_code_and_2000_naira_price(): void
    {
        config([
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.direct_plus_plan_code' => 'PLN_direct_plus_test',
            'paystack.direct_plus_plan_price' => 3000,
        ]);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/direct-plus-2000'],
            ]),
        ]);

        $seller = $this->verifiedUser([
            'name' => 'Direct Sub Seller',
            'email' => 'direct-sub@cushop.edu',
            'role' => 'vendor',
            'password' => 'password123',
        ]);

        $paystack = app(PaystackService::class);
        $this->assertTrue($paystack->isDirectPlusCheckoutAvailable());

        $result = $paystack->initializeSubscription($seller, 'direct_plus', 'CS-DPLUS-TEST1234', 'sell');
        $this->assertSame('https://checkout.paystack.com/direct-plus-2000', $result['authorization_url']);

        Http::assertSent(fn (HttpClientRequest $req) => str_ends_with($req->url(), '/transaction/initialize')
            && $req['plan'] === 'PLN_direct_plus_test'
            && (int) $req['amount'] === 300000
            && ($req['metadata']['seller_plan'] ?? null) === 'direct_plus');
    }

    public function test_direct_seller_can_list_bookable_service_and_manage_bookings(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Direct Tutor',
            'email' => 'direct-tutor@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'whatsapp_number' => '+2348088881111',
            'password' => 'password123',
        ]);

        $this->actingAs($seller)
            ->post('/sell/products', [
                'name' => 'Calculus Tutoring Session',
                'category' => Store::CATEGORIES[0],
                'price' => 3000,
                'stock' => 5,
                'is_active' => true,
                'is_service' => true,
                'service_duration_minutes' => 90,
                'requires_booking_slot' => true,
            ])
            ->assertRedirect(route('sell.index'));

        $product = Product::whereNull('store_id')->where('user_id', $seller->id)->firstOrFail();
        $this->assertTrue((bool) $product->is_service);
        $this->assertSame(90, (int) $product->service_duration_minutes);
        $this->assertTrue((bool) $product->requires_booking_slot);

        $this->get("/items/{$product->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('product.isService', true)
                ->where('product.serviceDurationMinutes', 90));

        $buyer = $this->verifiedUser([
            'name' => 'Service Buyer',
            'email' => 'service-buyer@cushop.edu',
            'password' => 'password123',
        ]);

        $this->actingAs($buyer)
            ->postJson("/items/{$product->slug}/bookings", [
                'buyer_name' => 'Service Buyer',
                'buyer_phone' => '+2348077771111',
                'scheduled_date' => now()->addDays(2)->toDateString(),
                'time_slot' => '02:00 PM',
                'location_note' => 'CLR Hall',
                'custom_requirements' => 'Derivatives review',
            ])
            ->assertCreated();

        $booking = \App\Models\ServiceBooking::where('product_id', $product->id)->firstOrFail();
        $this->assertNull($booking->store_id);
        $this->assertSame($seller->id, (int) $booking->seller_user_id);
        $this->assertSame('requested', $booking->status);

        $this->actingAs($seller)
            ->patchJson("/sell/bookings/{$booking->id}/status", ['status' => 'confirmed'])
            ->assertOk();

        $this->assertSame('confirmed', $booking->refresh()->status);
    }

    public function test_preorder_listings_are_gated_to_direct_plus_and_shop_pro_and_appear_in_benefits(): void
    {
        $benefits = app(\App\Services\PlanBenefitService::class);
        $this->assertContains('Pre-order listings with release dates', $benefits->summaryBulletsForTier('paid'));
        $this->assertContains('Standard in-stock listings (pre-orders on Pro)', $benefits->summaryBulletsForTier('basic'));
        $this->assertContains('Pre-order listings with release dates', $benefits->summaryBulletsForDirectTier('plus'));
        $this->assertContains('Standard in-stock listings (pre-orders on Plus)', $benefits->summaryBulletsForDirectTier('free'));

        $freeDirect = $this->verifiedUser([
            'name' => 'Free Direct',
            'email' => 'free-preorder@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'free',
            'password' => 'password123',
        ]);

        $this->actingAs($freeDirect)
            ->post('/sell/products', [
                'name' => 'Blocked Preorder',
                'category' => Store::CATEGORIES[0],
                'price' => 5000,
                'stock' => 3,
                'is_active' => true,
                'is_preorder' => true,
                'preorder_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertSessionHasErrors('is_preorder');

        $plusDirect = $this->verifiedUser([
            'name' => 'Plus Direct',
            'email' => 'plus-preorder@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);
        $releaseDate = now()->addDays(14)->toDateString();

        $this->actingAs($plusDirect)
            ->post('/sell/products', [
                'name' => 'Limited Merch Drop',
                'category' => Store::CATEGORIES[0],
                'price' => 8500,
                'stock' => 10,
                'is_active' => true,
                'is_preorder' => true,
                'preorder_date' => $releaseDate,
            ])
            ->assertRedirect(route('sell.index'));

        $product = Product::whereNull('store_id')->where('user_id', $plusDirect->id)->firstOrFail();
        $this->assertTrue((bool) $product->is_preorder);
        $this->assertSame($releaseDate, $product->preorder_date?->toDateString());

        $this->get("/items/{$product->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('product.isPreorder', true)
                ->where('product.preorderDate', $releaseDate));
    }

    public function test_direct_seller_supports_all_social_contact_channels_and_payment_toggles(): void
    {
        config(['paystack.secret_key' => 'sk_test_direct_social']);

        $seller = $this->verifiedUser([
            'name' => 'Social Direct Seller',
            'email' => 'social-direct@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'none',
            'paystack_subaccount_code' => 'ACCT_social_direct',
            'password' => 'password123',
        ]);

        $this->actingAs($seller)
            ->put('/sell/settings', [
                'phone' => '+2348011112222',
                'whatsapp_number' => '+2348011112222',
                'accepts_whatsapp_orders' => false,
                'telegram_handle' => '@soc_tg',
                'instagram_handle' => '@soc_ig',
                'snapchat_handle' => 'soc_snap',
                'accepts_online_payment' => false,
                'offers_pickup' => true,
            ])
            ->assertRedirect(route('sell.index'));

        $seller->refresh();
        $methods = array_keys($seller->contactMethods());
        $this->assertSame(['telegram', 'snapchat', 'instagram'], $methods);
        $this->assertSame('https://t.me/soc_tg', $seller->contactUrl('telegram'));
        $this->assertSame('https://www.instagram.com/soc_ig', $seller->contactUrl('instagram'));
        $this->assertSame('https://www.snapchat.com/add/soc_snap', $seller->contactUrl('snapchat'));
        $this->assertFalse(app(PaystackService::class)->canCheckoutStandaloneSeller($seller));

        $seller->forceFill(['accepts_whatsapp_orders' => true, 'accepts_online_payment' => true])->save();
        $this->assertContains('whatsapp', array_keys($seller->contactMethods()));
        $this->assertTrue(app(PaystackService::class)->canCheckoutStandaloneSeller($seller));
    }
}

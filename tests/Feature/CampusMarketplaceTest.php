<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use App\Notifications\VerifyAccountNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CampusMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_and_create_multiple_stores(): void
    {
        Notification::fake();

        $this->postJson('/register', [
            'name' => 'Jordan Lee',
            'email' => 'jordan.lee@cushop.edu',
            'student_id' => 'CU-2026-0999',
            'phone' => '+15550999999',
            'open_shop' => true,
            'selected_plan' => 'basic',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()
            ->assertJsonPath('activation_required', true);

        $this->assertGuest();

        $jordan = User::where('email', 'jordan.lee@cushop.edu')->firstOrFail();
        Notification::assertSentTo($jordan, VerifyAccountNotification::class);

        $activationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $jordan->id,
            'hash' => sha1($jordan->getEmailForVerification()),
        ]);
        $this->get($activationUrl)->assertRedirect();

        $this->assertAuthenticatedAs($jordan->fresh());

        // Without paying for a plan, creating a shop is forbidden.
        $this->postJson('/stores', [
            'agreement' => true,
            'name' => 'Blocked Kicks',
            'slug' => 'blocked-kicks',
            'category' => 'Apparel',
            'whatsapp_number' => '+15550999999',
        ])->assertForbidden();

        config([
            'paystack.basic_plan_price' => 2500,
            'paystack.basic_plan_code' => 'PLN_9tlnvxnpbcyd1o0',
            'paystack.secret_key' => 'paystack-test-secret',
            'paystack.base_url' => 'https://api.paystack.co',
        ]);
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/basic-signup'],
            ]),
        ]);

        $this->post('/seller-plan', ['tier' => 'basic'])
            ->assertRedirect('https://checkout.paystack.com/basic-signup');

        $reference = (string) $jordan->fresh()->paystack_pending_plan_reference;
        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $reference,
                    'currency' => 'NGN',
                    'amount' => 250000,
                    'plan_object' => ['plan_code' => 'PLN_9tlnvxnpbcyd1o0'],
                    'customer' => ['email' => $jordan->email],
                    'metadata' => ['seller_plan' => 'basic', 'seller_user_id' => $jordan->id, 'source' => 'signup'],
                    'subscription' => ['subscription_code' => 'SUB_basic_jordan', 'next_payment_date' => now()->addMonth()->toIso8601String()],
                ],
            ]),
        ]);

        $this->get(route('seller-plan.callback', ['reference' => $reference]))
            ->assertRedirect(route('stores.create'));

        $this->postJson('/stores', [
            'agreement' => true,
            'name' => 'Campus Kicks',
            'slug' => 'campus-kicks',
            'category' => 'Apparel',
            'whatsapp_number' => '+15550999999',
            'bio' => 'Cleaned and restored sneakers.',
        ])->assertCreated()
            ->assertJsonPath('store.slug', 'campus-kicks');

        $this->postJson('/stores', [
            'agreement' => true,
            'name' => 'Hostel Prints',
            'slug' => 'hostel-prints',
            'category' => 'Hostel & Essentials',
            'whatsapp_number' => '+15550999999',
            'bio' => 'Custom wall posters.',
        ])->assertCreated()
            ->assertJsonPath('store.slug', 'hostel-prints');

        $user = User::where('email', 'jordan.lee@cushop.edu')->firstOrFail();
        $this->assertCount(2, $user->stores);
    }

    public function test_reserved_store_slug_is_rejected(): void
    {
        $user = $this->subscribedVendor([
            'name' => 'Test User',
            'email' => 'test@cushop.edu',
            'password' => 'password123',
        ]);

        $this->actingAs($user)
            ->postJson('/stores', [
                'agreement' => true,
                'name' => 'Explore Hack',
                'slug' => 'explore',
                'category' => 'Apparel',
                'whatsapp_number' => '+15550101010',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_vendor_can_manage_products_and_other_vendors_cannot(): void
    {
        $this->seed(DatabaseSeeder::class);

        $maya = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $daniel = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $cuTees = Store::where('slug', 'cu-tees')->firstOrFail();

        $createResponse = $this->actingAs($maya)
            ->postJson("/dashboard/stores/{$cuTees->slug}/products", [
                'name' => 'CU Fleece Scarf',
                'price' => 19.50,
                'stock' => 15,
                'description' => 'Warm winter scarf.',
                'is_active' => true,
            ])
            ->assertCreated();

        $productId = $createResponse->json('product.id');

        $this->actingAs($daniel)
            ->putJson("/dashboard/stores/{$cuTees->slug}/products/{$productId}", [
                'name' => 'Hacked',
                'price' => 1.00,
                'stock' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($maya)
            ->putJson("/dashboard/stores/{$cuTees->slug}/products/{$productId}", [
                'name' => 'CU Fleece Scarf v2',
                'price' => 21.00,
                'stock' => 12,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('product.name', 'CU Fleece Scarf v2');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'CU Fleece Scarf v2',
            'stock' => 12,
        ]);

        $this->actingAs($maya)
            ->deleteJson("/dashboard/stores/{$cuTees->slug}/products/{$productId}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    public function test_vendor_can_assign_only_a_configured_store_subcategory_to_a_product(): void
    {
        $this->seed(DatabaseSeeder::class);

        $maya = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->subcategories = ['Hoodies', 'T-shirts'];
        $store->save();

        $validProduct = $this->actingAs($maya)
            ->postJson("/dashboard/stores/{$store->slug}/products", [
                'name' => 'Campus Hoodie',
                'price' => 25000,
                'stock' => 5,
                'subcategory' => 'Hoodies',
            ])
            ->assertCreated()
            ->json('product');

        $this->assertSame('Hoodies', $validProduct['subcategory']);

        $this->actingAs($maya)
            ->postJson("/dashboard/stores/{$store->slug}/products", [
                'name' => 'Campus Backpack',
                'price' => 18000,
                'stock' => 3,
                'subcategory' => 'Bags',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subcategory');

        $uncategorizedProduct = $this->actingAs($maya)
            ->postJson("/dashboard/stores/{$store->slug}/products", [
                'name' => 'Campus Mug',
                'price' => 3500,
                'stock' => 10,
            ])
            ->assertCreated()
            ->json('product');

        $this->assertNull($uncategorizedProduct['subcategory']);
    }

    public function test_public_storefront_and_checkout_creates_order_with_whatsapp_summary(): void
    {
        $this->seed(DatabaseSeeder::class);

        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $hoodie = Product::where('store_id', $store->id)->where('slug', 'cu-crest-heavyweight-hoodie')->firstOrFail();
        $initialStock = $hoodie->stock;

        $this->getJson('/cu-tees')
            ->assertOk()
            ->assertJsonPath('store.slug', 'cu-tees')
            ->assertJsonFragment(['name' => $hoodie->name]);

        $buyer = $this->verifiedUser([
            'name' => 'Alex Buyer',
            'email' => 'alex.buyer@example.test',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $response = $this->actingAs($buyer)->postJson('/cu-tees/orders', [
            'buyer_name' => 'Alex Rivera',
            'buyer_phone' => '+15550998877',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'pickup_location' => 'Student Union Desk',
            'notes' => 'Size M please',
            'quantities' => [
                $hoodie->id => 2,
            ],
        ])->assertCreated();

        $order = Order::where('buyer_name', 'Alex Rivera')->firstOrFail();
        $this->assertSame($initialStock - 2, $hoodie->fresh()->stock);
        $this->assertSame('37000.00', (string) $order->total);
        $this->assertStringStartsWith('https://wa.me/2348035550142?text=', $response->json('contact_url'));

        $this->getJson("/cu-tees/orders/{$order->order_number}")
            ->assertOk()
            ->assertJsonPath('order.orderNumber', $order->order_number);
    }

    public function test_paystack_checkout_sends_payer_details_and_returns_the_initialization_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.secret_key' => 'sk_test_campus_store',
            'paystack.allow_test_checkout_without_subaccount' => true,
            'paystack.tier_commission_percentages.basic' => 15,
            'paystack.tier_commission_percentages.paid' => 10,
        ]);
        Http::fake([
            'api.paystack.co/transaction/initialize' => function (Request $request) {
                return Http::response([
                    'status' => true,
                    'data' => [
                        'authorization_url' => 'https://checkout.paystack.com/example',
                        'access_code' => 'access-code',
                        'reference' => $request->data()['reference'],
                    ],
                ]);
            },
        ]);

        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->update([
            'accepts_online_payment' => true,
            'paystack_subaccount_code' => 'ACCT_test_store',
        ]);
        $hoodie = Product::where('store_id', $store->id)->where('slug', 'cu-crest-heavyweight-hoodie')->firstOrFail();

        $buyer = $this->verifiedUser([
            'name' => 'Paystack Buyer',
            'email' => 'paystack.buyer@example.test',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $response = $this->actingAs($buyer)->postJson('/cu-tees/orders', [
            'buyer_name' => 'Alexandra Mary Smith',
            'buyer_phone' => '+15550998877',
            'buyer_email' => 'alexandra@example.test',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'paystack',
            'quantities' => [$hoodie->id => 1],
        ])->assertCreated()
            ->assertJsonPath('paystack.access_code', 'access-code');
        $response->assertJsonPath('paystack.reference', $response->json('payment_reference'));

        Http::assertSent(function (Request $request): bool {
            $payload = $request->data();

            return $request->url() === 'https://api.paystack.co/transaction/initialize'
                && $payload['email'] === 'alexandra@example.test'
                && $payload['first_name'] === 'Alexandra'
                && $payload['last_name'] === 'Mary Smith'
                && $payload['phone'] === '+15550998877'
                && $payload['amount'] === 1988750
                && $payload['subaccount'] === 'ACCT_test_store'
                && $payload['bearer'] === 'subaccount'
                && $payload['transaction_charge'] === 277500
                && $payload['metadata']['custom_fields'][1]['value'] === 'Alexandra Mary Smith'
                && $payload['metadata']['custom_fields'][2]['value'] === '+15550998877';
        });

        $order = Order::where('buyer_email', 'alexandra@example.test')->firstOrFail();
        $this->assertSame('Alexandra Mary Smith', $order->buyer_name);
        $this->assertSame('18500.00', (string) $order->total);
        $this->assertSame('19887.50', (string) $order->payment_total);

        $this->getJson("/cu-tees/orders/{$order->order_number}")
            ->assertOk()
            ->assertJsonPath('order.total', 18500)
            ->assertJsonPath('order.amountPaid', 19887.5);
    }

    public function test_basic_and_paid_tier_commissions_split_evenly_between_buyer_and_seller(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.tier_commission_percentages.basic' => 15,
            'paystack.tier_commission_percentages.paid' => 10,
        ]);

        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->update(['paystack_subaccount_code' => 'ACCT_test_store']);
        $paystack = app(PaystackService::class);

        $this->assertSame(0, Store::where('billing_tier', '!=', 'basic')->count());
        $this->assertSame('basic', $store->billing_tier);
        $this->assertSame(107.5, $paystack->customerTotal(100, $store));
        $this->assertSame(1500, $paystack->transactionCharge(100, $store));

        $store->update(['billing_tier' => 'paid']);

        $this->assertSame(10.0, $paystack->commissionPercentageForStore($store));
        $this->assertSame(105.0, $paystack->customerTotal(100, $store));
        $this->assertSame(1000, $paystack->transactionCharge(100, $store));
    }

    public function test_storefront_html_renders_store_specific_open_graph_metadata_and_image_fallbacks(): void
    {
        $this->seed(DatabaseSeeder::class);

        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->tagline = 'Campus wear and everyday gear.';
        $store->cover_image_path = 'https://cdn.example.test/cu-tees-banner.jpg';
        $store->save();

        $this->withoutVite()
            ->get('/cu-tees')
            ->assertOk()
            ->assertSee('property="og:title" content="CU Tees &amp; Hoodies — Campus Store"', false)
            ->assertSee('property="og:description" content="Campus wear and everyday gear."', false)
            ->assertSee('property="og:image" content="https://cdn.example.test/cu-tees-banner.jpg"', false)
            ->assertSee('property="og:url" content="http://localhost/cu-tees"', false);

        $store->tagline = null;
        $store->bio = null;
        $store->cover_image_path = null;
        $store->logo_path = null;
        $store->save();

        $featuredProduct = $store->products()->orderByDesc('stock')->firstOrFail();
        $featuredProduct->image_path = 'products/storefront-card.jpg';
        $featuredProduct->save();

        $this->withoutVite()
            ->get('/cu-tees')
            ->assertOk()
            ->assertSee('content="Discover CU Tees &amp; Hoodies on Campus Store, the Campus Marketplace for Covenant University."', false)
            ->assertSee('content="http://localhost/storage/products/storefront-card.jpg"', false);

        $featuredProduct->image_path = null;
        $featuredProduct->save();

        $store->logo_path = 'stores/cu-tees-logo.png';
        $store->save();

        $this->withoutVite()
            ->get('/cu-tees')
            ->assertOk()
            ->assertSee('content="http://localhost/storage/stores/cu-tees-logo.png"', false);

        $store->logo_path = null;
        $store->save();

        $this->withoutVite()
            ->get('/cu-tees')
            ->assertOk()
            ->assertSee('content="http://localhost/images/campus-store-logo.png"', false);
    }

    public function test_explore_and_stores_directory_filters_stores_and_products(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->getJson('/explore')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'cu-tees'])
            ->assertJsonFragment(['slug' => 'byte-hub']);

        $this->getJson('/stores?category=Tech+%26+Gadgets')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'byte-hub'])
            ->assertJsonMissing(['slug' => 'late-night-bites']);

        $this->getJson('/explore?q=Cold+Brew')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'late-night-bites'])
            ->assertJsonFragment(['name' => 'Finals Week Cold Brew 4-Pack']);
    }
}

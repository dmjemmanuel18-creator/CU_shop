<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_workspace_routes_render_for_the_store_owner(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();

        $this->actingAs($seller)->get('/seller-admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->where('activeStore.slug', 'cu-tees')
                ->has('setup')
                ->has('stats'));
        $this->get('/stores/create?new=1')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Stores/Create'));

        foreach ([
            ['/seller-admin/products', 'Dashboard/Products'],
            ['/seller-admin/orders', 'Dashboard/Orders'],
            ['/seller-admin/customers', 'Dashboard/Customers'],
            ['/seller-admin/analytics', 'Dashboard/Analytics'],
            ['/seller-admin/design', 'Dashboard/FreeDesign'],
            ['/seller-admin/settings', 'Dashboard/Settings'],
        ] as [$url, $component]) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_shop_editor_loads_a_legacy_layout_and_the_public_shop_uses_the_default_sections(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $this->upgradeStoreForTest($store);

        $this->actingAs($seller)->get('/seller-admin/design')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Design')
                ->where('layout.version', 1)
                ->where('layout.sections.0.type', 'hero')
                ->where('layout.sections.3.type', 'catalog'));

        $this->get('/' . $store->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Show')
                ->where('layout.sections.0.type', 'hero')
                ->where('layout.sections.3.type', 'catalog')
                ->where('storefrontChrome.shopName', $store->name));
    }

    public function test_shop_owner_can_publish_a_custom_section_layout_and_footer_links(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $this->upgradeStoreForTest($store);
        $layout = [
            'version' => 1,
            'sections' => [
                ['id' => 'custom-promo', 'type' => 'custom', 'enabled' => true, 'content' => ['heading' => 'Campus drop', 'description' => 'New collection'], 'style' => ['layout' => 'split', 'alignment' => 'center', 'spacing' => 'spacious', 'accentColor' => '#7C3AED']],
                ['id' => 'catalog', 'type' => 'catalog', 'enabled' => true, 'content' => ['heading' => 'Shop the drop'], 'style' => ['layout' => 'wide', 'alignment' => 'left', 'spacing' => 'normal']],
            ],
            'footer' => [
                'copyrightText' => '© Campus Tees',
                'links' => [['id' => 'privacy-policy', 'type' => 'policy', 'label' => 'Privacy policy', 'url' => 'https://example.test/privacy']],
            ],
        ];

        $this->actingAs($seller)->post('/seller-admin/stores/' . $store->slug . '/design', $this->validDesignPayload($layout))
            ->assertRedirect('/seller-admin/design?store=' . $store->slug);

        $store->refresh();
        $this->assertSame('custom-promo', $store->layout_config['sections'][0]['id']);
        $this->assertSame('#7C3AED', $store->layout_config['sections'][0]['style']['accentColor']);

        $this->get('/' . $store->slug)->assertInertia(fn (Assert $page) => $page
            ->where('layout.sections.0.id', 'custom-promo')
            ->where('storefrontChrome.copyrightText', '© Campus Tees')
            ->where('storefrontChrome.links', fn ($links) => $links->contains(fn (array $link) => $link['label'] === 'Privacy policy')));
    }

    public function test_shop_layout_requires_a_visible_catalog_and_safe_footer_urls(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $this->upgradeStoreForTest($store);
        $layout = [
            'version' => 1,
            'sections' => [['id' => 'catalog', 'type' => 'catalog', 'enabled' => false, 'content' => [], 'style' => ['accentColor' => 'green']]],
            'footer' => ['copyrightText' => '', 'links' => [['id' => 'bad-link', 'type' => 'policy', 'label' => 'Policy', 'url' => 'https://']]],
        ];

        $this->actingAs($seller)->postJson('/seller-admin/stores/' . $store->slug . '/design', $this->validDesignPayload($layout))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sections.0.enabled', 'sections.0.style.accentColor', 'footer.links.0.url']);

        $this->assertNull($store->fresh()->layout_config);
    }

    public function test_legacy_design_save_without_a_layout_payload_keeps_custom_section_images(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $this->upgradeStoreForTest($store);
        Storage::fake('public');
        $path = 'stores/sections/' . $store->id . '/legacy-story.webp';
        Storage::disk('public')->put($path, 'existing image');
        $layout = [
            'version' => 1,
            'sections' => [
                ['id' => 'custom-story', 'type' => 'custom', 'enabled' => true, 'content' => ['imagePath' => $path], 'style' => []],
                ['id' => 'catalog', 'type' => 'catalog', 'enabled' => true, 'content' => [], 'style' => []],
            ],
            'footer' => ['copyrightText' => '', 'links' => []],
        ];
        $store->update(['layout_config' => $layout]);
        $payload = $this->validDesignPayload($layout);
        unset($payload['layout_config']);

        $this->actingAs($seller)->post('/seller-admin/stores/' . $store->slug . '/design', $payload)->assertRedirect();

        Storage::disk('public')->assertExists($path);
        $this->assertSame($path, $store->fresh()->layout_config['sections'][0]['content']['imagePath']);
    }

    public function test_product_and_order_pages_use_the_shop_branded_shell(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->where('is_active', true)->firstOrFail();
        $order = Order::where('store_id', $store->id)->firstOrFail();

        $this->get('/' . $store->slug . '/products/' . $product->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Product')
                ->where('store.storefrontChrome.shopSlug', $store->slug)
                ->where('store.storefrontChrome.shopName', $store->name));

        $this->get('/' . $store->slug . '/orders/' . $order->order_number)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/OrderConfirmation')
                ->where('store.storefrontChrome.shopSlug', $store->slug)
                ->where('store.storefrontChrome.shopName', $store->name));
    }

    public function test_custom_section_images_are_saved_and_deleted_when_the_section_is_removed(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $this->upgradeStoreForTest($store);
        Storage::fake('public');
        $layout = [
            'version' => 1,
            'sections' => [
                ['id' => 'custom-story', 'type' => 'custom', 'enabled' => true, 'content' => ['heading' => 'Our story'], 'style' => []],
                ['id' => 'catalog', 'type' => 'catalog', 'enabled' => true, 'content' => [], 'style' => []],
            ],
            'footer' => ['copyrightText' => '', 'links' => []],
        ];

        $this->actingAs($seller)->post('/seller-admin/stores/' . $store->slug . '/design', [
            ...$this->validDesignPayload($layout),
            'section_images' => ['custom-story' => UploadedFile::fake()->image('story.jpg')],
        ])->assertRedirect();

        $path = $store->fresh()->layout_config['sections'][0]['content']['imagePath'];
        Storage::disk('public')->assertExists($path);

        $catalogOnly = [...$layout, 'sections' => [$layout['sections'][1]]];
        $this->post('/seller-admin/stores/' . $store->slug . '/design', $this->validDesignPayload($catalogOnly))->assertRedirect();
        Storage::disk('public')->assertMissing($path);
    }

    private function validDesignPayload(array $layout): array
    {
        return [
            'tagline' => '', 'bio' => '', 'accent_color' => '#059669', 'background_color' => '#F8FAFC',
            'surface_color' => '#FFFFFF', 'text_color' => '#0F172A', 'muted_text_color' => '#64748B',
            'border_color' => '#E2E8F0', 'banner_style' => 'emerald', 'layout_style' => 'grid',
            'announcement_banner' => '', 'layout_config' => json_encode($layout, JSON_THROW_ON_ERROR),
        ];
    }

    private function upgradeStoreForTest(Store $store): void
    {
        $store->update(['billing_tier' => 'paid']);
        $store->user()->update([
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
        ]);
    }

    public function test_seller_cannot_select_another_owners_store_in_workspace(): void
    {
        $this->seed(DatabaseSeeder::class);
        $maya = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();

        $this->actingAs($maya)->get('/seller-admin?store=byte-hub')->assertNotFound();
        $this->get('/dashboard?store=cu-tees')->assertRedirect('/seller-admin?store=cu-tees');
    }

    public function test_vendor_without_a_shop_is_sent_to_selling_options(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'New Seller',
            'email' => 'new-seller@cushop.edu',
            'role' => 'vendor',
            'password' => 'password123',
        ]);

        $this->actingAs($seller)->get('/seller-admin')->assertRedirect('/selling-options');
    }

    public function test_only_vendors_can_create_shops_and_launch_requires_agreement(): void
    {
        $buyer = $this->verifiedUser([
            'name' => 'Campus Buyer',
            'email' => 'buyer@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $this->actingAs($buyer)->postJson('/stores', [
            'agreement' => true,
            'name' => 'Buyer Shop',
            'slug' => 'buyer-shop',
            'category' => 'Apparel',
            'whatsapp_number' => '+2348035550142',
        ])->assertForbidden();

        $seller = $this->verifiedUser([
            'name' => 'New Seller',
            'email' => 'seller@cushop.edu',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $this->actingAs($seller)->postJson('/stores', [
            'name' => 'Seller Shop',
            'slug' => 'seller-shop',
            'category' => 'Apparel',
            'whatsapp_number' => '+2348035550142',
        ])->assertUnprocessable()->assertJsonValidationErrors('agreement');
    }

    public function test_seller_product_management_uses_the_configured_subcategories(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->subcategories = ['Hoodies', 'T-shirts'];
        $store->save();

        $this->actingAs($seller)->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Campus Admin Hoodie',
            'price' => 22000,
            'stock' => 6,
            'subcategory' => 'Hoodies',
        ])->assertCreated()->assertJsonPath('product.subcategory', 'Hoodies');

        $this->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Invalid Admin Product',
            'price' => 12000,
            'stock' => 3,
            'subcategory' => 'Footwear',
        ])->assertUnprocessable()->assertJsonValidationErrors('subcategory');

        $this->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Uncategorized Admin Product',
            'price' => 3500,
            'stock' => 10,
        ])->assertCreated()->assertJsonPath('product.subcategory', null);
    }

    public function test_orders_with_unsettled_or_refunded_payments_cannot_be_fulfilled(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $order = Order::where('order_number', 'CU-ORD-1001')->firstOrFail();
        foreach (['pending', 'review', 'failed', 'refund_pending', 'refunded'] as $paymentStatus) {
            $order->update(['payment_status' => $paymentStatus, 'status' => 'awaiting_payment']);

            $this->actingAs($seller)->patchJson("/seller-admin/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => 'preparing',
            ])->assertUnprocessable()->assertJsonValidationErrors('status');

            $this->assertSame('awaiting_payment', $order->fresh()->status);
        }

        $order->update(['payment_status' => 'contact_pending', 'status' => 'pending']);
        $this->actingAs($seller)->from('/seller-admin/orders')->patch("/seller-admin/stores/{$store->slug}/orders/{$order->id}/status", [
            'status' => 'preparing',
        ])->assertRedirect('/seller-admin/orders');
        $this->assertSame('preparing', $order->fresh()->status);
    }

    public function test_seller_admin_product_write_is_scoped_to_store_owner(): void
    {
        $this->seed(DatabaseSeeder::class);
        $daniel = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();

        $this->actingAs($daniel)->patchJson("/seller-admin/stores/{$store->slug}/products/{$product->id}/active")
            ->assertForbidden();

        $this->postJson("/seller-admin/stores/{$store->slug}/design", $this->validDesignPayload([
            'version' => 1,
            'sections' => [['id' => 'catalog', 'type' => 'catalog', 'enabled' => true, 'content' => [], 'style' => []]],
            'footer' => ['copyrightText' => '', 'links' => []],
        ]))->assertForbidden();
    }

    public function test_product_with_order_history_is_archived_without_removing_its_image(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::whereHas('orderItems')->where('store_id', $store->id)->firstOrFail();
        $product->update(['image_path' => 'products/historic-product.jpg']);
        Storage::fake('public');
        Storage::disk('public')->put('products/historic-product.jpg', 'product image');

        $this->actingAs($seller)->deleteJson("/seller-admin/stores/{$store->slug}/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('archived', true);

        $this->assertFalse($product->fresh()->is_active);
        $this->assertSame('products/historic-product.jpg', $product->fresh()->image_path);
        Storage::disk('public')->assertExists('products/historic-product.jpg');
    }

    public function test_customer_list_paginates_aggregated_phone_groups(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        for ($index = 1; $index <= 26; $index++) {
            Order::create([
                'store_id' => $store->id,
                'order_number' => "CS-CUSTOMER-{$index}",
                'buyer_name' => "Campus Buyer {$index}",
                'buyer_phone' => "+2348000000{$index}",
                'subtotal' => 1000,
                'total' => 1000,
                'payment_status' => 'contact_pending',
            ]);
        }

        $this->actingAs($seller)->get("/seller-admin/customers?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Customers')
                ->where('customers.per_page', 25)
                ->where('customers.total', 27)
                ->has('customers.data', 25));
    }

    public function test_customers_with_different_phone_formatting_are_grouped_and_paid_sales_are_summed(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        Order::create([
            'store_id' => $store->id,
            'order_number' => 'CS-CUSTOMER-PAID',
            'buyer_name' => 'Daniel Okafor',
            'buyer_phone' => '234 802 892 8901',
            'buyer_email' => 'daniel.okafor@cushop.edu',
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'subtotal' => 500,
            'total' => 500,
        ]);

        $this->actingAs($seller)->get("/seller-admin/customers?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('customers.total', 1)
                ->where('customers.data.0.ordersCount', 2)
                ->where('customers.data.0.paidTotal', 500));
    }

    public function test_orders_include_awaiting_payment_in_pending_and_paginate_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        foreach (['pending', 'awaiting_payment'] as $index => $status) {
            Order::create([
                'store_id' => $store->id,
                'order_number' => "CS-PENDING-{$index}",
                'buyer_name' => "Pending Buyer {$index}",
                'buyer_phone' => "+23481000000{$index}",
                'status' => $status,
                'payment_status' => $status === 'pending' ? 'contact_pending' : 'pending',
                'subtotal' => 1000,
                'total' => 1000,
            ]);
        }

        for ($index = 1; $index <= 26; $index++) {
            Order::create([
                'store_id' => $store->id,
                'order_number' => "CS-HISTORY-{$index}",
                'buyer_name' => "History Buyer {$index}",
                'buyer_phone' => "+2348200000{$index}",
                'status' => 'completed',
                'payment_status' => 'contact_pending',
                'subtotal' => 1000,
                'total' => 1000,
            ]);
        }

        $this->actingAs($seller)->get("/seller-admin/orders?store={$store->slug}&filter=pending")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Orders')
                ->where('orders.total', 2)
                ->has('orders.data', 2));

        $this->get("/seller-admin/orders?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.per_page', 25)
                ->where('orders.total', 29)
                ->has('orders.data', 25));
    }
}

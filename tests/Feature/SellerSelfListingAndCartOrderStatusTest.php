<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerSelfListingAndCartOrderStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_sellers_cannot_see_own_listings_in_feeds_or_purchase_from_themselves(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Shop Owner',
            'email' => 'self-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $otherOwner = $this->verifiedUser([
            'name' => 'Other Owner',
            'email' => 'other-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $ownStore = Store::create([
            'user_id' => $owner->id,
            'name' => 'Own Secret Shop',
            'slug' => 'own-secret-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'accepts_whatsapp_orders' => true,
            'offers_pickup' => true,
        ]);

        $otherStore = Store::create([
            'user_id' => $otherOwner->id,
            'name' => 'Other Visible Shop',
            'slug' => 'other-visible-shop',
            'whatsapp_number' => '08033334444',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'accepts_whatsapp_orders' => true,
            'offers_pickup' => true,
        ]);

        $ownProduct = Product::create([
            'store_id' => $ownStore->id,
            'name' => 'Own Hoodie',
            'slug' => 'own-hoodie',
            'price' => 15000,
            'stock' => 5,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $otherProduct = Product::create([
            'store_id' => $otherStore->id,
            'name' => 'Other Tee',
            'slug' => 'other-tee',
            'price' => 8000,
            'stock' => 5,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $directSeller = $this->verifiedUser([
            'name' => 'Direct Seller',
            'email' => 'self-direct@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'free',
            'whatsapp_number' => '08055556666',
            'accepts_whatsapp_orders' => true,
            'password' => 'password123',
        ]);

        $directProduct = Product::create([
            'store_id' => null,
            'user_id' => $directSeller->id,
            'category' => 'Apparel',
            'name' => 'Own Direct Cap',
            'slug' => 'own-direct-cap',
            'price' => 4500,
            'stock' => 3,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        // Shop owner cannot see own store/product on discovery feeds
        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('featuredStores', 1)
                ->where('featuredStores.0.slug', $otherStore->slug)
                ->has('featuredProducts', 2));

        $this->actingAs($owner)
            ->get('/shops')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('shops', 1)
                ->where('shops.0.slug', $otherStore->slug));

        $this->actingAs($owner)
            ->get('/stores')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products', 2));

        // Direct seller cannot see own direct product on /stores
        $this->actingAs($directSeller)
            ->get('/stores')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products', 2));

        // Shop owner CAN still view own storefront and own product page with isOwnStore = true
        $this->actingAs($owner)
            ->get("/{$ownStore->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('store.isOwnStore', true)
                ->has('products', 1));

        $this->actingAs($owner)
            ->get("/{$ownStore->slug}/products/{$ownProduct->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('store.isOwnStore', true));

        // Direct seller CAN still preview own item with isOwnStore = true
        $this->actingAs($directSeller)
            ->get("/items/{$directProduct->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('store.isOwnStore', true));

        // Self-purchase is blocked in cart API and checkout endpoints
        $this->actingAs($owner)
            ->putJson('/api/cart/items', ['product_id' => $ownProduct->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $this->actingAs($owner)
            ->postJson("/{$ownStore->slug}/orders", [
                'buyer_name' => 'Shop Owner',
                'buyer_phone' => '08011112222',
                'fulfillment_type' => 'campus_pickup',
                'payment_method' => 'contact',
                'contact_method' => 'whatsapp',
                'quantities' => [$ownProduct->id => 1],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantities');

        $this->actingAs($directSeller)
            ->putJson('/api/cart/items', ['product_id' => $directProduct->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $this->actingAs($directSeller)
            ->postJson("/items/{$directProduct->slug}/orders", [
                'buyer_name' => 'Direct Seller',
                'buyer_phone' => '08055556666',
                'fulfillment_type' => 'campus_pickup',
                'payment_method' => 'contact',
                'contact_method' => 'whatsapp',
                'quantities' => [$directProduct->id => 1],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantities');

        // Shop owner CAN still purchase from OTHER shops
        $this->actingAs($owner)
            ->putJson('/api/cart/items', ['product_id' => $otherProduct->id, 'quantity' => 1])
            ->assertOk();
    }

    public function test_cart_returns_recent_order_status_and_track_url_after_checkout(): void
    {
        $buyer = $this->verifiedUser([
            'name' => 'Campus Buyer',
            'email' => 'cart-status-buyer@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $owner = $this->verifiedUser([
            'name' => 'Vendor One',
            'email' => 'cart-status-vendor@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);
        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'Snack Spot',
            'slug' => 'snack-spot',
            'whatsapp_number' => '08099990000',
            'category' => 'Food & Snacks',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);
        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Meat Pie',
            'slug' => 'meat-pie',
            'price' => 1200,
            'stock' => 20,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $order = Order::create([
            'order_number' => 'CS-TRACKTEST1',
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'buyer_name' => $buyer->name,
            'buyer_email' => $buyer->email,
            'buyer_phone' => '08012345678',
            'fulfillment_type' => 'campus_pickup',
            'subtotal' => 2400,
            'delivery_fee' => 0,
            'total' => 2400,
            'status' => 'preparing',
            'payment_method' => 'contact',
            'payment_status' => 'pending',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 1200,
            'quantity' => 2,
            'line_total' => 2400,
        ]);

        $this->actingAs($buyer)
            ->get('/cart')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart')
                ->has('recentOrders', 1)
                ->where('recentOrders.0.orderNumber', 'CS-TRACKTEST1')
                ->where('recentOrders.0.storeSlug', $store->slug)
                ->where('recentOrders.0.status', 'preparing')
                ->where('recentOrders.0.statusLabel', 'Preparing')
                ->where('recentOrders.0.productIds.0', $product->id)
                ->where('recentOrders.0.orderUrl', route('orders.show', ['orderNumber' => 'CS-TRACKTEST1'])));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use App\Models\Store;
use App\Models\UserNotification;
use App\Support\StoreHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase2FulfillmentAndDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_campus_pickup_order_generates_code_and_supports_optional_verification_on_completion(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Pickup Shop Owner',
            'email' => 'pickup-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Pickup Buyer',
            'email' => 'pickup-buyer@cushop.edu',
            'role' => 'buyer',
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'Campus Pickup Shop',
            'slug' => 'campus-pickup-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Food',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'offers_pickup' => true,
            'pickup_location' => 'Chapel Walk',
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-PICKUP01',
            'buyer_name' => $buyer->name,
            'buyer_email' => $buyer->email,
            'buyer_phone' => '08099998888',
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Chapel Walk',
            'subtotal' => 2500,
            'total' => 2500,
            'status' => 'ready_for_pickup',
            'payment_status' => 'paid',
            'payment_method' => 'paystack',
        ]);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $order->pickup_code);

        // Buyer sees pickup code on their order detail page.
        $this->actingAs($buyer)
            ->get('/orders/' . $order->order_number)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.pickupCode', $order->pickup_code)
                ->where('order.pickupVerifiedAt', null));

        // Seller does NOT receive the raw pickup code in seller-admin orders list.
        $this->actingAs($owner)
            ->get('/seller-admin/orders?store=' . $store->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.data.0.hasPickupCode', true)
                ->missing('orders.data.0.pickupCode'));

        // Entering a wrong code fails validation.
        $wrongCode = $order->pickup_code === '000000' ? '111111' : '000000';
        $this->actingAs($owner)
            ->patch("/seller-admin/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => 'completed',
                'pickup_code' => $wrongCode,
            ])
            ->assertSessionHasErrors('pickup_code');

        $this->assertSame('ready_for_pickup', $order->fresh()->status);

        // Entering the matching code completes the order and stamps pickup_verified_at.
        $this->actingAs($owner)
            ->patch("/seller-admin/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => 'completed',
                'pickup_code' => $order->pickup_code,
            ])
            ->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->pickup_verified_at);

        // Optional override: leaving pickup_code blank still allows completion without code.
        $overrideOrder = Order::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-PICKUP02',
            'buyer_name' => $buyer->name,
            'buyer_email' => $buyer->email,
            'buyer_phone' => '08099998888',
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Chapel Walk',
            'subtotal' => 1500,
            'total' => 1500,
            'status' => 'ready_for_pickup',
            'payment_status' => 'contact_pending',
            'payment_method' => 'whatsapp',
        ]);

        $this->actingAs($owner)
            ->patch("/seller-admin/stores/{$store->slug}/orders/{$overrideOrder->id}/status", [
                'status' => 'completed',
            ])
            ->assertSessionHasNoErrors();

        $overrideOrder->refresh();
        $this->assertSame('completed', $overrideOrder->status);
        $this->assertNull($overrideOrder->pickup_verified_at);
    }

    public function test_open_now_hours_evaluation_and_shops_filter(): void
    {
        $mondayNoon = CarbonImmutable::parse('2026-12-21 12:00:00', 'Africa/Lagos'); // Monday
        $openHours = ['monday' => ['open' => true, 'start' => '09:00', 'end' => '18:00']];
        $closedHours = ['Monday' => ['open' => false, 'start' => '09:00', 'end' => '18:00']];

        $this->assertTrue(StoreHours::status($openHours, $mondayNoon)['isOpenNow']);
        $this->assertFalse(StoreHours::status($closedHours, $mondayNoon)['isOpenNow']);

        $owner = $this->verifiedUser([
            'name' => 'Hours Owner',
            'email' => 'hours-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $allDayOpen = [];
        $allDayClosed = [];
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
            $allDayOpen[$day] = ['open' => true, 'start' => '00:00', 'end' => '23:59'];
            $allDayClosed[$day] = ['open' => false, 'start' => '09:00', 'end' => '17:00'];
        }

        $openStore = Store::create([
            'user_id' => $owner->id,
            'name' => 'Always Open Mart',
            'slug' => 'always-open-mart',
            'whatsapp_number' => '08011112222',
            'category' => 'Food',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'operating_hours' => $allDayOpen,
        ]);

        Store::create([
            'user_id' => $owner->id,
            'name' => 'Always Closed Mart',
            'slug' => 'always-closed-mart',
            'whatsapp_number' => '08011113333',
            'category' => 'Food',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'operating_hours' => $allDayClosed,
        ]);

        $this->get('/shops?open_now=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('shops', 1)
                ->where('shops.0.slug', $openStore->slug)
                ->where('shops.0.isOpenNow', true)
                ->where('filters.open_now', true));
    }

    public function test_back_in_stock_waitlist_subscribes_and_notifies_on_restock(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Restock Owner',
            'email' => 'restock-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => 'password123',
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Waiting Buyer',
            'email' => 'waiting-buyer@cushop.edu',
            'role' => 'buyer',
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'Restock Shop',
            'slug' => 'restock-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Electronics',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $outOfStockProduct = Product::create([
            'store_id' => $store->id,
            'name' => 'USB-C Hub',
            'slug' => 'usb-c-hub',
            'price' => 12000,
            'stock' => 0,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        $inStockProduct = Product::create([
            'store_id' => $store->id,
            'name' => 'Mouse Pad',
            'slug' => 'mouse-pad',
            'price' => 3000,
            'stock' => 5,
            'is_active' => true,
            'moderation_status' => 'approved',
        ]);

        // Cannot subscribe to an in-stock item.
        $this->actingAs($buyer)
            ->post('/stock-alerts', [
                'product_id' => $inStockProduct->id,
            ])
            ->assertSessionHasErrors('product_id');

        // Subscribe to out-of-stock item.
        $this->actingAs($buyer)
            ->post('/stock-alerts', [
                'product_id' => $outOfStockProduct->id,
            ])
            ->assertSessionHasNoErrors();

        $alert = StockAlert::where('product_id', $outOfStockProduct->id)->first();
        $this->assertNotNull($alert);
        $this->assertSame($buyer->email, $alert->email);
        $this->assertNull($alert->notified_at);

        // Restocking from 0 -> 5 triggers notification & stamps notified_at.
        $outOfStockProduct->update(['stock' => 5]);

        $alert->refresh();
        $this->assertNotNull($alert->notified_at);
        $this->assertSame(
            1,
            UserNotification::where('user_id', $buyer->id)
                ->where('type', 'buyer.back_in_stock')
                ->count()
        );

        // Variant-level waitlist also triggers when variant restocks from 0 -> 3.
        $variant = ProductVariant::create([
            'product_id' => $outOfStockProduct->id,
            'name' => 'Space Gray',
            'stock' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($buyer)
            ->post('/stock-alerts', [
                'product_id' => $outOfStockProduct->id,
                'product_variant_id' => $variant->id,
            ])
            ->assertSessionHasNoErrors();

        $variantAlert = StockAlert::where('product_variant_id', $variant->id)->first();
        $this->assertNotNull($variantAlert);

        $variant->update(['stock' => 3]);
        $this->assertNotNull($variantAlert->fresh()->notified_at);
        $this->assertSame(
            2,
            UserNotification::where('user_id', $buyer->id)
                ->where('type', 'buyer.back_in_stock')
                ->count()
        );
    }
}

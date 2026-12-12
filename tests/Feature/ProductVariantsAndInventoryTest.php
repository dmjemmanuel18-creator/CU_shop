<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductVariantsAndInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_variants_checkout_low_stock_alert_and_bulk_restock(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        $this->actingAs($seller)->post("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'CU Jersey',
            'price' => 12000,
            'stock' => 10,
            'low_stock_threshold' => 2,
            'is_active' => true,
            'variants' => [
                ['name' => 'Black / M', 'size' => 'M', 'color' => 'Black', 'price' => 12500, 'stock' => 4, 'low_stock_threshold' => 2],
                ['name' => 'White / L', 'size' => 'L', 'color' => 'White', 'price' => 13000, 'stock' => 6, 'low_stock_threshold' => 2],
            ],
        ])->assertRedirect();

        $product = Product::where('name', 'CU Jersey')->firstOrFail();
        $this->assertSame(10, $product->stock);
        $variantM = ProductVariant::where('product_id', $product->id)->where('name', 'Black / M')->firstOrFail();

        // Buy 2 of Black / M -> variant stock drops to 2 (at threshold -> triggers low-stock email).
        $buyer = $this->verifiedUser([
            'name' => 'Variant Buyer',
            'email' => 'variant.buyer@example.test',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $this->actingAs($buyer)->postJson("/{$store->slug}/orders", [
            'buyer_name' => 'Kemi Ade',
            'buyer_phone' => '08022223333',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'variant_quantities' => [$variantM->id => 2],
        ])->assertCreated();

        $this->assertSame(2, $variantM->fresh()->stock);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(1, NotificationLog::where('event_type', 'seller.low_stock')->count());

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('Black / M', $order->items()->firstOrFail()->variant_name);
        $this->assertSame('25000.00', (string) $order->total);

        // Inventory page & bulk restock.
        $this->actingAs($seller)->get("/seller-admin/inventory?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Inventory')
                ->where('lowStockAlerts.0.variantId', $variantM->id));

        $this->actingAs($seller)->post("/seller-admin/stores/{$store->slug}/inventory/bulk", [
            'variants' => [
                ['id' => $variantM->id, 'stock' => 15, 'low_stock_threshold' => 3],
            ],
        ])->assertRedirect();

        $this->assertSame(15, $variantM->fresh()->stock);
        $this->assertSame(21, $product->fresh()->stock);
    }
}

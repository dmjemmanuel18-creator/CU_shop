<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_campus_marketplace_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('stores', 4);
        $this->assertDatabaseCount('products', 9);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('order_items', 4);

        $maya = User::with('stores')->where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $this->assertCount(2, $maya->stores);

        $order = Order::with(['store', 'items.product'])->where('order_number', 'CU-ORD-1001')->firstOrFail();
        $this->assertSame('CU Tees & Hoodies', $order->store->name);
        $this->assertCount(2, $order->items);
        $this->assertSame('27000.00', (string) $order->total);

        $product = Product::with('store')->where('slug', '6-in-1-usb-c-campus-hub')->firstOrFail();
        $this->assertSame('byte-hub', $product->store->slug);
    }

    public function test_database_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, User::count());
        $this->assertSame(4, Store::count());
        $this->assertSame(9, Product::count());
        $this->assertSame(2, Order::count());
        $this->assertSame(4, OrderItem::count());
    }
}

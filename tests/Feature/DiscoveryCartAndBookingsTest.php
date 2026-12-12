<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DiscoveryCartAndBookingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_multi_image_gallery_upload_primary_switch_and_delete(): void
    {
        Storage::fake('public');
        config()->set('filesystems.media_disk', 'public');

        $seller = $this->verifiedUser([
            'name' => 'Gallery Seller',
            'email' => 'gallery@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Studio Prints',
            'slug' => 'studio-prints',
            'whatsapp_number' => '+2348011122233',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $createRes = $this->actingAs($seller)->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Multi Photo Tee',
            'price' => 3500,
            'stock' => 10,
            'is_active' => true,
            'images' => [
                UploadedFile::fake()->image('front.png', 800, 800),
                UploadedFile::fake()->image('back.png', 800, 800),
            ],
        ])->assertCreated();

        $productId = $createRes->json('product.id');
        $product = Product::with('images')->findOrFail($productId);
        $this->assertCount(2, $product->images);
        $secondImage = $product->images[1];

        $this->actingAs($seller)->putJson("/seller-admin/stores/{$store->slug}/products/{$product->id}", [
            'name' => 'Multi Photo Tee',
            'price' => 3500,
            'stock' => 10,
            'is_active' => true,
            'primary_image_id' => $secondImage->id,
            'remove_image_ids' => [$product->images[0]->id],
        ])->assertOk();

        $product->refresh();
        $this->assertCount(1, $product->images()->get());
        $this->assertSame($secondImage->path, $product->image_path);
    }

    public function test_marketplace_filters_and_sorting_work_on_stores_and_shops(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Filter Seller',
            'email' => 'filter@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $danielStore = Store::create([
            'user_id' => $seller->id,
            'name' => 'Daniel Snacks',
            'slug' => 'daniel-snacks',
            'whatsapp_number' => '+2348011122244',
            'category' => 'Food & Snacks',
            'campus_zone' => 'Daniel Hall',
            'status' => 'active',
            'is_active' => true,
        ]);

        $maryStore = Store::create([
            'user_id' => $seller->id,
            'name' => 'Mary Crafts',
            'slug' => 'mary-crafts',
            'whatsapp_number' => '+2348011122255',
            'category' => 'Apparel',
            'campus_zone' => 'Mary Hall',
            'status' => 'active',
            'is_active' => true,
        ]);

        Product::create([
            'store_id' => $danielStore->id,
            'name' => 'Chinchin Jar',
            'slug' => 'chinchin-jar',
            'price' => 1500,
            'stock' => 5,
            'is_active' => true,
        ]);
        Product::create([
            'store_id' => $danielStore->id,
            'name' => 'Out Of Stock Drink',
            'slug' => 'out-drink',
            'price' => 500,
            'stock' => 0,
            'is_active' => true,
        ]);
        Product::create([
            'store_id' => $maryStore->id,
            'name' => 'Beaded Tote',
            'slug' => 'beaded-tote',
            'price' => 8000,
            'stock' => 3,
            'is_active' => true,
        ]);

        $res = $this->getJson('/stores?hall=Daniel%20Hall&in_stock=1&min_price=1000&sort=price_asc')
            ->assertOk();
        $products = $res->json('products');
        $this->assertCount(1, $products);
        $this->assertSame('Chinchin Jar', $products[0]['name']);

        $shopsRes = $this->getJson('/shops?hall=Mary%20Hall')->assertOk();
        $this->assertCount(1, $shopsRes->json('shops'));
        $this->assertSame('Mary Crafts', $shopsRes->json('shops.0.name'));
    }

    public function test_synced_cart_multi_store_checkout_and_service_booking_flow(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Service Seller',
            'email' => 'service@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Campus Buyer',
            'email' => 'buyer@gmail.com',
            'role' => 'customer',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $storeOne = Store::create([
            'user_id' => $seller->id,
            'name' => 'Hall Bites',
            'slug' => 'hall-bites',
            'whatsapp_number' => '+2348022233344',
            'category' => 'Food & Snacks',
            'offers_pickup' => true,
            'pickup_location' => 'John Hall',
            'status' => 'active',
            'is_active' => true,
        ]);

        $storeTwo = Store::create([
            'user_id' => $seller->id,
            'name' => 'Braids & Cuts',
            'slug' => 'braids-and-cuts',
            'whatsapp_number' => '+2348022233355',
            'category' => 'Campus Services',
            'business_type' => 'services',
            'offers_pickup' => true,
            'pickup_location' => 'Lydia Hall',
            'status' => 'active',
            'is_active' => true,
        ]);

        $p1 = Product::create([
            'store_id' => $storeOne->id,
            'name' => 'Meat Pie',
            'slug' => 'meat-pie',
            'price' => 1200,
            'stock' => 10,
            'is_active' => true,
        ]);

        $p2 = Product::create([
            'store_id' => $storeTwo->id,
            'name' => 'Knotless Braids Session',
            'slug' => 'knotless-braids',
            'price' => 9500,
            'stock' => 5,
            'is_active' => true,
            'is_service' => true,
            'service_duration_minutes' => 120,
            'requires_booking_slot' => true,
        ]);

        $this->actingAs($buyer)->postJson('/api/cart/merge', [
            'items' => [
                ['id' => $p1->id, 'quantity' => 2],
                ['id' => $p2->id, 'quantity' => 1],
            ],
        ])->assertOk()->assertJsonCount(2, 'items');

        $this->assertDatabaseCount('cart_items', 2);

        $multiRes = $this->actingAs($buyer)->postJson('/cart/checkout-multi', [
            'buyer_name' => 'Campus Buyer',
            'buyer_phone' => '+2348091234567',
            'items' => [
                ['store_slug' => $storeOne->slug, 'product_id' => $p1->id, 'quantity' => 2],
                ['store_slug' => $storeTwo->slug, 'product_id' => $p2->id, 'quantity' => 1],
            ],
            'shops' => [
                $storeOne->slug => ['fulfillment_type' => 'campus_pickup', 'payment_method' => 'contact', 'contact_method' => 'whatsapp'],
                $storeTwo->slug => ['fulfillment_type' => 'campus_pickup', 'payment_method' => 'contact', 'contact_method' => 'whatsapp'],
            ],
        ])->assertCreated();

        $groupId = $multiRes->json('group_id');
        $this->assertCount(2, Order::where('checkout_group_id', $groupId)->get());
        $this->assertSame(0, CartItem::where('user_id', $buyer->id)->count());

        $this->get("/checkout-groups/{$groupId}")->assertOk();

        $bookingRes = $this->actingAs($buyer)->postJson("/{$storeTwo->slug}/products/{$p2->id}/bookings", [
            'buyer_name' => 'Campus Buyer',
            'buyer_phone' => '+2348091234567',
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'time_slot' => '10:00 AM',
            'location_note' => 'Lydia Hall room 104',
        ])->assertCreated();

        $bookingId = $bookingRes->json('booking.id');
        $this->actingAs($seller)->patch("/seller-admin/stores/{$storeTwo->slug}/bookings/{$bookingId}", [
            'status' => 'confirmed',
            'seller_note' => 'See you at 10 AM!',
        ])->assertRedirect();

        $this->assertSame('confirmed', ServiceBooking::findOrFail($bookingId)->status);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampusMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_and_create_multiple_stores(): void
    {
        $this->postJson('/register', [
            'name' => 'Jordan Lee',
            'email' => 'jordan.lee@cushop.edu',
            'student_id' => 'CU-2026-0999',
            'phone' => '+15550999999',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $this->assertAuthenticated();

        $this->postJson('/stores', [
            'name' => 'Campus Kicks',
            'slug' => 'campus-kicks',
            'category' => 'Apparel',
            'whatsapp_number' => '+15550999999',
            'bio' => 'Cleaned and restored sneakers.',
        ])->assertCreated()
            ->assertJsonPath('store.slug', 'campus-kicks');

        $this->postJson('/stores', [
            'name' => 'Dorm Prints',
            'slug' => 'dorm-prints',
            'category' => 'Dorm & Essentials',
            'whatsapp_number' => '+15550999999',
            'bio' => 'Custom wall posters.',
        ])->assertCreated()
            ->assertJsonPath('store.slug', 'dorm-prints');

        $user = User::where('email', 'jordan.lee@cushop.edu')->firstOrFail();
        $this->assertCount(2, $user->stores);
    }

    public function test_reserved_store_slug_is_rejected(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@cushop.edu',
            'password' => 'password123',
        ]);

        $this->actingAs($user)
            ->postJson('/stores', [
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

        $response = $this->postJson('/cu-tees/orders', [
            'buyer_name' => 'Alex Rivera',
            'buyer_phone' => '+15550998877',
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Student Union Desk',
            'notes' => 'Size M please',
            'quantities' => [
                $hoodie->id => 2,
            ],
        ])->assertCreated();

        $order = Order::where('buyer_name', 'Alex Rivera')->firstOrFail();
        $this->assertSame($initialStock - 2, $hoodie->fresh()->stock);
        $this->assertSame('37000.00', (string) $order->total);
        $this->assertStringStartsWith('https://wa.me/2348035550142?text=', $response->json('whatsapp_url'));

        $this->getJson("/cu-tees/orders/{$order->order_number}")
            ->assertOk()
            ->assertJsonPath('order.order_number', $order->order_number);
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

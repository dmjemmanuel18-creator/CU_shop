<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BuyerExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_order_tracking_and_scoped_guest_lookup(): void
    {
        $this->seed(DatabaseSeeder::class);

        $buyer = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $order->update(['buyer_email' => $buyer->email]);

        $this->actingAs($buyer)
            ->get('/orders?q=' . urlencode($order->order_number))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->has('orders.data', 1)
                ->where('orders.data.0.orderNumber', $order->order_number));

        $this->actingAs($buyer)
            ->get("/orders/{$order->order_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Show')
                ->where('order.orderNumber', $order->order_number));

        // Wrong contact must NOT leak the order.
        $this->post('/track-order', [
            'order_number' => $order->order_number,
            'contact' => 'wrong-person@cushop.edu',
        ])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Orders/Track')
            ->where('searched', true)
            ->where('order', null));

        // Matching email returns the order.
        $this->post('/track-order', [
            'order_number' => $order->order_number,
            'contact' => $buyer->email,
        ])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Orders/Track')
            ->where('order.orderNumber', $order->order_number));
    }

    public function test_favorites_verified_reviews_seller_reply_and_reports(): void
    {
        $this->seed(DatabaseSeeder::class);

        $buyer = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();
        $completedOrder = Order::where('order_number', 'CU-ORD-1001')->firstOrFail();

        // Favorites toggle for store & product.
        $this->actingAs($buyer)->post("/favorites/stores/{$store->slug}")->assertRedirect();
        $this->actingAs($buyer)->post("/favorites/products/{$product->id}")->assertRedirect();

        $this->actingAs($buyer)->get('/favorites')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Favorites/Index')
                ->has('stores', 1)
                ->has('products', 1));

        // Verified purchase review.
        $itemProductId = $completedOrder->items()->firstOrFail()->product_id;
        $this->actingAs($buyer)->post("/orders/{$completedOrder->order_number}/reviews", [
            'product_id' => $itemProductId,
            'rating' => 5,
            'title' => 'Great hoodie',
            'body' => 'Delivered on time at Student Union.',
        ])->assertRedirect();

        // Duplicate review rejected.
        $this->actingAs($buyer)->post("/orders/{$completedOrder->order_number}/reviews", [
            'product_id' => $itemProductId,
            'rating' => 4,
        ])->assertSessionHasErrors('rating');

        $review = Review::firstOrFail();

        // Seller reply.
        $this->actingAs($seller)->post("/seller-admin/stores/{$store->slug}/reviews/{$review->id}/reply", [
            'seller_reply' => 'Thanks for supporting CU Tees!',
        ])->assertRedirect();
        $this->assertSame('Thanks for supporting CU Tees!', $review->fresh()->seller_reply);

        // Listing report.
        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'reason' => 'Incorrect sizing chart',
            'details' => 'Missing XL measurements.',
        ])->assertRedirect();
        $this->assertDatabaseHas('moderation_reports', [
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'status' => 'open',
        ]);
    }
}

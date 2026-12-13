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
                ->has('stores.data', 1)
                ->has('products.data', 1));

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

    public function test_users_can_leave_direct_shop_and_product_reviews_optionally(): void
    {
        $this->seed(DatabaseSeeder::class);

        $reviewer = $this->verifiedUser([
            'name' => 'Campus Reviewer',
            'email' => 'campus.reviewer@example.com',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->where('is_active', true)->firstOrFail();

        // Storefront & product pages show review capability to signed-in users.
        $this->actingAs($reviewer)->get("/{$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Show')
                ->where('canReviewStore', true)
                ->where('hasReviewedStore', false));

        $this->actingAs($reviewer)->get("/{$store->slug}/products/{$product->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Product')
                ->where('canReviewProduct', true)
                ->where('hasReviewedProduct', false));

        // Direct shop review without headline or body (both optional).
        $this->actingAs($reviewer)->post("/{$store->slug}/reviews", [
            'rating' => 5,
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'store_id' => $store->id,
            'product_id' => null,
            'user_id' => $reviewer->id,
            'order_id' => null,
            'rating' => 5,
        ]);

        // Duplicate direct shop review is blocked.
        $this->actingAs($reviewer)->post("/{$store->slug}/reviews", [
            'rating' => 4,
        ])->assertSessionHasErrors('rating');

        // Direct product review with optional headline and body.
        $this->actingAs($reviewer)->post("/{$store->slug}/products/{$product->slug}/reviews", [
            'rating' => 4,
            'title' => 'Soft fabric',
            'body' => 'Fits great and looks clean.',
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $reviewer->id,
            'order_id' => null,
            'rating' => 4,
            'title' => 'Soft fabric',
        ]);

        // Store owner cannot review their own shop or product.
        $this->actingAs($seller)->post("/{$store->slug}/reviews", ['rating' => 5])
            ->assertSessionHasErrors('rating');
        $this->actingAs($seller)->post("/{$store->slug}/products/{$product->slug}/reviews", ['rating' => 5])
            ->assertSessionHasErrors('rating');

        // Storefront and product pages reflect the published reviews.
        $this->actingAs($reviewer)->get("/{$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canReviewStore', false)
                ->where('hasReviewedStore', true)
                ->where('ratingSummary.count', 2));

        $this->actingAs($reviewer)->get("/{$store->slug}/products/{$product->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canReviewProduct', false)
                ->where('hasReviewedProduct', true)
                ->where('ratingSummary.count', 1)
                ->where('reviews.0.title', 'Soft fabric'));
    }

    public function test_sellers_can_optionally_add_and_update_product_specifications_and_useful_info(): void
    {
        $this->seed(DatabaseSeeder::class);

        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        // Optional: product without specs or useful_info works cleanly.
        $this->actingAs($seller)->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Plain Tote',
            'price' => 2500,
            'stock' => 10,
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('product.specifications', null)
            ->assertJsonPath('product.useful_info', null);

        // With specifications and useful_info.
        $create = $this->actingAs($seller)->postJson("/seller-admin/stores/{$store->slug}/products", [
            'name' => 'Heavyweight Varsity Jacket',
            'price' => 24000,
            'stock' => 5,
            'specifications' => [
                ['label' => 'Material', 'value' => '80% Cotton, 20% Fleece'],
                ['label' => 'Fit', 'value' => 'Relaxed unisex'],
            ],
            'useful_info' => 'Wash inside out with cold water. Available for pickup at Student Union.',
            'is_active' => true,
        ])->assertCreated();

        $productSlug = $create->json('product.slug');
        $productId = $create->json('product.id');

        $this->get("/{$store->slug}/products/{$productSlug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Product')
                ->where('product.specifications.0.label', 'Material')
                ->where('product.specifications.0.value', '80% Cotton, 20% Fleece')
                ->where('product.specifications.1.label', 'Fit')
                ->where('product.usefulInfo', 'Wash inside out with cold water. Available for pickup at Student Union.'));

        // Partial spec row without a value is rejected cleanly.
        $this->actingAs($seller)->putJson("/seller-admin/stores/{$store->slug}/products/{$productId}", [
            'name' => 'Heavyweight Varsity Jacket',
            'price' => 24000,
            'stock' => 5,
            'specifications' => [
                ['label' => 'Material', 'value' => ''],
            ],
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('specifications.0.value');
    }
}

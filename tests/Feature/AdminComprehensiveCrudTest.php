<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\CategoryArtwork;
use App\Models\Coupon;
use App\Models\Favorite;
use App\Models\ModerationReport;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\OrderMessage;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminComprehensiveCrudTest extends TestCase
{
    use RefreshDatabase;

    private function createPlatformAdmin(): User
    {
        $admin = $this->verifiedUser([
            'name' => 'Root Platform Admin',
            'email' => 'root-admin@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'RootAdminPass123!',
        ]);

        return $admin;
    }

    public function test_non_admins_cannot_hit_new_admin_crud_endpoints(): void
    {
        $this->seed(DatabaseSeeder::class);
        $vendor = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();

        $this->actingAs($vendor)->post('/admin/users', [])->assertForbidden();
        $this->actingAs($vendor)->post('/admin/stores', [])->assertForbidden();
        $this->actingAs($vendor)->get('/admin/coupons')->assertForbidden();
        $this->actingAs($vendor)->get('/admin/bookings')->assertForbidden();
        $this->actingAs($vendor)->get('/admin/categories')->assertForbidden();
        $this->actingAs($vendor)->get('/admin/engagement')->assertForbidden();
    }

    public function test_admin_can_provision_gmail_login_and_link_existing_gmail_to_manage_shop(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->createPlatformAdmin();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        // Owner needs active shop plan so store subscription inheritance works cleanly.
        $store->user->forceFill([
            'seller_tier' => 'paid',
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
        ])->save();

        // 1. Admin creates a brand-new Gmail + password login for this shop.
        $this->actingAs($admin)
            ->post("/admin/stores/{$store->slug}/access", [
                'mode' => 'create',
                'name' => 'CU Tees Co-Manager',
                'email' => 'cutees.helper@gmail.com',
                'password' => 'HelperPass123!',
                'access_role' => 'manager',
                'grant_shop_access' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('provisionedCredentials', function (array $creds) use ($store): bool {
                return $creds['email'] === 'cutees.helper@gmail.com'
                    && $creds['password'] === 'HelperPass123!'
                    && $creds['storeSlug'] === $store->slug
                    && $creds['role'] === 'manager';
            });

        $helper = User::where('email', 'cutees.helper@gmail.com')->firstOrFail();
        $this->assertTrue($helper->hasVerifiedEmail());
        $this->assertTrue($store->isManagedBy($helper));

        // 2. Log out admin and log in using the provisioned Gmail + password credentials.
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'cutees.helper@gmail.com',
            'password' => 'HelperPass123!',
        ])->assertRedirect(route('explore'));

        $this->actingAs($helper)
            ->get("/seller-admin?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->where('activeStore.slug', $store->slug));

        $this->actingAs($helper)
            ->post("/seller-admin/stores/{$store->slug}/products", [
                'name' => 'Manager Added Tote',
                'price' => 4500,
                'stock' => 7,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'name' => 'Manager Added Tote',
        ]);

        // 3. Admin links another existing Gmail user, resets password, and transfers primary ownership.
        $existingGmailUser = $this->verifiedUser([
            'name' => 'Existing Gmail Owner',
            'email' => 'owner.transfer@gmail.com',
            'role' => 'customer',
            'password' => 'OldPassword123!',
        ]);

        $this->actingAs($admin)
            ->post("/admin/stores/{$store->slug}/access", [
                'mode' => 'link',
                'user_id' => $existingGmailUser->id,
                'new_password' => 'TransferredPass99!',
                'access_role' => 'owner',
                'grant_shop_access' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('provisionedCredentials', fn (array $creds) => $creds['email'] === 'owner.transfer@gmail.com' && $creds['role'] === 'owner');

        $store->refresh();
        $this->assertSame($existingGmailUser->id, $store->user_id);

        // 4. Admin revokes helper access and verifies helper can no longer manage that shop.
        $this->actingAs($admin)
            ->delete("/admin/stores/{$store->slug}/access/{$helper->id}")
            ->assertRedirect();

        $this->assertFalse($store->fresh()->isManagedBy($helper));
        $this->actingAs($helper)
            ->postJson("/seller-admin/stores/{$store->slug}/products", [
                'name' => 'Blocked After Revoke',
                'price' => 2000,
                'stock' => 2,
            ])
            ->assertForbidden();
    }

    public function test_admin_comprehensive_crud_across_all_site_resources(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->createPlatformAdmin();

        // --- USERS CRUD ---
        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Crud Created Vendor',
            'email' => 'crud-vendor@gmail.com',
            'password' => 'VendorPass123!',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'subscription_days' => 30,
            'mark_verified' => true,
        ])->assertRedirect();

        $createdUser = User::where('email', 'crud-vendor@gmail.com')->firstOrFail();
        $this->assertTrue($createdUser->hasActiveProPlan());

        $this->actingAs($admin)->put("/admin/users/{$createdUser->id}", [
            'name' => 'Crud Updated Vendor',
            'email' => 'crud-vendor@gmail.com',
            'role' => 'vendor',
            'phone' => '+2348012345678',
            'seller_tier' => 'basic',
        ])->assertRedirect();

        $this->assertSame('Crud Updated Vendor', $createdUser->fresh()->name);
        $this->assertSame('basic', $createdUser->fresh()->seller_tier);

        // --- STORES + INLINE OWNER PROVISIONING + VERIFICATION REQUESTS CRUD ---
        $this->actingAs($admin)->post('/admin/stores', [
            'owner_mode' => 'create',
            'owner_name' => 'Brand New Shop Owner',
            'owner_email' => 'brandnewshop@gmail.com',
            'owner_password' => 'ShopOwnerPass123!',
            'grant_shop_access' => true,
            'name' => 'Admin Provisioned Apparel',
            'slug' => 'admin-provisioned-apparel',
            'category' => Store::CATEGORIES[0],
            'whatsapp_number' => '+2348022223333',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'verification_status' => 'verified',
        ])->assertRedirect()
            ->assertSessionHas('provisionedCredentials');

        $newStore = Store::where('slug', 'admin-provisioned-apparel')->firstOrFail();
        $newStore->update([
            'bank_code' => '058',
            'account_number' => '9988776655',
            'paystack_subaccount_code' => 'ACCT_hidden_secret_999',
        ]);

        // Ensure payout secrets never leak on /admin/stores.
        $storesHtml = $this->actingAs($admin)->get('/admin/stores')->assertOk()->getContent();
        $this->assertStringNotContainsString('ACCT_hidden_secret_999', $storesHtml);
        $this->assertStringNotContainsString('9988776655', $storesHtml);

        $this->actingAs($admin)->put("/admin/stores/{$newStore->slug}", [
            'name' => 'Admin Edited Apparel',
            'slug' => 'admin-provisioned-apparel',
            'category' => Store::CATEGORIES[0],
            'whatsapp_number' => '+2348022224444',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'verification_status' => 'verified',
        ])->assertRedirect();
        $this->assertSame('Admin Edited Apparel', $newStore->fresh()->name);

        $this->actingAs($admin)->post('/admin/verification-requests', [
            'store_id' => $newStore->id,
            'method' => 'student_email',
            'status' => 'pending',
            'student_email' => 'student@stu.cu.edu.ng',
        ])->assertRedirect();
        $vr = StoreVerificationRequest::where('store_id', $newStore->id)->firstOrFail();

        $this->actingAs($admin)->put("/admin/verification-requests/{$vr->id}", [
            'status' => 'approved',
            'student_email' => 'student@stu.cu.edu.ng',
            'review_note' => 'Verified by admin',
        ])->assertRedirect();
        $this->assertSame('approved', $vr->fresh()->status);

        // --- PRODUCTS CRUD ---
        $this->actingAs($admin)->post('/admin/products', [
            'listing_type' => 'store',
            'store_id' => $newStore->id,
            'name' => 'Admin Created Hoodie',
            'price' => 12000,
            'stock' => 15,
            'is_active' => true,
            'moderation_status' => 'approved',
            'specifications' => [['label' => 'Fabric', 'value' => 'Fleece']],
            'variants' => [['name' => 'Black / L', 'size' => 'L', 'color' => 'Black', 'price' => 12500, 'stock' => 5]],
        ])->assertRedirect();
        $product = Product::where('store_id', $newStore->id)->where('name', 'Admin Created Hoodie')->firstOrFail();

        $this->actingAs($admin)->put("/admin/products/{$product->id}", [
            'name' => 'Admin Edited Hoodie',
            'price' => 13000,
            'stock' => 20,
            'is_active' => true,
            'moderation_status' => 'approved',
        ])->assertRedirect();
        $this->assertSame('Admin Edited Hoodie', $product->fresh()->name);

        // --- ORDERS & ORDER MESSAGES CRUD ---
        $this->actingAs($admin)->post('/admin/orders', [
            'store_id' => $newStore->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'buyer_name' => 'Manual Buyer',
            'buyer_phone' => '+2348090001111',
            'fulfillment_type' => 'campus_pickup',
            'status' => 'confirmed',
            'payment_method' => 'contact',
            'payment_status' => 'paid',
        ])->assertRedirect();
        $order = Order::where('store_id', $newStore->id)->where('buyer_name', 'Manual Buyer')->firstOrFail();

        $this->actingAs($admin)->put("/admin/orders/{$order->id}", [
            'buyer_name' => 'Manual Buyer Updated',
            'buyer_phone' => '+2348090001111',
            'status' => 'completed',
            'payment_status' => 'paid',
            'fulfillment_type' => 'campus_pickup',
            'total' => 26000,
        ])->assertRedirect();
        $this->assertSame('completed', $order->fresh()->status);

        $this->actingAs($admin)->post("/admin/orders/{$order->id}/messages", [
            'body' => 'Admin moderation note on order',
            'sender_role' => 'admin',
        ])->assertRedirect();
        $msg = OrderMessage::where('order_id', $order->id)->firstOrFail();

        $this->actingAs($admin)->put("/admin/order-messages/{$msg->id}", [
            'body' => 'Edited admin message',
        ])->assertRedirect();
        $this->assertSame('Edited admin message', $msg->fresh()->body);
        $this->actingAs($admin)->delete("/admin/order-messages/{$msg->id}")->assertRedirect();

        // --- REFUNDS, DISPUTES, REPORTS & REVIEWS CRUD ---
        $this->actingAs($admin)->post('/admin/refunds', [
            'order_id' => $order->id,
            'amount' => 5000,
            'reason' => 'Partial item issue',
            'status' => 'requested',
        ])->assertRedirect();
        $refund = RefundRequest::where('order_id', $order->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/refunds/{$refund->id}", [
            'amount' => 5000,
            'reason' => 'Resolved offline',
            'status' => 'refunded',
        ])->assertRedirect();
        $this->actingAs($admin)->delete("/admin/refunds/{$refund->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/disputes', [
            'order_id' => $order->id,
            'reason' => 'Late delivery',
            'details' => 'Buyer waited 2 days.',
            'status' => 'open',
        ])->assertRedirect();
        $dispute = OrderDispute::where('order_id', $order->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/disputes/{$dispute->id}", [
            'reason' => 'Late delivery',
            'details' => 'Delivered after follow-up.',
            'status' => 'resolved',
            'admin_resolution' => 'Confirmed delivery.',
        ])->assertRedirect();
        $this->actingAs($admin)->delete("/admin/disputes/{$dispute->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/reports', [
            'reportable_type' => 'store',
            'reportable_id' => $newStore->id,
            'reason' => 'Audit check',
            'status' => 'open',
        ])->assertRedirect();
        $report = ModerationReport::where('reportable_id', $newStore->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/reports/{$report->id}", [
            'reason' => 'Audit check',
            'status' => 'resolved',
            'resolution_note' => 'Cleared.',
        ])->assertRedirect();
        $this->actingAs($admin)->delete("/admin/reports/{$report->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/reviews', [
            'store_id' => $newStore->id,
            'product_id' => $product->id,
            'user_id' => $createdUser->id,
            'rating' => 5,
            'title' => 'Awesome',
            'body' => 'Top quality.',
            'status' => 'published',
        ])->assertRedirect();
        $review = Review::where('store_id', $newStore->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/reviews/{$review->id}", [
            'rating' => 4,
            'title' => 'Edited review',
            'status' => 'published',
        ])->assertRedirect();
        $this->actingAs($admin)->delete("/admin/reviews/{$review->id}")->assertRedirect();

        // --- COUPONS, BOOKINGS, CATEGORIES CRUD ---
        $this->actingAs($admin)->post('/admin/coupons', [
            'store_id' => $newStore->id,
            'code' => 'CU2026',
            'type' => 'percentage',
            'value' => 15,
            'is_active' => true,
        ])->assertRedirect();
        $coupon = Coupon::where('store_id', $newStore->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/coupons/{$coupon->id}", [
            'code' => 'CU2026',
            'type' => 'percentage',
            'value' => 20,
            'is_active' => true,
        ])->assertRedirect();
        $this->assertEquals(20.0, (float) $coupon->fresh()->value);
        $this->actingAs($admin)->delete("/admin/coupons/{$coupon->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/bookings', [
            'product_id' => $product->id,
            'buyer_name' => 'Service Customer',
            'buyer_phone' => '+2348088889999',
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'time_slot' => '12:00 PM',
            'status' => 'requested',
        ])->assertRedirect();
        $booking = ServiceBooking::where('product_id', $product->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/bookings/{$booking->id}", [
            'buyer_name' => 'Service Customer',
            'buyer_phone' => '+2348088889999',
            'scheduled_date' => now()->addDays(3)->toDateString(),
            'time_slot' => '02:00 PM',
            'status' => 'confirmed',
        ])->assertRedirect();
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->actingAs($admin)->delete("/admin/bookings/{$booking->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/categories', [
            'category' => 'Custom Gadgets',
            'image_path' => '/images/categories/custom-gadgets.jpg',
        ])->assertRedirect();
        $art = CategoryArtwork::where('category', 'Custom Gadgets')->firstOrFail();
        $this->actingAs($admin)->put("/admin/categories/{$art->id}", [
            'category' => 'Custom Gadgets v2',
            'image_path' => '/images/categories/custom-gadgets-v2.jpg',
        ])->assertRedirect();
        $this->actingAs($admin)->delete("/admin/categories/{$art->id}")->assertRedirect();

        // --- ENGAGEMENT (USER NOTIFICATIONS + BROADCAST, FAVORITES, CARTS) & SUBSCRIPTIONS CRUD ---
        $this->actingAs($admin)->post('/admin/user-notifications', [
            'audience' => 'single',
            'user_id' => $createdUser->id,
            'type' => 'announcement',
            'title' => 'Welcome notice',
            'body' => 'Check your dashboard.',
        ])->assertRedirect();
        $notif = UserNotification::where('user_id', $createdUser->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/user-notifications/{$notif->id}", [
            'type' => 'announcement',
            'title' => 'Updated notice',
            'is_read' => true,
        ])->assertRedirect();
        $this->actingAs($admin)->delete("/admin/user-notifications/{$notif->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/favorites', [
            'user_id' => $createdUser->id,
            'favoritable_type' => 'product',
            'favoritable_id' => $product->id,
        ])->assertRedirect();
        $fav = Favorite::where('user_id', $createdUser->id)->firstOrFail();
        $this->actingAs($admin)->delete("/admin/favorites/{$fav->id}")->assertRedirect();

        $this->actingAs($admin)->post('/admin/cart-items', [
            'user_id' => $createdUser->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ])->assertRedirect();
        $cartItem = CartItem::where('user_id', $createdUser->id)->firstOrFail();
        $this->actingAs($admin)->put("/admin/cart-items/{$cartItem->id}", ['quantity' => 4])->assertRedirect();
        $this->assertSame(4, $cartItem->fresh()->quantity);
        $this->actingAs($admin)->delete("/admin/cart-items/{$cartItem->id}")->assertRedirect();

        $this->actingAs($admin)->put("/admin/subscriptions/{$createdUser->id}", [
            'seller_tier' => 'paid',
            'subscription_status' => 'active',
        ])->assertRedirect();
        $this->assertSame('paid', $createdUser->fresh()->seller_tier);

        $log = NotificationLog::create([
            'user_id' => $createdUser->id,
            'channel' => 'mail',
            'recipient' => $createdUser->email,
            'event_type' => 'test.event',
            'idempotency_key' => 'test-event-crud-log',
            'status' => 'sent',
            'attempts' => 1,
        ]);
        $this->actingAs($admin)->delete("/admin/notifications/{$log->id}")->assertRedirect();

        // Clean deletes at the end.
        $this->actingAs($admin)->delete("/admin/verification-requests/{$vr->id}")->assertRedirect();
        $this->actingAs($admin)->delete("/admin/orders/{$order->id}")->assertRedirect();
        $this->actingAs($admin)->delete("/admin/products/{$product->id}")->assertRedirect();
        $this->actingAs($admin)->delete("/admin/stores/{$newStore->slug}")->assertRedirect();
        $this->actingAs($admin)->delete("/admin/users/{$createdUser->id}")->assertRedirect();

        $this->assertDatabaseMissing('stores', ['id' => $newStore->id]);
        $this->assertDatabaseMissing('users', ['id' => $createdUser->id]);
    }
}


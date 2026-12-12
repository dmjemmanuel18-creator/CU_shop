<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\OrderMessage;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MessagingNotificationsAndSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_in_app_order_chat_authorization_notifications_and_dispute_visibility(): void
    {
        Storage::fake('local');

        $seller = $this->verifiedUser([
            'name' => 'Chat Seller',
            'email' => 'chat.seller@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $buyer = $this->verifiedUser([
            'name' => 'Chat Buyer',
            'email' => 'chat.buyer@gmail.com',
            'role' => 'customer',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $stranger = $this->verifiedUser([
            'name' => 'Stranger',
            'email' => 'stranger@gmail.com',
            'role' => 'customer',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $admin = $this->verifiedUser([
            'name' => 'Mod Admin',
            'email' => 'mod@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Chat Mart',
            'slug' => 'chat-mart',
            'whatsapp_number' => '+2348033344455',
            'category' => 'Tech & Gadgets',
            'status' => 'active',
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-CHAT-1',
            'buyer_name' => $buyer->name,
            'buyer_phone' => '+2348011122233',
            'buyer_email' => $buyer->email,
            'status' => 'pending',
            'payment_method' => 'contact',
            'payment_status' => 'contact_pending',
            'fulfillment_type' => 'campus_pickup',
            'subtotal' => 4000,
            'delivery_fee' => 0,
            'total' => 4000,
        ]);

        OrderDispute::create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'reason' => 'Late handoff',
            'details' => 'Seller delayed pickup.',
            'status' => 'open',
        ]);

        $this->actingAs($stranger)
            ->postJson("/orders/{$order->order_number}/messages", ['body' => 'Snooping'])
            ->assertForbidden();

        $msgRes = $this->actingAs($buyer)->post("/orders/{$order->order_number}/messages", [
            'body' => 'Here is my pickup note.',
            'attachment' => UploadedFile::fake()->image('proof.png', 300, 300),
        ], ['Accept' => 'application/json'])->assertCreated();

        $msg = OrderMessage::firstOrFail();
        $this->assertSame('buyer', $msg->sender_role);
        Storage::disk('local')->assertExists((string) $msg->attachment_path);

        $this->actingAs($stranger)->get("/order-messages/{$msg->id}/attachment")->assertForbidden();
        $this->actingAs($seller)->get("/order-messages/{$msg->id}/attachment")->assertOk();

        $sellerNotif = UserNotification::where('user_id', $seller->id)->firstOrFail();
        $this->actingAs($seller)->postJson("/notifications/{$sellerNotif->id}/read")->assertOk();
        $this->assertNotNull($sellerNotif->fresh()->read_at);

        $this->actingAs($seller)->postJson("/orders/{$order->order_number}/messages", [
            'body' => 'On my way to Daniel Hall.',
        ])->assertCreated();

        $this->actingAs($buyer)->postJson('/notifications/read-all')->assertOk();
        $this->assertSame(0, UserNotification::where('user_id', $buyer->id)->whereNull('read_at')->count());

        $this->actingAs($admin)->get('/admin/disputes')->assertOk();
    }

    public function test_rich_opengraph_twitter_canonical_jsonld_and_legal_pages(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'SEO Seller',
            'email' => 'seo@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'CU Gear House',
            'slug' => 'cu-gear-house',
            'tagline' => 'Official campus merch & bags',
            'whatsapp_number' => '+2348044455566',
            'category' => 'Apparel',
            'status' => 'active',
            'is_active' => true,
        ]);

        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Campus Tote',
            'slug' => 'campus-tote',
            'description' => 'Heavy canvas tote bag',
            'price' => 4500,
            'stock' => 7,
            'is_active' => true,
        ]);

        $storeHtml = $this->get("/{$store->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical"', $storeHtml);
        $this->assertStringContainsString('application/ld+json', $storeHtml);
        $this->assertStringContainsString('twitter:card', $storeHtml);

        $productHtml = $this->get("/{$store->slug}/products/{$product->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('property="og:type" content="product"', $productHtml);
        $this->assertStringContainsString('property="product:price:amount" content="4500.00"', $productHtml);
        $this->assertStringContainsString('property="product:price:currency" content="NGN"', $productHtml);
        $this->assertStringContainsString('application/ld+json', $productHtml);

        $this->get('/terms')->assertOk();
        $this->get('/privacy')->assertOk();
        $this->get('/refund-policy')->assertOk();

        $this->actingAs($seller)->postJson('/stores', [
            'agreement' => true,
            'name' => 'Terms Fake Store',
            'slug' => 'terms',
            'category' => 'Apparel',
            'whatsapp_number' => '+2348044455566',
        ])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }
}

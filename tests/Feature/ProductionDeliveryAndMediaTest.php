<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\Messaging\MessengerGateway;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionDeliveryAndMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_messenger_gateway_supports_whatsapp_telegram_and_log(): void
    {
        $gateway = app(MessengerGateway::class);
        $this->assertSame('+2348035550142', $gateway->normalizePhone('0803 555 0142'));
        $this->assertSame('+2348091112222', $gateway->normalizePhone('2348091112222'));

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.123']]], 200),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        config()->set('messaging.driver', 'live');
        config()->set('messaging.whatsapp.enabled', true);
        config()->set('messaging.whatsapp.access_token', 'wa-token');
        config()->set('messaging.whatsapp.phone_number_id', '100200300');
        $wa = $gateway->sendWhatsApp('08035550142', 'Order ready');
        $this->assertSame('whatsapp', $wa['channel']);
        $this->assertSame('live', $wa['driver']);

        config()->set('messaging.telegram.enabled', true);
        config()->set('messaging.telegram.bot_token', 'bot-token');
        $tg = $gateway->sendTelegram('987654321', 'Order shipped');
        $this->assertSame('telegram', $tg['channel']);
        $this->assertSame('live', $tg['driver']);

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'graph.facebook.com') && $req['to'] === '2348035550142');
        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'api.telegram.org') && $req['chat_id'] === '987654321');

        config()->set('messaging.driver', 'log');
        $loggedWa = $gateway->sendWhatsApp('08035550142', 'Hello WhatsApp');
        $loggedTg = $gateway->sendTelegram('987654321', 'Hello Telegram');
        $this->assertSame('log', $loggedWa['driver']);
        $this->assertSame('log', $loggedTg['driver']);
    }

    public function test_checkout_dispatches_mail_whatsapp_and_telegram_when_available_and_records_failures_without_blocking(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Multi Channel Seller',
            'email' => 'seller.alerts@gmail.com',
            'phone' => '08031234567',
            'whatsapp_number' => '+2348031234567',
            'telegram_chat_id' => '555666777',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'notify_seller_orders' => true,
            'notify_whatsapp' => true,
            'notify_telegram' => true,
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Alert Shop',
            'slug' => 'alert-shop',
            'whatsapp_number' => '+2348031234567',
            'category' => 'Tech & Gadgets',
            'offers_pickup' => true,
            'pickup_location' => 'Daniel Hall',
            'status' => 'active',
            'is_active' => true,
        ]);

        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'USB Hub',
            'slug' => 'usb-hub',
            'price' => 4500,
            'stock' => 6,
            'is_active' => true,
        ]);

        config()->set('messaging.driver', 'live');
        config()->set('messaging.whatsapp.enabled', false);
        config()->set('messaging.telegram.enabled', false);

        $buyer = $this->verifiedUser([
            'name' => 'Delivery Buyer',
            'email' => 'delivery.buyer@example.test',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $this->actingAs($buyer)->postJson("/{$store->slug}/orders", [
            'buyer_name' => 'Chidi Obi',
            'buyer_phone' => '+2348099990001',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'quantities' => [$product->id => 1],
        ])->assertCreated();

        $mailLog = NotificationLog::where('channel', 'mail')->where('event_type', 'seller.order_placed')->firstOrFail();
        $waLog = NotificationLog::where('channel', 'whatsapp')->where('event_type', 'seller.order_placed.whatsapp')->firstOrFail();
        $tgLog = NotificationLog::where('channel', 'telegram')->where('event_type', 'seller.order_placed.telegram')->firstOrFail();

        $this->assertSame('sent', $mailLog->status);
        $this->assertSame('failed', $waLog->status);
        $this->assertSame('failed', $tgLog->status);

        config()->set('messaging.driver', 'log');
        app(NotificationDispatcher::class)->retry($waLog);
        app(NotificationDispatcher::class)->retry($tgLog);

        $this->assertSame('sent', $waLog->fresh()->status);
        $this->assertSame('sent', $tgLog->fresh()->status);
    }

    public function test_image_upload_service_optimizes_oversized_images_to_webp(): void
    {
        Storage::fake('public');
        config()->set('filesystems.media_disk', 'public');

        $image = UploadedFile::fake()->image('banner.png', 2200, 1200);
        $path = app(ImageUploadService::class)->store($image, 'products', 1200);

        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.webp', $path);
    }
}

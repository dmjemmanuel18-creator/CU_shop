<?php

namespace Tests\Feature;

use App\Jobs\DeliverNotificationJob;
use App\Models\NotificationLog;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\NotificationDispatcher;
use App\Services\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionDeliveryAndMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_sms_gateway_normalizes_phones_and_supports_termii_twilio_and_log(): void
    {
        $gateway = app(SmsGateway::class);
        $this->assertSame('+2348035550142', $gateway->normalizePhone('0803 555 0142'));
        $this->assertSame('+2348091112222', $gateway->normalizePhone('2348091112222'));

        Http::fake([
            'https://api.ng.termii.com/api/sms/send' => Http::response(['message_id' => 'tm_123'], 200),
            'https://api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201),
        ]);

        config()->set('sms.driver', 'termii');
        config()->set('sms.termii.api_key', 'test-termii-key');
        $termii = $gateway->send('08035550142', 'Order ready');
        $this->assertSame('termii', $termii['driver']);

        config()->set('sms.driver', 'twilio');
        config()->set('sms.twilio.sid', 'AC123');
        config()->set('sms.twilio.token', 'secret');
        config()->set('sms.twilio.from', '+15550001111');
        $twilio = $gateway->send('+2348035550142', 'Order shipped');
        $this->assertSame('twilio', $twilio['driver']);

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'api/sms/send') && $req['to'] === '2348035550142');
        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'api.twilio.com'));

        config()->set('sms.driver', 'log');
        $logged = $gateway->send('08035550142', 'Hello campus');
        $this->assertSame('log', $logged['driver']);
    }

    public function test_checkout_dispatches_sms_when_seller_enables_notify_sms_and_records_failures_without_blocking(): void
    {
        $seller = User::create([
            'name' => 'SMS Seller',
            'email' => 'sms.seller@example.com',
            'phone' => '08031234567',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'notify_seller_orders' => true,
            'notify_sms' => true,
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

        config()->set('sms.driver', 'termii');
        config()->set('sms.termii.api_key', '');

        $this->postJson("/{$store->slug}/orders", [
            'buyer_name' => 'Chidi Obi',
            'buyer_phone' => '+2348099990001',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'quantities' => [$product->id => 1],
        ])->assertCreated();

        $smsLog = NotificationLog::where('channel', 'sms')->where('event_type', 'seller.order_placed_sms')->firstOrFail();
        $this->assertSame('failed', $smsLog->status);

        config()->set('sms.driver', 'log');
        app(NotificationDispatcher::class)->retry($smsLog);
        $this->assertSame('sent', $smsLog->fresh()->status);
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

<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\PaystackChargeback;
use App\Models\PaystackSettlement;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SettlementsCouponsAndExportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_paystack_settlement_sync_and_chargeback_webhooks_reconcile_store_payouts(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Pay Seller',
            'email' => 'pay.seller@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Wallet Shop',
            'slug' => 'wallet-shop',
            'whatsapp_number' => '+2348055551111',
            'category' => 'Tech & Gadgets',
            'paystack_subaccount_code' => 'ACCT_test123',
            'status' => 'active',
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'order_number' => 'CS-SET-1',
            'buyer_name' => 'Ada Obi',
            'buyer_phone' => '+2348012345678',
            'buyer_email' => 'ada@gmail.com',
            'status' => 'completed',
            'payment_method' => 'paystack',
            'payment_status' => 'paid',
            'payment_reference' => 'CS-REF-9988',
            'subtotal' => 10000,
            'delivery_fee' => 0,
            'total' => 10000,
            'payment_total' => 11000,
            'payment_fee' => 150,
            'paid_at' => now(),
        ]);

        config()->set('paystack.secret_key', 'sk_test_settlement_key');
        config()->set('paystack.webhook_secret', 'whsec_test_123');

        Http::fake([
            'https://api.paystack.co/settlement*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id' => 987654,
                        'status' => 'success',
                        'currency' => 'NGN',
                        'total_amount' => 885000,
                        'total_fees' => 15000,
                        'total_processed' => 900000,
                        'settlement_date' => now()->toIso8601String(),
                        'subaccount' => ['subaccount_code' => 'ACCT_test123'],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('paystack:sync-settlements')->assertSuccessful();

        $settlement = PaystackSettlement::where('paystack_settlement_id', '987654')->firstOrFail();
        $this->assertSame($store->id, $settlement->store_id);
        $this->assertEquals(8850.00, (float) $settlement->total_amount);

        $payload = json_encode([
            'event' => 'charge.dispute.create',
            'data' => [
                'id' => 'disp_001',
                'amount' => 1100000,
                'status' => 'awaiting-merchant-feedback',
                'reason' => 'Unrecognized charge',
                'transaction' => ['reference' => $order->payment_reference],
            ],
        ], JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha512', $payload, 'sk_test_settlement_key');

        $this->call('POST', '/payments/paystack/webhook', [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $chargeback = PaystackChargeback::where('paystack_dispute_id', 'disp_001')->firstOrFail();
        $this->assertSame($store->id, $chargeback->store_id);
        $this->assertEquals(11000.00, (float) $chargeback->amount);
    }

    public function test_coupons_free_delivery_threshold_and_exports_work_end_to_end(): void
    {
        $seller = $this->verifiedUser([
            'name' => 'Promo Seller',
            'email' => 'promo@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $admin = $this->verifiedUser([
            'name' => 'Audit Admin',
            'email' => 'audit@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Campus Threads',
            'slug' => 'campus-threads',
            'whatsapp_number' => '+2348077771111',
            'category' => 'Apparel',
            'offers_pickup' => false,
            'offers_delivery' => true,
            'delivery_zones' => [['name' => 'Daniel Hall', 'fee' => 500]],
            'free_delivery_threshold' => 5000,
            'status' => 'active',
            'is_active' => true,
        ]);

        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Varsity Jacket',
            'slug' => 'varsity-jacket',
            'price' => 6000,
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($seller)
            ->post("/seller-admin/stores/{$store->slug}/coupons", [
                'code' => 'CU20',
                'type' => 'percentage',
                'value' => 20,
                'max_uses' => 2,
            ])->assertRedirect();

        $coupon = Coupon::where('store_id', $store->id)->where('code', 'CU20')->firstOrFail();

        $this->postJson("/{$store->slug}/coupons/validate", [
            'code' => 'CU20',
            'subtotal' => 6000,
        ])->assertOk()->assertJsonPath('discount', 1200);

        $buyer = $this->verifiedUser([
            'name' => 'Coupon Buyer',
            'email' => 'coupon.buyer@example.test',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $orderResponse = $this->actingAs($buyer)->postJson("/{$store->slug}/orders", [
            'buyer_name' => '=malicious Buyer',
            'buyer_phone' => '+2348099988776',
            'fulfillment_type' => 'hostel_delivery',
            'delivery_zone' => 'Daniel Hall',
            'coupon_code' => 'CU20',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'quantities' => [$product->id => 1],
        ])->assertCreated();

        $order = Order::where('order_number', $orderResponse->json('order_number'))->firstOrFail();
        $this->assertEquals(0.00, (float) $order->delivery_fee);
        $this->assertEquals(1200.00, (float) $order->discount_amount);
        $this->assertEquals(4800.00, (float) $order->total);
        $this->assertSame(1, $coupon->fresh()->used_count);

        $csvResponse = $this->actingAs($seller)
            ->get("/seller-admin/stores/{$store->slug}/export/orders.csv")
            ->assertOk();
        $this->assertStringContainsString("'=malicious Buyer", $csvResponse->streamedContent());

        $this->actingAs($seller)
            ->get("/seller-admin/stores/{$store->slug}/payouts/statement")
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/export/orders.csv')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/export/audit-logs.csv')
            ->assertOk();
    }
}

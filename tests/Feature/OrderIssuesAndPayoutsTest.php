<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderIssuesAndPayoutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpaid_order_cancellation_restores_stock(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $buyer = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();
        $initialStock = $product->stock;

        $this->actingAs($buyer)->postJson("/{$store->slug}/orders", [
            'buyer_name' => $buyer->name,
            'buyer_phone' => '08011112222',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'quantities' => [$product->id => 2],
        ])->assertCreated();

        $this->assertSame($initialStock - 2, $product->fresh()->stock);
        $order = Order::latest('id')->firstOrFail();

        $this->actingAs($buyer)->post("/orders/{$order->order_number}/cancel", [
            'reason' => 'Changed size preference',
        ])->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($initialStock, $product->fresh()->stock);
    }

    public function test_paid_refund_approval_dispute_and_payout_reconciliation(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        config([
            'paystack.secret_key' => 'sk_test_refund_secret',
            'paystack.webhook_secret' => '',
            'paystack.base_url' => 'https://api.paystack.co',
            'paystack.tier_commission_percentages.free' => 20,
        ]);

        $buyer = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->update([
            'paystack_subaccount_code' => 'ACCT_cu_tees',
            'bank_name' => 'GTBank',
            'account_number' => '0123456789',
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-PAID-9901',
            'buyer_name' => $buyer->name,
            'buyer_phone' => '08011112222',
            'buyer_email' => $buyer->email,
            'status' => 'confirmed',
            'payment_method' => 'paystack',
            'payment_status' => 'paid',
            'payment_reference' => 'CS-PAY-9901',
            'paid_at' => now(),
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Student Union',
            'subtotal' => 10000,
            'delivery_fee' => 0,
            'total' => 10000,
            'payment_total' => 11000,
            'payment_fee' => 200,
        ]);

        // Verify payout reconciliation math before refund.
        $this->actingAs($seller)->get("/seller-admin/payouts?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Payouts')
                ->where('summary.grossSales', 10000)
                ->where('summary.buyerVatCollected', 1000)
                ->where('summary.sellerCommissionShare', 1000)
                ->where('summary.paystackFees', 200)
                ->where('summary.estimatedNetSellerPayout', 8800)
                ->where('summary.providerSettlementAvailable', false));

        // Open dispute & seller response.
        $this->actingAs($buyer)->post("/orders/{$order->order_number}/disputes", [
            'reason' => 'Wrong color delivered',
            'details' => 'Received navy instead of black.',
        ])->assertRedirect();

        $dispute = OrderDispute::firstOrFail();
        $this->actingAs($seller)->post("/seller-admin/stores/{$store->slug}/disputes/{$dispute->id}/respond", [
            'seller_response' => 'We can swap it or refund.',
        ])->assertRedirect();
        $this->assertSame('seller_responded', $dispute->fresh()->status);

        // Refund above buyer's payment_total (11000) must be rejected even though seller fee is 200.
        $this->actingAs($buyer)->post("/orders/{$order->order_number}/refund-request", [
            'reason' => 'Over-refund attempt',
            'amount' => 11200,
        ])->assertSessionHasErrors('amount');

        // Request refund for actual amount paid + seller approval -> Paystack refund API + webhook reconciliation.
        $this->actingAs($buyer)->post("/orders/{$order->order_number}/refund-request", [
            'reason' => 'Buyer requested refund',
            'amount' => 11000,
        ])->assertRedirect();

        $refund = RefundRequest::firstOrFail();
        Http::fake([
            'api.paystack.co/refund' => Http::response([
                'status' => true,
                'data' => ['id' => 'RF_12345', 'status' => 'pending'],
            ]),
        ]);

        $this->actingAs($seller)->post("/seller-admin/stores/{$store->slug}/refunds/{$refund->id}/approve", [
            'note' => 'Approved return.',
        ])->assertRedirect();

        $this->assertSame('processing', $refund->fresh()->status);
        $this->assertSame('refund_pending', $order->fresh()->payment_status);

        $webhookPayload = json_encode([
            'event' => 'refund.processed',
            'data' => ['transaction' => ['reference' => 'CS-PAY-9901']],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/payments/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $webhookPayload, 'sk_test_refund_secret'),
        ], $webhookPayload)->assertOk();

        $this->assertSame('refunded', $refund->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
    }

    public function test_commission_free_week_waivers_do_not_double_charge_sellers(): void
    {
        $this->seed(DatabaseSeeder::class);
        config([
            'paystack.secret_key' => 'sk_test_commission_secret',
            'paystack.tier_commission_percentages.free' => 20,
            'paystack.direct_free_commission_percentage' => 20,
        ]);

        $buyer = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $store->update([
            'paystack_subaccount_code' => 'ACCT_cu_tees_waiver',
        ]);

        // Buyer commission-free week: payment_total === total (0 buyer VAT), seller still owes ONLY half (10% = 1000).
        Order::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-WAIVE-BUYER',
            'buyer_name' => $buyer->name,
            'buyer_phone' => '08011112222',
            'buyer_email' => $buyer->email,
            'status' => 'confirmed',
            'payment_method' => 'paystack',
            'payment_status' => 'paid',
            'payment_reference' => 'CS-PAY-WAIVE-BUYER',
            'paid_at' => now(),
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Student Union',
            'subtotal' => 10000,
            'delivery_fee' => 0,
            'total' => 10000,
            'payment_total' => 10000,
            'payment_fee' => 200,
            'commission_rate' => 20,
            'seller_commission_waived' => false,
        ]);

        $this->actingAs($seller)->get("/seller-admin/payouts?store={$store->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Payouts')
                ->where('summary.grossSales', 10000)
                ->where('summary.buyerVatCollected', 0)
                ->where('summary.sellerCommissionShare', 1000)
                ->where('summary.platformCommission', 1000)
                ->where('summary.estimatedNetSellerPayout', 8800));

        // Direct-Free seller commission-free week: seller_commission_waived = true => 0 seller commission.
        $standaloneOrder = Order::create([
            'store_id' => null,
            'seller_user_id' => $seller->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-WAIVE-SELLER',
            'buyer_name' => $buyer->name,
            'buyer_phone' => '08011112222',
            'buyer_email' => $buyer->email,
            'status' => 'confirmed',
            'payment_method' => 'paystack',
            'payment_status' => 'paid',
            'payment_reference' => 'CS-PAY-WAIVE-SELLER',
            'paid_at' => now(),
            'fulfillment_type' => 'campus_pickup',
            'pickup_location' => 'Student Union',
            'subtotal' => 10000,
            'delivery_fee' => 0,
            'total' => 10000,
            'payment_total' => 11000,
            'payment_fee' => 200,
            'commission_rate' => 20,
            'seller_commission_waived' => true,
        ]);

        $breakdown = app(\App\Services\PayoutReconciliationService::class)->orderBreakdown($standaloneOrder, 20);
        $this->assertSame(1000.0, $breakdown['buyerVat']);
        $this->assertSame(0.0, $breakdown['sellerCommission']);
        $this->assertSame(0.0, $breakdown['sellerCommissionRate']);
        $this->assertTrue($breakdown['sellerCommissionWaived']);
        $this->assertSame(9800.0, $breakdown['estimatedNetPayout']);
    }
}

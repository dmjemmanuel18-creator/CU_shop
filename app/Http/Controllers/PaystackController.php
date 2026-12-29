<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\PaystackChargeback;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationDispatcher;
use App\Services\OrderIssueService;
use App\Services\PaystackService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaystackController extends Controller
{
    public function callback(Request $request, PaystackService $paystack): RedirectResponse
    {
        $reference = (string) $request->query('reference', '');
        $order = Order::with(['store', 'seller', 'items.product'])->where('payment_reference', $reference)->first();

        if (! $order) {
            return redirect()->route('explore')->with('status', 'We could not find that checkout.');
        }

        try {
            $this->verifyAndProcess($order, $paystack->verify($reference), $paystack);
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($request->expectsJson()) {
            $latestOrder = $order->fresh();

            return response()->json([
                'status' => $latestOrder?->status,
                'paymentStatus' => $latestOrder?->payment_status,
            ]);
        }

        if (! $order->store) {
            $firstProductSlug = $order->items->first()?->product?->slug;

            return $firstProductSlug
                ? redirect()->route('items.order-confirmation', [
                    'productSlug' => $firstProductSlug,
                    'orderNumber' => $order->order_number,
                ])
                : redirect()->route('orders.show', ['orderNumber' => $order->order_number]);
        }

        return redirect()->route('storefront.order-confirmation', [
            'store' => $order->store->slug,
            'order' => $order->order_number,
        ]);
    }

    public function webhook(Request $request, PaystackService $paystack): JsonResponse
    {
        $secret = (string) config('paystack.secret_key');
        abort_unless($this->validWebhookSignature($request, $secret), 401);

        $event = $request->input('event');
        $data = $request->input('data', []);
        $reference = in_array($event, ['refund.processed', 'refund.failed'], true)
            ? (string) (data_get($data, 'transaction.reference') ?? data_get($data, 'reference', ''))
            : (string) data_get($data, 'reference', '');

        if ($event === 'charge.success' && $reference !== '') {
            $order = Order::with('store')->where('payment_reference', $reference)->first();

            if ($order) {
                try {
                    $this->verifyAndProcess($order, $paystack->verify($reference), $paystack);
                } catch (Throwable $exception) {
                    report($exception);

                    return response()->json(['received' => false], 500);
                }

                return response()->json(['received' => true]);
            }
        }

        try {
            app(SellerPlanController::class)->handleWebhook((string) $event, is_array($data) ? $data : [], $paystack);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['received' => false], 500);
        }

        if ($event === 'refund.processed' && $reference !== '') {
            app(OrderIssueService::class)->reconcileRefundWebhook($reference, true);
        } elseif ($event === 'refund.failed' && $reference !== '') {
            app(OrderIssueService::class)->reconcileRefundWebhook($reference, false);
        } elseif (in_array($event, ['charge.dispute.create', 'charge.dispute.remind', 'charge.dispute.resolve'], true) && is_array($data)) {
            $this->reconcileChargebackWebhook((string) $event, $data);
        }

        return response()->json(['received' => true]);
    }

    private function reconcileChargebackWebhook(string $event, array $data): void
    {
        $disputeId = (string) ($data['id'] ?? $data['dispute_id'] ?? '');
        if ($disputeId === '') {
            return;
        }

        $txReference = (string) (data_get($data, 'transaction.reference') ?? data_get($data, 'reference') ?? '');
        $order = $txReference !== ''
            ? Order::with(['store', 'seller'])->where('payment_reference', $txReference)->first()
            : null;

        $status = strtolower((string) ($data['status'] ?? ($event === 'charge.dispute.resolve' ? 'resolved' : 'awaiting-merchant-feedback')));
        $chargeback = PaystackChargeback::updateOrCreate(
            ['paystack_dispute_id' => $disputeId],
            [
                'order_id' => $order?->id,
                'store_id' => $order?->store_id,
                'payment_reference' => $txReference ?: null,
                'amount' => round(((float) ($data['amount'] ?? 0)) / 100, 2),
                'status' => $status,
                'reason' => data_get($data, 'reason') ?: data_get($data, 'category'),
                'due_at' => filled($data['dueAt'] ?? null) ? Carbon::parse((string) $data['dueAt']) : null,
                'resolved_at' => $event === 'charge.dispute.resolve' ? now() : null,
                'raw_payload' => $data,
            ],
        );

        if ($order?->store) {
            app(NotificationDispatcher::class)->notifyChargebackReceived($order->store, $chargeback);
        } elseif ($order?->seller) {
            app(NotificationDispatcher::class)->notifyStandaloneChargebackReceived($order->seller, $chargeback);
        }
    }

    private function validWebhookSignature(Request $request, string $secret): bool
    {
        $rawBody = $request->getContent();
        $signingSecret = (string) config('paystack.webhook_secret');
        $signatureHeader = (string) $request->header('Paystack-Signature', '');

        if ($signatureHeader !== '') {
            if ($signingSecret === '') {
                return false;
            }

            $timestamp = 0;
            $signatures = [];
            foreach (explode(',', $signatureHeader) as $part) {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
                if ($key === 't') {
                    $timestamp = (int) $value;
                } elseif ($key === 'v1') {
                    $signatures[] = $value;
                }
            }

            if ($timestamp > 0 && abs(time() - $timestamp) <= 300) {
                $expected = hash_hmac('sha512', $timestamp . '.' . $rawBody, $signingSecret);
                foreach ($signatures as $signature) {
                    $signature = explode(':', (string) $signature, 2)[1] ?? '';
                    if (preg_match('/^[a-f0-9]{128}$/i', $signature) && hash_equals($expected, strtolower($signature))) {
                        return true;
                    }
                }
            }

            return false;
        }

        $legacySignature = (string) $request->header('x-paystack-signature', '');
        return $secret !== ''
            && preg_match('/^[a-f0-9]{128}$/i', $legacySignature) === 1
            && hash_equals(hash_hmac('sha512', $rawBody, $secret), strtolower($legacySignature));
    }

    private function verifyAndProcess(Order $order, array $transaction, PaystackService $paystack): void
    {
        $result = DB::transaction(function () use ($order, $transaction): array {
            $lockedOrder = Order::with('items')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedOrder->payment_status, ['paid', 'refunded', 'refund_pending'], true)) {
                return ['refund' => false];
            }

            $transactionSucceeded = ($transaction['status'] ?? null) === 'success';
            $expectedAmount = (int) round((float) ($lockedOrder->payment_total ?? $lockedOrder->total) * 100);
            $transactionAmount = (int) ($transaction['amount'] ?? 0);
            $transactionFee = max(0, (int) ($transaction['fees'] ?? 0));
            $amountMatches = $transactionAmount === $expectedAmount
                || ($transactionFee > 0 && $transactionAmount === $expectedAmount + $transactionFee);
            $transactionMatches = ($transaction['reference'] ?? null) === $lockedOrder->payment_reference
                && strtoupper((string) ($transaction['currency'] ?? '')) === 'NGN'
                && $amountMatches;

            if ($transactionSucceeded && ! $transactionMatches) {
                $lockedOrder->update(['payment_status' => 'review']);

                return ['refund' => false];
            }

            if ($transactionSucceeded) {
                if (! $lockedOrder->stock_reserved) {
                    $items = $lockedOrder->items->sortBy('product_id');
                    $products = Product::query()
                        ->whereIn('id', $items->pluck('product_id'))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');
                    $variantIds = $items->pluck('product_variant_id')->filter()->all();
                    $variants = $variantIds !== []
                        ? ProductVariant::query()->whereIn('id', $variantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
                        : collect();

                    $canReserve = $products->count() === $items->pluck('product_id')->unique()->count()
                        && $items->every(function ($item) use ($products, $variants) {
                            if ($item->product_variant_id) {
                                $variant = $variants->get($item->product_variant_id);

                                return $variant && $variant->stock >= $item->quantity;
                            }

                            return $products[$item->product_id]->stock >= $item->quantity;
                        });

                    if (! $canReserve) {
                        $lockedOrder->update([
                            'status' => 'refund_pending',
                            'payment_status' => 'refund_pending',
                        ]);

                        return ['refund' => true, 'paid' => false];
                    }

                    foreach ($items as $item) {
                        if ($item->product_variant_id && $variants->has($item->product_variant_id)) {
                            $variant = $variants[$item->product_variant_id];
                            $variant->decrement('stock', $item->quantity);
                            $products[$item->product_id]->syncStockFromVariants();
                        } else {
                            $products[$item->product_id]->decrement('stock', $item->quantity);
                        }
                    }

                    // Re-count coupon redemption if payment completed after expiry/failure had released it.
                    if (
                        in_array($lockedOrder->payment_status, ['failed', 'expired'], true)
                        && filled($lockedOrder->coupon_code)
                        && $lockedOrder->store_id !== null
                    ) {
                        Coupon::query()
                            ->where('store_id', $lockedOrder->store_id)
                            ->where('code', $lockedOrder->coupon_code)
                            ->increment('used_count');
                    }
                }

                $lockedOrder->update([
                    'status' => 'confirmed',
                    'payment_status' => 'paid',
                    'payment_fee' => $transactionFee > 0 ? round($transactionFee / 100, 2) : 0,
                    'paid_at' => now(),
                    'stock_reserved' => false,
                ]);

                return ['refund' => false, 'paid' => true];
            }

            if (in_array($transaction['status'] ?? null, ['failed', 'abandoned'], true)) {
                $this->releaseReservedStock($lockedOrder);
                if (filled($lockedOrder->coupon_code) && $lockedOrder->store_id !== null) {
                    Coupon::query()
                        ->where('store_id', $lockedOrder->store_id)
                        ->where('code', $lockedOrder->coupon_code)
                        ->where('used_count', '>', 0)
                        ->decrement('used_count');
                }
                $lockedOrder->update([
                    'status' => 'payment_failed',
                    'payment_status' => 'failed',
                    'stock_reserved' => false,
                ]);
            }

            return ['refund' => false, 'paid' => false];
        });

        if ($result['paid'] ?? false) {
            app(NotificationDispatcher::class)->notifyPaymentConfirmed($order->fresh(['store.user', 'user']) ?? $order);
        }

        if ($result['refund']) {
            try {
                $refund = $paystack->refund($order->payment_reference);
                if (in_array($refund['status'] ?? null, ['processed', 'success'], true)) {
                    $order->update(['status' => 'refunded', 'payment_status' => 'refunded']);
                }
            } catch (Throwable $exception) {
                Log::error('Paystack refund could not be initiated for an unavailable order.', [
                    'order_id' => $order->id,
                    'reference' => $order->payment_reference,
                    'message' => $exception->getMessage(),
                ]);

                $admins = User::query()->where('role', 'admin')->where('is_suspended', false)->get(['id']);
                foreach ($admins as $admin) {
                    UserNotification::create([
                        'user_id' => $admin->id,
                        'type' => 'payment.refund_failed',
                        'title' => "Manual refund required for {$order->order_number}",
                        'body' => "Automatic Paystack refund failed for out-of-stock order {$order->order_number} (ref: {$order->payment_reference}). Review in Orders & Payments.",
                        'action_url' => '/admin/orders',
                    ]);
                }
            }
        }
    }

    private function releaseReservedStock(Order $order): void
    {
        if (! $order->stock_reserved) {
            return;
        }

        foreach ($order->items->sortBy('product_id') as $item) {
            if ($item->product_variant_id) {
                $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->first();
                if ($variant) {
                    $variant->increment('stock', $item->quantity);
                    $variant->product?->syncStockFromVariants();
                    continue;
                }
            }

            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
            $product?->increment('stock', $item->quantity);
        }
    }
}

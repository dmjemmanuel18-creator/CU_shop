<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Throwable;

class PaystackController extends Controller
{
    public function callback(Request $request, PaystackService $paystack): RedirectResponse
    {
        $reference = (string) $request->query('reference', '');
        $order = Order::with('store')->where('payment_reference', $reference)->first();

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
        $reference = $event === 'refund.processed'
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
            }
        }

        try {
            app(SellerPlanController::class)->handleWebhook((string) $event, is_array($data) ? $data : [], $paystack);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['received' => false], 500);
        }

        if ($event === 'refund.processed' && $reference !== '') {
            Order::where('payment_reference', $reference)
                ->where('payment_status', 'refund_pending')
                ->update(['payment_status' => 'refunded', 'status' => 'refunded']);
        }

        return response()->json(['received' => true]);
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

            if (in_array($lockedOrder->payment_status, ['paid', 'refunded'], true)) {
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

                    $canReserve = $products->count() === $items->count()
                        && $items->every(fn ($item) => $products[$item->product_id]->stock >= $item->quantity);

                    if (! $canReserve) {
                        $lockedOrder->update([
                            'status' => 'refund_pending',
                            'payment_status' => 'refund_pending',
                        ]);

                        return ['refund' => true];
                    }

                    foreach ($items as $item) {
                        $products[$item->product_id]->decrement('stock', $item->quantity);
                    }
                }

                $lockedOrder->update([
                    'status' => 'confirmed',
                    'payment_status' => 'paid',
                    'payment_fee' => $transactionAmount > $expectedAmount ? round($transactionFee / 100, 2) : 0,
                    'paid_at' => now(),
                    'stock_reserved' => false,
                ]);

                return ['refund' => false];
            }

            if (in_array($transaction['status'] ?? null, ['failed', 'abandoned'], true)) {
                $this->releaseReservedStock($lockedOrder);
                $lockedOrder->update([
                    'status' => 'payment_failed',
                    'payment_status' => 'failed',
                    'stock_reserved' => false,
                ]);
            }

            return ['refund' => false];
        });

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
            }
        }
    }

    private function releaseReservedStock(Order $order): void
    {
        if (! $order->stock_reserved) {
            return;
        }

        foreach ($order->items->sortBy('product_id') as $item) {
            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
            $product?->increment('stock', $item->quantity);
        }
    }
}

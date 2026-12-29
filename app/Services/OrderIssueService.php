<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderIssueService
{
    public function __construct(
        private readonly NotificationDispatcher $notifications,
    ) {}

    public function cancelUnpaidOrder(Order $order, ?User $actor, ?string $reason = null): Order
    {
        $updated = DB::transaction(function () use ($order, $reason): Order {
            $locked = Order::with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isCancellableByBuyer()) {
                throw ValidationException::withMessages([
                    'order' => 'This order can no longer be cancelled directly. Request a refund or open an issue instead.',
                ]);
            }

            foreach ($locked->items as $item) {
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

            if (filled($locked->coupon_code) && $locked->store_id !== null) {
                Coupon::query()
                    ->where('store_id', $locked->store_id)
                    ->where('code', $locked->coupon_code)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            $locked->update([
                'status' => 'cancelled',
                'payment_status' => $locked->payment_status === 'pending' ? 'failed' : $locked->payment_status,
                'stock_reserved' => false,
                'notes' => $reason
                    ? trim(($locked->notes ? $locked->notes . "\n" : '') . "Cancellation reason: {$reason}")
                    : $locked->notes,
            ]);

            return $locked->fresh(['items', 'store']) ?? $locked;
        });

        $this->notifications->notifyOrderStatusChanged($updated);

        return $updated;
    }

    public function createRefundRequest(Order $order, ?User $buyer, string $reason, ?string $details = null, ?float $amount = null): RefundRequest
    {
        if (! $order->isRefundable()) {
            throw ValidationException::withMessages([
                'order' => 'Only paid orders that have not already been refunded can request a refund.',
            ]);
        }

        $hasOpenRequest = $order->refundRequests()
            ->whereIn('status', ['requested', 'approved', 'processing'])
            ->exists();
        if ($hasOpenRequest) {
            throw ValidationException::withMessages([
                'order' => 'A refund request is already open for this order.',
            ]);
        }

        $maxRefundable = round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2);
        $requestedAmount = $amount !== null ? round($amount, 2) : $maxRefundable;

        if ($requestedAmount <= 0 || $requestedAmount > $maxRefundable) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount must be greater than zero and cannot exceed the amount paid.',
            ]);
        }

        $refund = RefundRequest::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'user_id' => $buyer?->id ?? $order->user_id,
            'amount' => $requestedAmount,
            'reason' => $reason,
            'details' => $details,
            'status' => 'requested',
        ]);

        $this->notifications->notifyRefundSubmitted($refund);

        return $refund;
    }

    public function approveRefund(RefundRequest $refund, User $reviewer, PaystackService $paystack, ?string $note = null): RefundRequest
    {
        [$lockedRefund, $order, $isPartial] = DB::transaction(function () use ($refund, $reviewer, $note): array {
            $lockedRefund = RefundRequest::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! in_array($lockedRefund->status, ['requested', 'failed'], true)) {
                throw ValidationException::withMessages([
                    'refund' => 'Only pending or failed refund requests can be approved.',
                ]);
            }

            $order = Order::with(['store', 'items'])->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
            $retryablePending = $lockedRefund->status === 'failed' && $order->payment_status === 'refund_pending';
            if ((! $retryablePending && $order->payment_status !== 'paid') || blank($order->payment_reference)) {
                throw ValidationException::withMessages([
                    'refund' => 'This order does not have a verified Paystack reference to refund.',
                ]);
            }

            $maxRefundable = round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2);
            $isPartial = (float) $lockedRefund->amount > 0 && (float) $lockedRefund->amount < ($maxRefundable - 0.009);

            // Atomically claim the refund before calling Paystack so concurrent clicks cannot double-refund.
            $lockedRefund->update([
                'status' => 'processing',
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);
            $order->update([
                'status' => 'refund_pending',
                'payment_status' => 'refund_pending',
            ]);

            return [$lockedRefund, $order, $isPartial];
        });

        try {
            $paystackResponse = $paystack->refund(
                $order->payment_reference,
                $isPartial ? (float) $lockedRefund->amount : null,
            );
        } catch (Throwable $exception) {
            report($exception);
            DB::transaction(function () use ($lockedRefund, $order, $reviewer, $note, $exception): void {
                $lockedRefund->update([
                    'status' => 'failed',
                    'reviewed_by' => $reviewer->id,
                    'review_note' => trim(($note ? $note . ' · ' : '') . 'Paystack refund failed: ' . $exception->getMessage()),
                    'reviewed_at' => now(),
                ]);
                if ($order->fresh()?->payment_status === 'refund_pending') {
                    $order->update([
                        'status' => 'confirmed',
                        'payment_status' => 'paid',
                    ]);
                }
            });

            throw ValidationException::withMessages([
                'refund' => 'Paystack could not initiate the refund right now. Check Paystack configuration and try again.',
            ]);
        }

        $providerStatus = (string) ($paystackResponse['status'] ?? '');
        $succeeded = in_array($providerStatus, ['processed', 'success'], true);

        DB::transaction(function () use ($lockedRefund, $order, $reviewer, $note, $paystackResponse, $succeeded): void {
            $lockedRefund->update([
                'status' => $succeeded ? 'refunded' : 'processing',
                'paystack_refund_reference' => (string) ($paystackResponse['id'] ?? $paystackResponse['refund_reference'] ?? $order->payment_reference),
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
                'refunded_at' => $succeeded ? now() : null,
            ]);

            $order->update([
                'status' => $succeeded ? 'refunded' : 'refund_pending',
                'payment_status' => $succeeded ? 'refunded' : 'refund_pending',
            ]);
        });

        $fresh = $lockedRefund->fresh() ?? $lockedRefund;
        $this->notifications->notifyRefundStatusChanged($fresh);

        return $fresh;
    }

    public function rejectRefund(RefundRequest $refund, User $reviewer, string $note): RefundRequest
    {
        if (! in_array($refund->status, ['requested', 'failed'], true)) {
            throw ValidationException::withMessages([
                'refund' => 'Only pending refund requests can be rejected.',
            ]);
        }

        $refund->update([
            'status' => 'rejected',
            'reviewed_by' => $reviewer->id,
            'review_note' => $note,
            'reviewed_at' => now(),
        ]);

        $fresh = $refund->fresh() ?? $refund;
        $this->notifications->notifyRefundStatusChanged($fresh);

        return $fresh;
    }

    public function reconcileRefundWebhook(string $reference, bool $succeeded): void
    {
        if ($reference === '') {
            return;
        }

        $orders = Order::where('payment_reference', $reference)->get();
        foreach ($orders as $order) {
            if ($succeeded) {
                $order->update(['payment_status' => 'refunded', 'status' => 'refunded']);
                $refunds = RefundRequest::where('order_id', $order->id)
                    ->whereIn('status', ['requested', 'approved', 'processing'])
                    ->get();
                foreach ($refunds as $refund) {
                    $refund->update(['status' => 'refunded', 'refunded_at' => now()]);
                    $this->notifications->notifyRefundStatusChanged($refund->fresh() ?? $refund);
                }
            } else {
                $refunds = RefundRequest::where('order_id', $order->id)
                    ->where('status', 'processing')
                    ->get();
                if ($refunds->isNotEmpty() && $order->payment_status === 'refund_pending') {
                    $order->update(['payment_status' => 'paid', 'status' => 'confirmed']);
                }
                foreach ($refunds as $refund) {
                    $refund->update(['status' => 'failed']);
                    $this->notifications->notifyRefundStatusChanged($refund->fresh() ?? $refund);
                }
            }
        }
    }
}

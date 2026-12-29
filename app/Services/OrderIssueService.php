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
        $refund = DB::transaction(function () use ($order, $buyer, $reason, $details, $amount): RefundRequest {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $lockedOrder->isRefundable()) {
                throw ValidationException::withMessages([
                    'order' => 'Only paid orders that have not already been refunded can request a refund.',
                ]);
            }

            $hasOpenRequest = $lockedOrder->refundRequests()
                ->whereIn('status', ['requested', 'approved', 'processing'])
                ->exists();
            if ($hasOpenRequest) {
                throw ValidationException::withMessages([
                    'order' => 'A refund request is already open for this order.',
                ]);
            }

            // Under bearer='subaccount', Paystack deducts payment_fee from the seller, not the buyer.
            $maxRefundable = round((float) ($lockedOrder->payment_total ?? $lockedOrder->total), 2);
            $alreadyRefunded = round((float) $lockedOrder->refundRequests()->where('status', 'refunded')->sum('amount'), 2);
            $remainingRefundable = round(max(0.0, $maxRefundable - $alreadyRefunded), 2);

            if ($remainingRefundable <= 0) {
                throw ValidationException::withMessages([
                    'order' => 'This order has already been refunded in full.',
                ]);
            }

            $requestedAmount = $amount !== null ? round($amount, 2) : $remainingRefundable;

            if ($requestedAmount <= 0 || $requestedAmount > $remainingRefundable) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund amount must be greater than zero and cannot exceed the remaining amount paid.',
                ]);
            }

            return RefundRequest::create([
                'order_id' => $lockedOrder->id,
                'store_id' => $lockedOrder->store_id,
                'user_id' => $buyer?->id ?? $lockedOrder->user_id,
                'amount' => $requestedAmount,
                'reason' => $reason,
                'details' => $details,
                'status' => 'requested',
            ]);
        });

        $this->notifications->notifyRefundSubmitted($refund);

        return $refund;
    }

    public function approveRefund(RefundRequest $refund, User $reviewer, PaystackService $paystack, ?string $note = null): RefundRequest
    {
        [$lockedRefund, $order, $isPartial, $coversFullOrder, $previousStatus] = DB::transaction(function () use ($refund, $reviewer, $note): array {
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

            $maxRefundable = round((float) ($order->payment_total ?? $order->total), 2);
            $alreadyRefunded = round((float) $order->refundRequests()
                ->whereKeyNot($lockedRefund->id)
                ->where('status', 'refunded')
                ->sum('amount'), 2);
            $remainingRefundable = round(max(0.0, $maxRefundable - $alreadyRefunded), 2);

            if ((float) $lockedRefund->amount > $remainingRefundable + 0.009) {
                throw ValidationException::withMessages([
                    'refund' => 'This refund amount exceeds the remaining refundable balance on this order.',
                ]);
            }

            $isPartial = (float) $lockedRefund->amount > 0 && (float) $lockedRefund->amount < ($maxRefundable - 0.009);
            $coversFullOrder = ($alreadyRefunded + (float) $lockedRefund->amount) >= ($maxRefundable - 0.009);
            $previousStatus = $order->status === 'refund_pending' ? 'confirmed' : $order->status;

            // Atomically claim the refund before calling Paystack so concurrent clicks cannot double-refund.
            $lockedRefund->update([
                'status' => 'processing',
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            if ($coversFullOrder) {
                $order->update([
                    'status' => 'refund_pending',
                    'payment_status' => 'refund_pending',
                ]);
            }

            return [$lockedRefund, $order, $isPartial, $coversFullOrder, $previousStatus];
        });

        try {
            $paystackResponse = $paystack->refund(
                $order->payment_reference,
                $isPartial ? (float) $lockedRefund->amount : null,
            );
        } catch (Throwable $exception) {
            report($exception);
            DB::transaction(function () use ($lockedRefund, $order, $reviewer, $note, $exception, $coversFullOrder, $previousStatus): void {
                $lockedRefund->update([
                    'status' => 'failed',
                    'reviewed_by' => $reviewer->id,
                    'review_note' => trim(($note ? $note . ' · ' : '') . 'Paystack refund failed: ' . $exception->getMessage()),
                    'reviewed_at' => now(),
                ]);
                if ($coversFullOrder && $order->fresh()?->payment_status === 'refund_pending') {
                    $order->update([
                        'status' => $previousStatus,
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

        DB::transaction(function () use ($lockedRefund, $order, $reviewer, $note, $paystackResponse, $succeeded, $coversFullOrder): void {
            $lockedRefund->update([
                'status' => $succeeded ? 'refunded' : 'processing',
                'paystack_refund_reference' => (string) ($paystackResponse['id'] ?? $paystackResponse['refund_reference'] ?? $order->payment_reference),
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
                'refunded_at' => $succeeded ? now() : null,
            ]);

            if ($coversFullOrder) {
                $order->update([
                    'status' => $succeeded ? 'refunded' : 'refund_pending',
                    'payment_status' => $succeeded ? 'refunded' : 'refund_pending',
                ]);
            }
        });

        $fresh = $lockedRefund->fresh() ?? $lockedRefund;
        $this->notifications->notifyRefundStatusChanged($fresh);

        return $fresh;
    }

    public function rejectRefund(RefundRequest $refund, User $reviewer, string $note): RefundRequest
    {
        $fresh = DB::transaction(function () use ($refund, $reviewer, $note): RefundRequest {
            $locked = RefundRequest::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['requested', 'failed'], true)) {
                throw ValidationException::withMessages([
                    'refund' => 'Only pending refund requests can be rejected.',
                ]);
            }

            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh() ?? $locked;
        });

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
                $toNotify = [];
                DB::transaction(function () use ($order, &$toNotify): void {
                    $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                    $refunds = RefundRequest::where('order_id', $lockedOrder->id)
                        ->whereIn('status', ['requested', 'approved', 'processing'])
                        ->lockForUpdate()
                        ->get();
                    foreach ($refunds as $refund) {
                        $refund->update(['status' => 'refunded', 'refunded_at' => now()]);
                        $toNotify[] = $refund->fresh() ?? $refund;
                    }

                    $maxRefundable = round((float) ($lockedOrder->payment_total ?? $lockedOrder->total), 2);
                    $totalRefunded = round((float) RefundRequest::where('order_id', $lockedOrder->id)
                        ->where('status', 'refunded')
                        ->sum('amount'), 2);

                    // Mark order refunded when there are no RefundRequest records (e.g. out-of-stock auto-refund)
                    // or when cumulative refunded amount covers the full order payment.
                    $hasAnyRefundRequests = RefundRequest::where('order_id', $lockedOrder->id)->exists();
                    if (! $hasAnyRefundRequests || $totalRefunded >= ($maxRefundable - 0.009)) {
                        $lockedOrder->update(['payment_status' => 'refunded', 'status' => 'refunded']);
                    }
                });

                foreach ($toNotify as $refund) {
                    $this->notifications->notifyRefundStatusChanged($refund);
                }
            } else {
                $toNotify = [];
                DB::transaction(function () use ($order, &$toNotify): void {
                    $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                    $refunds = RefundRequest::where('order_id', $lockedOrder->id)
                        ->where('status', 'processing')
                        ->lockForUpdate()
                        ->get();
                    if ($refunds->isNotEmpty() && $lockedOrder->payment_status === 'refund_pending') {
                        $lockedOrder->update(['payment_status' => 'paid', 'status' => 'confirmed']);
                    }
                    foreach ($refunds as $refund) {
                        $refund->update(['status' => 'failed']);
                        $toNotify[] = $refund->fresh() ?? $refund;
                    }
                });

                foreach ($toNotify as $refund) {
                    $this->notifications->notifyRefundStatusChanged($refund);
                }
            }
        }
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Services\NotificationDispatcher;
use App\Services\OrderIssueService;
use App\Services\PayoutReconciliationService;
use App\Services\PaystackService;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrderController extends Controller
{
    public function index(Request $request, PaystackService $paystack, PayoutReconciliationService $reconciliation)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $commissionRate = $paystack->checkoutCommissionPercentage($store);

        $filter = (string) $request->query('filter', 'all');
        $query = $store->orders()->with(['items', 'refundRequests', 'disputes', 'messages.sender:id,name'])->latest();

        if ($filter === 'paid') {
            $query->where('payment_status', 'paid');
        } elseif ($filter === 'pending') {
            $query->whereIn('status', ['pending', 'awaiting_payment']);
        } elseif (in_array($filter, ['confirmed', 'preparing', 'ready_for_pickup', 'completed', 'cancelled'], true)) {
            $query->where('status', $filter);
        } else {
            $filter = 'all';
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($orders) use ($search) {
                $orders->where('order_number', 'like', "%{$search}%")
                    ->orWhere('buyer_name', 'like', "%{$search}%")
                    ->orWhere('buyer_phone', 'like', "%{$search}%");
            });
        }

        $orders = $query->paginate(25)->withQueryString();
        $orders->setCollection($orders->getCollection()->map(fn (Order $order) => [
            'id' => (int) $order->id,
            'orderNumber' => $order->order_number,
            'buyerName' => $order->buyer_name,
            'buyerPhone' => $order->buyer_phone,
            'buyerWhatsAppUrl' => $this->buyerWhatsAppUrl($order, $store->name),
            'status' => $order->status,
            'paymentStatus' => $order->payment_status,
            'paymentMethod' => $order->payment_method,
            'fulfillmentType' => $order->fulfillment_type,
            'pickupLocation' => $order->pickup_location,
            'deliveryZone' => $order->delivery_zone,
            'hasPickupCode' => $order->fulfillment_type === 'campus_pickup' && filled($order->pickup_code),
            'pickupVerifiedAt' => $order->pickup_verified_at?->toIso8601String(),
            'total' => (float) $order->total,
            'paymentFee' => (float) $order->payment_fee,
            'payoutBreakdown' => $order->payment_method === 'paystack'
                ? $reconciliation->orderBreakdown($order, $commissionRate)
                : null,
            'notes' => $order->notes,
            'createdAt' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->product_name,
                'variantName' => $item->variant_name,
                'quantity' => (int) $item->quantity,
                'lineTotal' => (float) $item->line_total,
            ])->values(),
            'refundRequests' => $order->refundRequests->map(fn (RefundRequest $refund) => [
                'id' => (int) $refund->id,
                'amount' => (float) $refund->amount,
                'reason' => $refund->reason,
                'details' => $refund->details,
                'status' => $refund->status,
                'reviewNote' => $refund->review_note,
                'createdAt' => $refund->created_at?->toIso8601String(),
            ])->values(),
            'disputes' => $order->disputes->map(fn (OrderDispute $dispute) => [
                'id' => (int) $dispute->id,
                'reason' => $dispute->reason,
                'details' => $dispute->details,
                'status' => $dispute->status,
                'sellerResponse' => $dispute->seller_response,
                'adminResolution' => $dispute->admin_resolution,
                'createdAt' => $dispute->created_at?->toIso8601String(),
            ])->values(),
            'messages' => $order->messages->map(fn ($message) => [
                'id' => (int) $message->id,
                'senderRole' => $message->sender_role,
                'senderName' => $message->sender?->name ?? ucfirst($message->sender_role),
                'body' => $message->body,
                'hasAttachment' => filled($message->attachment_path),
                'attachmentUrl' => filled($message->attachment_path) ? route('order-messages.attachment', ['message' => $message->id]) : null,
                'createdAt' => $message->created_at?->toIso8601String(),
            ])->values(),
        ]));

        return Inertia::render('Dashboard/Orders', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'filter' => $filter,
                'search' => $search,
                'orders' => $orders,
            ],
        ));
    }

    public function updateStatus(Request $request, Store $store, Order $order, NotificationDispatcher $notifications): RedirectResponse
    {
        $this->authorizeOrder($request, $store, $order);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'ready_for_pickup', 'completed', 'cancelled'])],
            'pickup_code' => ['nullable', 'string', 'max:12'],
        ]);

        if (! in_array($order->payment_status, ['contact_pending', 'paid'], true)) {
            throw ValidationException::withMessages([
                'status' => 'This order cannot be fulfilled until payment is confirmed or the buyer contacts the seller.',
            ]);
        }

        if ($validated['status'] === 'cancelled' && $order->payment_status === 'paid') {
            throw ValidationException::withMessages([
                'status' => 'Paid orders cannot be cancelled here. Approve a refund request or contact support.',
            ]);
        }

        $updates = ['status' => $validated['status']];
        $enteredCode = trim((string) ($validated['pickup_code'] ?? ''));
        if (
            $validated['status'] === 'completed'
            && $enteredCode !== ''
            && $order->fulfillment_type === 'campus_pickup'
            && filled($order->pickup_code)
        ) {
            $normalizedCode = preg_replace('/\D+/', '', $enteredCode) ?? '';
            if (! hash_equals((string) $order->pickup_code, $normalizedCode)) {
                throw ValidationException::withMessages([
                    'pickup_code' => 'Pickup confirmation code does not match this order. Leave blank to complete without code.',
                ]);
            }
            $updates['pickup_verified_at'] = now();
        }

        $order->update($updates);
        $notifications->notifyOrderStatusChanged($order->fresh(['store', 'user']) ?? $order);

        return back()->with('status', 'Order status updated.');
    }

    public function approveRefund(Request $request, Store $store, RefundRequest $refundRequest, OrderIssueService $issues, PaystackService $paystack): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()) && $refundRequest->store_id === $store->id, 403);
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $issues->approveRefund($refundRequest, $request->user(), $paystack, $validated['note'] ?? null);

        return back()->with('status', 'Refund initiated through Paystack.');
    }

    public function rejectRefund(Request $request, Store $store, RefundRequest $refundRequest, OrderIssueService $issues): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()) && $refundRequest->store_id === $store->id, 403);
        $validated = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $issues->rejectRefund($refundRequest, $request->user(), $validated['note']);

        return back()->with('status', 'Refund request declined.');
    }

    public function respondDispute(Request $request, Store $store, OrderDispute $dispute, NotificationDispatcher $notifications): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()) && $dispute->store_id === $store->id, 403);
        $validated = $request->validate([
            'seller_response' => ['required', 'string', 'max:1500'],
            'status' => ['nullable', Rule::in(['seller_responded', 'resolved'])],
        ]);

        $nextStatus = $validated['status'] ?? 'seller_responded';
        $dispute->update([
            'seller_response' => $validated['seller_response'],
            'status' => $nextStatus,
            'resolved_by' => $nextStatus === 'resolved' ? $request->user()->id : $dispute->resolved_by,
            'resolved_at' => $nextStatus === 'resolved' ? now() : $dispute->resolved_at,
        ]);

        $notifications->notifyDisputeUpdated($dispute->fresh() ?? $dispute);

        return back()->with('status', 'Response sent to buyer.');
    }

    private function authorizeOrder(Request $request, Store $store, Order $order): void
    {
        abort_unless($store->isManagedBy($request->user()), 403);
        abort_unless($order->store_id === $store->id, 404);
    }

    private function buyerWhatsAppUrl(Order $order, string $storeName): ?string
    {
        $number = preg_replace('/\D+/', '', $order->buyer_phone) ?? '';
        if ($number === '') {
            return null;
        }

        $message = "Hi {$order->buyer_name}, this is {$storeName}. I'm following up about your Campus Store order {$order->order_number}.";

        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }
}

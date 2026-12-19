<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\OrderMessage;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Services\OrderIssueService;
use App\Services\PayoutReconciliationService;
use App\Services\PaystackService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminFinanceController extends Controller
{
    public function orders(Request $request, PayoutReconciliationService $reconciliation): Response
    {
        $search = trim((string) $request->query('q', ''));
        $payment = trim((string) $request->query('payment', 'all'));

        $query = Order::query()
            ->with(['store:id,name,slug', 'seller:id,name', 'messages.sender:id,name'])
            ->withCount('items')
            ->latest();

        if (in_array($payment, ['paid', 'pending', 'failed', 'refund_pending', 'refunded', 'contact_pending'], true)) {
            $query->where('payment_status', $payment);
        } else {
            $payment = 'all';
        }

        if ($search !== '') {
            $query->where(function ($orders) use ($search): void {
                $orders->where('order_number', 'like', "%{$search}%")
                    ->orWhere('buyer_name', 'like', "%{$search}%")
                    ->orWhere('payment_reference', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        }

        $orders = $query->paginate(20)->withQueryString()->through(fn (Order $order) => [
            'id' => (int) $order->id,
            'orderNumber' => $order->order_number,
            'storeId' => $order->store_id ? (int) $order->store_id : null,
            'sellerUserId' => $order->seller_user_id ? (int) $order->seller_user_id : null,
            'storeName' => $order->store?->name ?? ($order->seller ? $order->seller->name . ' · Direct' : 'Unknown'),
            'storeSlug' => $order->store?->slug ?? '',
            'buyerName' => $order->buyer_name,
            'buyerPhone' => $order->buyer_phone,
            'buyerEmail' => $order->buyer_email,
            'status' => $order->status,
            'fulfillmentType' => $order->fulfillment_type,
            'pickupLocation' => $order->pickup_location,
            'deliveryZone' => $order->delivery_zone,
            'paymentMethod' => $order->payment_method,
            'paymentStatus' => $order->payment_status,
            'paymentReference' => $order->payment_reference,
            'subtotal' => (float) $order->subtotal,
            'deliveryFee' => (float) $order->delivery_fee,
            'discountAmount' => (float) $order->discount_amount,
            'total' => (float) $order->total,
            'paymentTotal' => $order->payment_total !== null ? (float) $order->payment_total : null,
            'amountPaid' => round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2),
            'paymentFee' => (float) $order->payment_fee,
            'notes' => $order->notes,
            'itemsCount' => (int) $order->items_count,
            'messages' => $order->messages->map(fn (OrderMessage $m) => [
                'id' => (int) $m->id,
                'senderRole' => $m->sender_role,
                'senderName' => $m->sender?->name ?? ucfirst($m->sender_role),
                'body' => $m->body,
                'createdAt' => $m->created_at?->toIso8601String(),
            ])->values(),
            'createdAt' => $order->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/OrdersPayments', [
            'badges' => AdminContext::badges(),
            'orders' => $orders,
            'reconciliation' => $reconciliation->forPlatform(),
            'search' => $search,
            'paymentFilter' => $payment,
            'campusZones' => Store::CAMPUS_ZONES,
            'storeOptions' => Store::query()
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Store $s) => ['id' => (int) $s->id, 'name' => $s->name, 'slug' => $s->slug])
                ->values(),
            'productOptions' => Product::query()
                ->with('store:id,name')
                ->whereNotNull('store_id')
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'store_id', 'name', 'price'])
                ->map(fn (Product $p) => [
                    'id' => (int) $p->id,
                    'storeId' => (int) $p->store_id,
                    'name' => $p->name,
                    'storeName' => $p->store?->name ?? '',
                    'price' => (float) $p->price,
                ])->values(),
        ]);
    }

    public function storeOrder(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'fulfillment_type' => ['required', Rule::in(['campus_pickup', 'hostel_delivery'])],
            'pickup_location' => ['nullable', 'string', 'max:120'],
            'delivery_zone' => ['nullable', 'string', 'max:120'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'custom_total' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'status' => ['required', Rule::in(['pending', 'awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup', 'completed', 'cancelled'])],
            'payment_method' => ['required', Rule::in(['contact', 'paystack'])],
            'payment_status' => ['required', Rule::in(['contact_pending', 'pending', 'paid', 'failed', 'refund_pending', 'refunded'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = DB::transaction(function () use ($validated): Order {
            $store = Store::findOrFail($validated['store_id']);
            $qty = (int) ($validated['quantity'] ?? 1);
            $deliveryFee = (float) ($validated['delivery_fee'] ?? 0);
            $product = ! empty($validated['product_id'])
                ? Product::where('store_id', $store->id)->findOrFail($validated['product_id'])
                : null;

            $subtotal = $product
                ? round((float) $product->price * $qty, 2)
                : (float) ($validated['custom_total'] ?? 0);
            $total = round($subtotal + $deliveryFee, 2);

            $order = Order::create([
                'store_id' => $store->id,
                'order_number' => 'CS-' . strtoupper(Str::random(10)),
                'buyer_name' => trim($validated['buyer_name']),
                'buyer_phone' => trim($validated['buyer_phone']),
                'buyer_email' => ($validated['buyer_email'] ?? null) ?: null,
                'status' => $validated['status'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => $validated['payment_status'],
                'paid_at' => $validated['payment_status'] === 'paid' ? now() : null,
                'fulfillment_type' => $validated['fulfillment_type'],
                'pickup_location' => ($validated['pickup_location'] ?? null) ?: $store->pickup_location,
                'delivery_zone' => ($validated['delivery_zone'] ?? null) ?: null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total' => $total,
                'payment_total' => $validated['payment_status'] === 'paid' ? $total : null,
                'notes' => ($validated['notes'] ?? null) ?: null,
            ]);

            if ($product) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => (float) $product->price,
                    'quantity' => $qty,
                    'line_total' => $subtotal,
                ]);
            }

            return $order;
        });

        $audit->log(
            actor: $request->user(),
            action: 'order.created',
            targetType: 'order',
            targetId: (int) $order->id,
            reason: 'Created manual order via platform admin console.',
            after: ['order_number' => $order->order_number, 'total' => (float) $order->total],
            request: $request,
        );

        return back()->with('status', "Order #{$order->order_number} created.");
    }

    public function updateOrder(Request $request, Order $order, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'status' => ['required', Rule::in(['pending', 'awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup', 'completed', 'cancelled', 'payment_failed', 'refund_pending', 'refunded'])],
            'payment_status' => ['required', Rule::in(['contact_pending', 'pending', 'paid', 'failed', 'expired', 'review', 'refund_pending', 'refunded'])],
            'fulfillment_type' => ['required', Rule::in(['campus_pickup', 'hostel_delivery'])],
            'pickup_location' => ['nullable', 'string', 'max:120'],
            'delivery_zone' => ['nullable', 'string', 'max:120'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'total' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['status' => $order->status, 'payment_status' => $order->payment_status, 'total' => (float) $order->total];
        $order->update([
            'buyer_name' => trim($validated['buyer_name']),
            'buyer_phone' => trim($validated['buyer_phone']),
            'buyer_email' => ($validated['buyer_email'] ?? null) ?: null,
            'status' => $validated['status'],
            'payment_status' => $validated['payment_status'],
            'paid_at' => $validated['payment_status'] === 'paid' ? ($order->paid_at ?? now()) : $order->paid_at,
            'fulfillment_type' => $validated['fulfillment_type'],
            'pickup_location' => ($validated['pickup_location'] ?? null) ?: null,
            'delivery_zone' => ($validated['delivery_zone'] ?? null) ?: null,
            'delivery_fee' => (float) ($validated['delivery_fee'] ?? 0),
            'total' => $validated['total'],
            'notes' => ($validated['notes'] ?? null) ?: null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'order.updated',
            targetType: 'order',
            targetId: (int) $order->id,
            reason: $validated['reason'] ?? 'Updated order via platform admin console.',
            before: $before,
            after: ['status' => $order->status, 'payment_status' => $order->payment_status, 'total' => (float) $order->total],
            request: $request,
        );

        return back()->with('status', "Order #{$order->order_number} updated.");
    }

    public function destroyOrder(Request $request, Order $order, AuditLogger $audit): RedirectResponse
    {
        $before = ['order_number' => $order->order_number, 'total' => (float) $order->total];
        $id = (int) $order->id;
        $orderNumber = $order->order_number;

        $order->delete();

        $audit->log(
            actor: $request->user(),
            action: 'order.deleted',
            targetType: 'order',
            targetId: $id,
            reason: 'Deleted order via platform admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Order #{$orderNumber} deleted.");
    }

    public function storeOrderMessage(Request $request, Order $order, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'sender_role' => ['nullable', Rule::in(['admin', 'seller', 'buyer'])],
        ]);

        $message = $order->messages()->create([
            'sender_id' => $request->user()->id,
            'sender_role' => $validated['sender_role'] ?? 'admin',
            'body' => trim($validated['body']),
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'order_message.created',
            targetType: 'order_message',
            targetId: (int) $message->id,
            reason: "Added order chat message on #{$order->order_number}.",
            after: ['order_id' => $order->id, 'sender_role' => $message->sender_role],
            request: $request,
        );

        return back()->with('status', "Message posted to order #{$order->order_number}.");
    }

    public function updateOrderMessage(Request $request, OrderMessage $message, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $before = ['body' => $message->body];
        $message->update(['body' => trim($validated['body'])]);

        $audit->log(
            actor: $request->user(),
            action: 'order_message.updated',
            targetType: 'order_message',
            targetId: (int) $message->id,
            reason: 'Edited order chat message via admin console.',
            before: $before,
            after: ['body' => $message->body],
            request: $request,
        );

        return back()->with('status', "Order message #{$message->id} updated.");
    }

    public function destroyOrderMessage(Request $request, OrderMessage $message, AuditLogger $audit): RedirectResponse
    {
        $before = ['order_id' => $message->order_id, 'body' => $message->body];
        $id = (int) $message->id;
        $message->delete();

        $audit->log(
            actor: $request->user(),
            action: 'order_message.deleted',
            targetType: 'order_message',
            targetId: $id,
            reason: 'Deleted order chat message via admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Order message #{$id} deleted.");
    }

    public function disputes(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $refundStatus = trim((string) $request->query('refund_status', 'all'));
        $disputeStatus = trim((string) $request->query('dispute_status', 'all'));

        $refundQuery = RefundRequest::query()
            ->with(['order:id,order_number,payment_reference,payment_status', 'store:id,name,slug', 'user:id,name,email'])
            ->latest();

        if (in_array($refundStatus, ['requested', 'approved', 'processing', 'refunded', 'rejected', 'failed'], true)) {
            $refundQuery->where('status', $refundStatus);
        } else {
            $refundStatus = 'all';
        }

        if ($search !== '') {
            $refundQuery->where(function ($q) use ($search): void {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$search}%"))
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $refunds = $refundQuery
            ->paginate(15, ['*'], 'refunds_page')
            ->withQueryString()
            ->through(fn (RefundRequest $refund) => [
                'id' => (int) $refund->id,
                'orderId' => (int) $refund->order_id,
                'orderNumber' => $refund->order?->order_number ?? '',
                'paymentStatus' => $refund->order?->payment_status ?? '',
                'storeName' => $refund->store?->name ?? '',
                'buyerName' => $refund->user?->name ?? 'Buyer',
                'amount' => (float) $refund->amount,
                'reason' => $refund->reason,
                'details' => $refund->details,
                'status' => $refund->status,
                'paystackReference' => $refund->paystack_refund_reference,
                'reviewNote' => $refund->review_note,
                'createdAt' => $refund->created_at?->toIso8601String(),
            ]);

        $disputeQuery = OrderDispute::query()
            ->with(['order.messages.sender:id,name', 'store:id,name,slug', 'user:id,name,email'])
            ->latest();

        if (in_array($disputeStatus, ['open', 'investigating', 'resolved_refund', 'resolved_dismissed', 'closed'], true)) {
            $disputeQuery->where('status', $disputeStatus);
        } else {
            $disputeStatus = 'all';
        }

        if ($search !== '') {
            $disputeQuery->where(function ($q) use ($search): void {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$search}%"))
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $disputes = $disputeQuery
            ->paginate(15, ['*'], 'disputes_page')
            ->withQueryString()
            ->through(fn (OrderDispute $dispute) => [
                'id' => (int) $dispute->id,
                'orderId' => (int) $dispute->order_id,
                'orderNumber' => $dispute->order?->order_number ?? '',
                'storeName' => $dispute->store?->name ?? '',
                'buyerName' => $dispute->user?->name ?? 'Buyer',
                'reason' => $dispute->reason,
                'details' => $dispute->details,
                'status' => $dispute->status,
                'sellerResponse' => $dispute->seller_response,
                'adminResolution' => $dispute->admin_resolution,
                'createdAt' => $dispute->created_at?->toIso8601String(),
                'messages' => ($dispute->order?->messages ?? collect())->map(fn ($message) => [
                    'id' => (int) $message->id,
                    'senderRole' => $message->sender_role,
                    'senderName' => $message->sender?->name ?? ucfirst($message->sender_role),
                    'body' => $message->body,
                    'hasAttachment' => filled($message->attachment_path),
                    'attachmentUrl' => filled($message->attachment_path) ? route('order-messages.attachment', ['message' => $message->id]) : null,
                    'createdAt' => $message->created_at?->toIso8601String(),
                ])->values(),
            ]);

        return Inertia::render('Admin/DisputesRefunds', [
            'badges' => AdminContext::badges(),
            'refunds' => $refunds,
            'disputes' => $disputes,
            'search' => $search,
            'refundStatusFilter' => $refundStatus,
            'disputeStatusFilter' => $disputeStatus,
            'orderOptions' => Order::query()
                ->with(['store:id,name', 'user:id,name,email'])
                ->whereNotNull('store_id')
                ->latest()
                ->limit(150)
                ->get(['id', 'store_id', 'user_id', 'order_number', 'buyer_name', 'total'])
                ->map(fn (Order $o) => [
                    'id' => (int) $o->id,
                    'orderNumber' => $o->order_number,
                    'storeName' => $o->store?->name ?? 'Shop',
                    'buyerName' => $o->buyer_name,
                    'total' => (float) $o->total,
                ])->values(),
        ]);
    }

    public function storeRefund(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'reason' => ['required', 'string', 'min:3', 'max:180'],
            'details' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['requested', 'approved', 'processing', 'refunded', 'rejected', 'failed'])],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::findOrFail($validated['order_id']);
        if (! $order->store_id) {
            throw ValidationException::withMessages(['order_id' => 'Choose a store order for refund record creation.']);
        }

        $refund = RefundRequest::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'user_id' => $order->user_id ?? $request->user()->id,
            'amount' => $validated['amount'],
            'reason' => trim($validated['reason']),
            'details' => ($validated['details'] ?? null) ?: null,
            'status' => $validated['status'],
            'reviewed_by' => $validated['status'] !== 'requested' ? $request->user()->id : null,
            'review_note' => ($validated['review_note'] ?? null) ?: null,
            'reviewed_at' => $validated['status'] !== 'requested' ? now() : null,
            'refunded_at' => $validated['status'] === 'refunded' ? now() : null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'refund.created',
            targetType: 'refund_request',
            targetId: (int) $refund->id,
            reason: $refund->reason,
            after: ['order_id' => $order->id, 'amount' => (float) $refund->amount, 'status' => $refund->status],
            request: $request,
        );

        return back()->with('status', "Refund request #{$refund->id} created.");
    }

    public function updateRefund(Request $request, RefundRequest $refundRequest, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'reason' => ['required', 'string', 'min:3', 'max:180'],
            'details' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['requested', 'approved', 'processing', 'refunded', 'rejected', 'failed'])],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $before = ['status' => $refundRequest->status, 'amount' => (float) $refundRequest->amount];
        $refundRequest->update([
            'amount' => $validated['amount'],
            'reason' => trim($validated['reason']),
            'details' => ($validated['details'] ?? null) ?: null,
            'status' => $validated['status'],
            'review_note' => ($validated['review_note'] ?? null) ?: null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => $refundRequest->reviewed_at ?? now(),
            'refunded_at' => $validated['status'] === 'refunded' ? ($refundRequest->refunded_at ?? now()) : $refundRequest->refunded_at,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'refund.updated',
            targetType: 'refund_request',
            targetId: (int) $refundRequest->id,
            reason: $validated['review_note'] ?? 'Updated refund record via admin console.',
            before: $before,
            after: ['status' => $refundRequest->status, 'amount' => (float) $refundRequest->amount],
            request: $request,
        );

        if ($before['status'] !== $refundRequest->status) {
            $notifications->notifyRefundStatusChanged($refundRequest->fresh() ?? $refundRequest);
        }

        return back()->with('status', "Refund #{$refundRequest->id} updated.");
    }

    public function destroyRefund(Request $request, RefundRequest $refundRequest, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $refundRequest->id;
        $before = ['order_id' => $refundRequest->order_id, 'status' => $refundRequest->status];
        $refundRequest->delete();

        $audit->log(
            actor: $request->user(),
            action: 'refund.deleted',
            targetType: 'refund_request',
            targetId: $id,
            reason: 'Deleted refund request via admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Refund #{$id} deleted.");
    }

    public function storeDispute(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'reason' => ['required', 'string', 'min:3', 'max:180'],
            'details' => ['required', 'string', 'min:3', 'max:2000'],
            'status' => ['required', Rule::in(['open', 'seller_responded', 'resolved', 'closed'])],
            'seller_response' => ['nullable', 'string', 'max:1500'],
            'admin_resolution' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = Order::findOrFail($validated['order_id']);
        if (! $order->store_id) {
            throw ValidationException::withMessages(['order_id' => 'Choose a store order for dispute creation.']);
        }

        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'user_id' => $order->user_id ?? $request->user()->id,
            'reason' => trim($validated['reason']),
            'details' => trim($validated['details']),
            'status' => $validated['status'],
            'seller_response' => ($validated['seller_response'] ?? null) ?: null,
            'admin_resolution' => ($validated['admin_resolution'] ?? null) ?: null,
            'resolved_by' => in_array($validated['status'], ['resolved', 'closed'], true) ? $request->user()->id : null,
            'resolved_at' => in_array($validated['status'], ['resolved', 'closed'], true) ? now() : null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'dispute.created',
            targetType: 'order_dispute',
            targetId: (int) $dispute->id,
            reason: $dispute->reason,
            after: ['order_id' => $order->id, 'status' => $dispute->status],
            request: $request,
        );

        return back()->with('status', "Dispute #{$dispute->id} created.");
    }

    public function updateDispute(Request $request, OrderDispute $dispute, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:180'],
            'details' => ['required', 'string', 'min:3', 'max:2000'],
            'status' => ['required', Rule::in(['open', 'seller_responded', 'resolved', 'closed'])],
            'seller_response' => ['nullable', 'string', 'max:1500'],
            'admin_resolution' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = ['status' => $dispute->status];
        $dispute->update([
            'reason' => trim($validated['reason']),
            'details' => trim($validated['details']),
            'status' => $validated['status'],
            'seller_response' => ($validated['seller_response'] ?? null) ?: null,
            'admin_resolution' => ($validated['admin_resolution'] ?? null) ?: null,
            'resolved_by' => in_array($validated['status'], ['resolved', 'closed'], true) ? $request->user()->id : null,
            'resolved_at' => in_array($validated['status'], ['resolved', 'closed'], true) ? ($dispute->resolved_at ?? now()) : null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'dispute.updated',
            targetType: 'order_dispute',
            targetId: (int) $dispute->id,
            reason: $validated['admin_resolution'] ?? 'Updated dispute via admin console.',
            before: $before,
            after: ['status' => $dispute->status],
            request: $request,
        );

        if ($before['status'] !== $dispute->status) {
            $notifications->notifyDisputeUpdated($dispute->fresh() ?? $dispute);
        }

        return back()->with('status', "Dispute #{$dispute->id} updated.");
    }

    public function destroyDispute(Request $request, OrderDispute $dispute, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $dispute->id;
        $before = ['order_id' => $dispute->order_id, 'status' => $dispute->status];
        $dispute->delete();

        $audit->log(
            actor: $request->user(),
            action: 'dispute.deleted',
            targetType: 'order_dispute',
            targetId: $id,
            reason: 'Deleted dispute via admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Dispute #{$id} deleted.");
    }

    public function approveRefund(
        Request $request,
        RefundRequest $refundRequest,
        OrderIssueService $issues,
        PaystackService $paystack,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $before = ['status' => $refundRequest->status];
        $updated = $issues->approveRefund($refundRequest, $request->user(), $paystack, $validated['reason']);

        $audit->log(
            actor: $request->user(),
            action: 'refund.approved',
            targetType: 'refund_request',
            targetId: (int) $refundRequest->id,
            reason: $validated['reason'],
            before: $before,
            after: ['status' => $updated->status, 'paystack_refund_reference' => $updated->paystack_refund_reference],
            request: $request,
        );

        return back()->with('status', "Refund #{$refundRequest->id} processed ({$updated->status}).");
    }

    public function rejectRefund(Request $request, RefundRequest $refundRequest, OrderIssueService $issues, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $before = ['status' => $refundRequest->status];
        $updated = $issues->rejectRefund($refundRequest, $request->user(), $validated['reason']);

        $audit->log(
            actor: $request->user(),
            action: 'refund.rejected',
            targetType: 'refund_request',
            targetId: (int) $refundRequest->id,
            reason: $validated['reason'],
            before: $before,
            after: ['status' => $updated->status],
            request: $request,
        );

        return back()->with('status', "Refund #{$refundRequest->id} rejected.");
    }

    public function resolveDispute(
        Request $request,
        OrderDispute $dispute,
        NotificationDispatcher $notifications,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'closed'])],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $before = ['status' => $dispute->status];
        $dispute->update([
            'status' => $validated['status'],
            'admin_resolution' => $validated['reason'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $notifications->notifyDisputeUpdated($dispute->fresh() ?? $dispute);
        $audit->log(
            actor: $request->user(),
            action: "dispute.{$validated['status']}",
            targetType: 'order_dispute',
            targetId: (int) $dispute->id,
            reason: $validated['reason'],
            before: $before,
            after: ['status' => $validated['status']],
            request: $request,
        );

        return back()->with('status', "Dispute #{$dispute->id} marked {$validated['status']}.");
    }

    public function syncSettlements(Request $request, AuditLogger $audit): RedirectResponse
    {
        Artisan::call('paystack:sync-settlements');
        $message = trim(Artisan::output()) ?: 'Paystack settlements synced.';

        $audit->log(
            actor: $request->user(),
            action: 'paystack.settlements_synced',
            targetType: 'platform',
            targetId: 0,
            reason: 'Manual Paystack settlement batch sync from admin console.',
            after: ['output' => $message],
            request: $request,
        );

        return back()->with('status', $message);
    }
}

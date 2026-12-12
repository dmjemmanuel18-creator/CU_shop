<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\RefundRequest;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Services\OrderIssueService;
use App\Services\PayoutReconciliationService;
use App\Services\PaystackService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminFinanceController extends Controller
{
    public function orders(Request $request, PayoutReconciliationService $reconciliation): Response
    {
        $search = trim((string) $request->query('q', ''));
        $payment = trim((string) $request->query('payment', 'all'));

        $query = Order::query()->with(['store:id,name,slug'])->withCount('items')->latest();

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
            'storeName' => $order->store?->name ?? 'Unknown',
            'storeSlug' => $order->store?->slug ?? '',
            'buyerName' => $order->buyer_name,
            'status' => $order->status,
            'paymentMethod' => $order->payment_method,
            'paymentStatus' => $order->payment_status,
            'paymentReference' => $order->payment_reference,
            'total' => (float) $order->total,
            'amountPaid' => round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2),
            'paymentFee' => (float) $order->payment_fee,
            'itemsCount' => (int) $order->items_count,
            'createdAt' => $order->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/OrdersPayments', [
            'badges' => AdminContext::badges(),
            'orders' => $orders,
            'reconciliation' => $reconciliation->forPlatform(),
            'search' => $search,
            'paymentFilter' => $payment,
        ]);
    }

    public function disputes(): Response
    {
        $refunds = RefundRequest::query()
            ->with(['order:id,order_number,payment_reference,payment_status', 'store:id,name,slug', 'user:id,name,email'])
            ->latest()
            ->take(40)
            ->get()
            ->map(fn (RefundRequest $refund) => [
                'id' => (int) $refund->id,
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
            ])->values();

        $disputes = OrderDispute::query()
            ->with(['order.messages.sender:id,name', 'store:id,name,slug', 'user:id,name,email'])
            ->latest()
            ->take(40)
            ->get()
            ->map(fn (OrderDispute $dispute) => [
                'id' => (int) $dispute->id,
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
            ])->values();

        return Inertia::render('Admin/DisputesRefunds', [
            'badges' => AdminContext::badges(),
            'refunds' => $refunds,
            'disputes' => $disputes,
        ]);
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

<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\ServiceBooking;
use App\Services\NotificationDispatcher;
use App\Services\OrderIssueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BuyerOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Order::query()
            ->with([
                'store:id,name,slug,status,is_active',
                'seller:id,name',
                'items:id,order_id,product_id,product_name,variant_name,quantity,line_total',
                'refundRequests:id,order_id,status,amount',
                'disputes:id,order_id,status',
                'reviews:id,order_id,product_id,rating',
            ])
            ->where('user_id', $user->id)
            ->latest();

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($orders) use ($search) {
                $orders->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($store) => $store->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('items', fn ($item) => $item->where('product_name', 'like', "%{$search}%"));
            });
        }

        $orders = $query->paginate(12)->withQueryString()->through(fn (Order $order) => [
            'id' => (int) $order->id,
            'orderNumber' => $order->order_number,
            'storeName' => $order->store?->name ?? ($order->seller ? $order->seller->name . ' · Direct seller' : 'Direct seller'),
            'storeSlug' => $order->store?->slug,
            'status' => $order->status,
            'paymentStatus' => $order->payment_status,
            'paymentMethod' => $order->payment_method,
            'total' => (float) $order->total,
            'amountPaid' => round((float) ($order->payment_total ?? $order->total), 2),
            'createdAt' => $order->created_at?->toIso8601String(),
            'canReview' => $order->status === 'completed' || $order->payment_status === 'paid',
            'hasReview' => $order->reviews->isNotEmpty(),
            'refundStatus' => $order->refundRequests->sortByDesc('id')->first()?->status,
            'disputeStatus' => $order->disputes->sortByDesc('id')->first()?->status,
            'items' => $order->items->map(fn ($item) => [
                'productId' => (int) $item->product_id,
                'name' => $item->product_name,
                'variantName' => $item->variant_name,
                'quantity' => (int) $item->quantity,
                'lineTotal' => (float) $item->line_total,
            ])->values(),
        ]);

        $bookings = ServiceBooking::with(['store:id,name,slug', 'seller:id,name', 'product:id,name'])
            ->where('user_id', $user->id)
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (ServiceBooking $b) => [
                'id' => (int) $b->id,
                'storeName' => $b->store?->name ?? $b->seller?->name ?? 'Direct seller',
                'storeSlug' => $b->store?->slug ?? '',
                'productName' => $b->product?->name ?? 'Service',
                'scheduledDate' => $b->scheduled_date?->toDateString(),
                'timeSlot' => $b->time_slot,
                'status' => $b->status,
                'sellerNote' => $b->seller_note,
            ])->values();

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'bookings' => $bookings,
            'search' => $search,
            'statusFilter' => $status !== '' ? $status : 'all',
        ]);
    }

    public function show(Request $request, string $orderNumber): Response
    {
        $order = $this->findAuthorizedOrder($request, $orderNumber);
        $order->load([
            'store:id,name,slug,whatsapp_number,status,is_active',
            'seller:id,name,phone,whatsapp_number',
            'items:id,order_id,product_id,product_name,variant_name,unit_price,quantity,line_total',
            'items.product:id,slug',
            'refundRequests' => fn ($q) => $q->latest(),
            'disputes' => fn ($q) => $q->latest(),
            'reviews',
            'messages.sender:id,name',
        ]);

        $vatAmount = $order->payment_total !== null
            ? max(0.0, round((float) $order->payment_total - (float) $order->total, 2))
            : 0.0;

        $firstProductSlug = $order->items->first()?->product?->slug;
        $receiptUrl = $order->store
            ? route('storefront.order-receipt', ['store' => $order->store->slug, 'order' => $order->order_number])
            : ($firstProductSlug
                ? route('items.order-receipt', ['productSlug' => $firstProductSlug, 'orderNumber' => $order->order_number])
                : null);

        $summary = $order->contactSummaryText();
        $sellerBlock = $order->store
            ? [
                'name' => $order->store->name,
                'slug' => $order->store->slug,
                'whatsappUrl' => $order->store->contactUrl('whatsapp', $summary),
                'contacts' => collect($order->store->contactMethods())
                    ->map(fn (array $contact, string $key) => [
                        'key' => $key,
                        'label' => $contact['label'],
                        'url' => $order->store->contactUrl($key, $summary),
                    ])
                    ->filter(fn (array $contact) => filled($contact['url']))
                    ->values()
                    ->all(),
            ]
            : ($order->seller ? [
                'name' => $order->seller->name . ' · Direct seller',
                'slug' => null,
                'whatsappUrl' => $order->seller->contactUrl('whatsapp', $summary),
                'contacts' => collect($order->seller->contactMethods())
                    ->map(fn (array $contact, string $key) => [
                        'key' => $key,
                        'label' => $contact['label'],
                        'url' => $order->seller->contactUrl($key, $summary),
                    ])
                    ->filter(fn (array $contact) => filled($contact['url']))
                    ->values()
                    ->all(),
            ] : null);

        $amountPaid = round((float) ($order->payment_total ?? $order->total), 2);
        $alreadyRefunded = round((float) $order->refundRequests->where('status', 'refunded')->sum('amount'), 2);
        $remainingRefundable = round(max(0.0, $amountPaid - $alreadyRefunded), 2);

        return Inertia::render('Orders/Show', [
            'order' => [
                'id' => (int) $order->id,
                'orderNumber' => $order->order_number,
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'paymentMethod' => $order->payment_method,
                'paymentReference' => $order->payment_reference,
                'fulfillmentType' => $order->fulfillment_type,
                'pickupLocation' => $order->pickup_location,
                'deliveryZone' => $order->delivery_zone,
                'pickupCode' => $order->fulfillment_type === 'campus_pickup' ? $order->pickup_code : null,
                'pickupVerifiedAt' => $order->pickup_verified_at?->toIso8601String(),
                'subtotal' => (float) $order->subtotal,
                'couponCode' => $order->coupon_code,
                'discountAmount' => (float) $order->discount_amount,
                'deliveryFee' => (float) ($order->payment_delivery_fee ?? $order->delivery_fee),
                'vatAmount' => $vatAmount,
                'paymentFee' => (float) $order->payment_fee,
                'total' => (float) $order->total,
                'amountPaid' => $amountPaid,
                'remainingRefundable' => $remainingRefundable,
                'notes' => $order->notes,
                'createdAt' => $order->created_at?->toIso8601String(),
                'paidAt' => $order->paid_at?->toIso8601String(),
                'canCancel' => $order->isCancellableByBuyer(),
                'canRequestRefund' => $order->isRefundable() && $remainingRefundable > 0 && ! $order->refundRequests->whereIn('status', ['requested', 'approved', 'processing'])->isNotEmpty(),
                'canReview' => $order->status === 'completed' || $order->payment_status === 'paid',
                'receiptUrl' => $receiptUrl,
                'store' => $sellerBlock,
                'items' => $order->items->map(fn ($item) => [
                    'id' => (int) $item->id,
                    'productId' => (int) $item->product_id,
                    'name' => $item->product_name,
                    'variantName' => $item->variant_name,
                    'unitPrice' => (float) $item->unit_price,
                    'quantity' => (int) $item->quantity,
                    'lineTotal' => (float) $item->line_total,
                    'reviewed' => $order->reviews->contains('product_id', $item->product_id),
                ])->values(),
                'refundRequests' => $order->refundRequests->map(fn ($refund) => [
                    'id' => (int) $refund->id,
                    'amount' => (float) $refund->amount,
                    'reason' => $refund->reason,
                    'details' => $refund->details,
                    'status' => $refund->status,
                    'reviewNote' => $refund->review_note,
                    'createdAt' => $refund->created_at?->toIso8601String(),
                ])->values(),
                'disputes' => $order->disputes->map(fn ($dispute) => [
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
            ],
        ]);
    }

    public function showTrack(): Response
    {
        return Inertia::render('Orders/Track', [
            'order' => null,
            'searched' => false,
        ]);
    }

    public function track(Request $request): Response
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string', 'max:60'],
            'contact' => ['required', 'string', 'max:255'],
        ]);

        $orderNumber = trim($validated['order_number']);
        $contact = trim($validated['contact']);
        $normalizedPhone = preg_replace('/\D+/', '', $contact) ?: '';

        $order = Order::with(['store:id,name,slug', 'items:id,order_id,product_name,variant_name,quantity,line_total'])
            ->where('order_number', $orderNumber)
            ->where(function ($query) use ($contact, $normalizedPhone): void {
                $query->whereRaw('LOWER(COALESCE(buyer_email, "")) = ?', [mb_strtolower($contact)]);
                if ($normalizedPhone !== '') {
                    $query->orWhere('buyer_phone_normalized', $normalizedPhone);
                }
            })
            ->first();

        return Inertia::render('Orders/Track', [
            'searched' => true,
            'order' => $order ? [
                'orderNumber' => $order->order_number,
                'storeName' => $order->store?->name ?? 'Campus shop',
                'storeSlug' => $order->store?->slug,
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'fulfillmentType' => $order->fulfillment_type,
                'pickupLocation' => $order->pickup_location,
                'deliveryZone' => $order->delivery_zone,
                'pickupCode' => $order->fulfillment_type === 'campus_pickup' ? $order->pickup_code : null,
                'pickupVerifiedAt' => $order->pickup_verified_at?->toIso8601String(),
                'total' => (float) $order->total,
                'amountPaid' => round((float) ($order->payment_total ?? $order->total), 2),
                'createdAt' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->product_name,
                    'variantName' => $item->variant_name,
                    'quantity' => (int) $item->quantity,
                    'lineTotal' => (float) $item->line_total,
                ])->values(),
            ] : null,
        ]);
    }

    public function cancel(Request $request, string $orderNumber, OrderIssueService $issues): RedirectResponse
    {
        $order = $this->findAuthorizedOrder($request, $orderNumber);
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $issues->cancelUnpaidOrder($order, $request->user(), $validated['reason'] ?? null);

        return back()->with('status', "Order {$order->order_number} has been cancelled and stock restored.");
    }

    public function requestRefund(Request $request, string $orderNumber, OrderIssueService $issues): RedirectResponse
    {
        $order = $this->findAuthorizedOrder($request, $orderNumber);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:1000'],
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        $issues->createRefundRequest(
            $order,
            $request->user(),
            $validated['reason'],
            $validated['details'] ?? null,
            isset($validated['amount']) ? (float) $validated['amount'] : null,
        );

        return back()->with('status', 'Refund request submitted. The seller and platform team can review it.');
    }

    public function openDispute(Request $request, string $orderNumber, NotificationDispatcher $notifications): RedirectResponse
    {
        $order = $this->findAuthorizedOrder($request, $orderNumber);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:160'],
            'details' => ['required', 'string', 'max:1500'],
        ]);

        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'user_id' => $request->user()->id,
            'reason' => $validated['reason'],
            'details' => $validated['details'],
            'status' => 'open',
        ]);

        $notifications->notifyDisputeUpdated($dispute);

        return back()->with('status', 'Order issue reported. The seller has been notified.');
    }

    private function findAuthorizedOrder(Request $request, string $orderNumber): Order
    {
        $user = $request->user();

        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $matchesOwner = $user->isAdmin()
            || $order->user_id === $user->id
            || (filled($order->buyer_email) && mb_strtolower($order->buyer_email) === mb_strtolower($user->email));

        abort_unless($matchesOwner, 403);

        return $order;
    }
}

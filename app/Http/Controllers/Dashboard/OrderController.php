<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $filter = (string) $request->query('filter', 'all');
        $query = $store->orders()->with(['items', 'store'])->latest();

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
            'buyerWhatsAppUrl' => $this->buyerWhatsAppUrl($order),
            'status' => $order->status,
            'paymentStatus' => $order->payment_status,
            'paymentMethod' => $order->payment_method,
            'fulfillmentType' => $order->fulfillment_type,
            'pickupLocation' => $order->pickup_location,
            'deliveryZone' => $order->delivery_zone,
            'total' => (float) $order->total,
            'paymentFee' => (float) $order->payment_fee,
            'notes' => $order->notes,
            'createdAt' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'lineTotal' => (float) $item->line_total,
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

    public function updateStatus(Request $request, Store $store, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $store, $order);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'ready_for_pickup', 'completed', 'cancelled'])],
        ]);

        if (! in_array($order->payment_status, ['contact_pending', 'paid'], true)) {
            throw ValidationException::withMessages([
                'status' => 'This order cannot be fulfilled until payment is confirmed or the buyer contacts the seller.',
            ]);
        }

        if ($validated['status'] === 'cancelled' && $order->payment_status === 'paid') {
            throw ValidationException::withMessages([
                'status' => 'Paid orders cannot be cancelled here. Contact the buyer and handle any refund separately.',
            ]);
        }

        $order->update(['status' => $validated['status']]);

        return back()->with('status', 'Order status updated.');
    }

    private function authorizeOrder(Request $request, Store $store, Order $order): void
    {
        abort_unless($store->user_id === $request->user()->id, 403);
        abort_unless($order->store_id === $store->id, 404);
    }

    private function buyerWhatsAppUrl(Order $order): ?string
    {
        $number = preg_replace('/\D+/', '', $order->buyer_phone) ?? '';
        if ($number === '') {
            return null;
        }

        $message = "Hi {$order->buyer_name}, this is {$order->store?->name}. I'm following up about your Campus Store order {$order->order_number}.";

        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }
}

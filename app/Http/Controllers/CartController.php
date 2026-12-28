<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CartController extends Controller
{
    public function index(Request $request, PaystackService $paystack)
    {
        $user = $request->user();
        $excludedStoreIds = $user ? $user->ownedOrManagedStoreIds() : [];

        $stores = Store::query()
            ->active()
            ->when($excludedStoreIds !== [], fn ($q) => $q->whereNotIn('stores.id', $excludedStoreIds))
            ->latest()
            ->get();

        $storeOptions = $stores->map(fn (Store $store) => [
            'isStandalone' => false,
            'name' => $store->name,
            'slug' => $store->slug,
            'category' => $store->category,
            'verified' => $store->isVerified(),
            'onlineCheckoutEnabled' => (bool) $store->accepts_online_payment,
            'onlineCheckoutAvailable' => $paystack->canCheckoutStore($store),
            'onlineCheckoutMessage' => $paystack->checkoutUnavailableReason($store),
            'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($store),
            'offersPickup' => $store->offers_pickup,
            'offersDelivery' => $store->offers_delivery,
            'pickupLocation' => $store->pickup_location,
            'deliveryZones' => $store->delivery_zones ?? [],
            'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
            'contacts' => collect($store->contactMethods())
                ->map(fn (array $contact, string $key) => ['key' => $key, 'label' => $contact['label']])
                ->values(),
        ])->all();

        $standaloneSellers = User::query()
            ->where('is_suspended', false)
            ->when($user !== null, fn ($q) => $q->where('id', '!=', $user->id))
            ->where(function ($query): void {
                $query->whereHas('standaloneProducts', fn ($q) => $q->where('is_active', true)->where('moderation_status', '!=', 'hidden'))
                    ->orWhereHas('stores', fn ($s) => $s
                        ->where('is_demo', false)
                        ->whereNull('suspended_at')
                        ->where(fn ($q) => $q->whereNotNull('locked_at')->orWhere('status', 'draft'))
                        ->whereHas('products', fn ($q) => $q->where('is_active', true)->where('moderation_status', '!=', 'hidden')));
            })
            ->get();

        foreach ($standaloneSellers as $seller) {
            $storeOptions[] = [
                'isStandalone' => true,
                'name' => $seller->name . ' · Direct seller',
                'slug' => 'seller-' . $seller->id,
                'category' => 'Direct Listings',
                'verified' => $seller->isDirectVerified(),
                'onlineCheckoutEnabled' => $paystack->canCheckoutStandaloneSeller($seller),
                'onlineCheckoutAvailable' => $paystack->canCheckoutStandaloneSeller($seller),
                'onlineCheckoutMessage' => $paystack->standaloneCheckoutUnavailableReason($seller),
                'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($seller),
                'offersPickup' => (bool) ($seller->offers_pickup ?? true),
                'offersDelivery' => false,
                'pickupLocation' => $seller->effectivePickupLocation(),
                'deliveryZones' => [],
                'freeDeliveryThreshold' => null,
                'contacts' => collect($seller->contactMethods())
                    ->map(fn (array $contact, string $key) => ['key' => $key, 'label' => $contact['label']])
                    ->values(),
            ];
        }

        $recentOrders = [];
        if ($user) {
            $recentOrders = Order::query()
                ->with(['items', 'store:id,name,slug', 'seller:id,name'])
                ->where(function ($q) use ($user): void {
                    $q->where('user_id', $user->id);
                    if (filled($user->email)) {
                        $q->orWhereRaw('LOWER(COALESCE(buyer_email, "")) = ?', [mb_strtolower((string) $user->email)]);
                    }
                })
                ->where(function ($q): void {
                    $q->whereNotIn('status', ['cancelled', 'refunded', 'completed'])
                        ->orWhere('created_at', '>=', now()->subDays(14));
                })
                ->latest()
                ->take(20)
                ->get()
                ->map(fn (Order $order) => [
                    'id' => (int) $order->id,
                    'orderNumber' => $order->order_number,
                    'storeSlug' => $order->store?->slug ?? ($order->seller_user_id ? 'seller-' . $order->seller_user_id : ''),
                    'storeName' => $order->store?->name ?? ($order->seller?->name ? $order->seller->name . ' · Direct seller' : 'Direct seller'),
                    'isStandalone' => $order->store_id === null,
                    'status' => $order->status,
                    'statusLabel' => $this->orderStatusLabel((string) $order->status, (string) $order->payment_status),
                    'paymentStatus' => $order->payment_status,
                    'paymentMethod' => $order->payment_method,
                    'total' => (float) $order->total,
                    'createdAt' => $order->created_at?->toIso8601String(),
                    'productIds' => $order->items->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all(),
                    'items' => $order->items->map(fn ($item) => [
                        'name' => $item->product_name,
                        'variantName' => $item->variant_name,
                        'quantity' => (int) $item->quantity,
                        'lineTotal' => (float) $item->line_total,
                    ])->values()->all(),
                    'orderUrl' => route('orders.show', ['orderNumber' => $order->order_number]),
                    'trackUrl' => route('orders.track.form', ['order' => $order->order_number]),
                ])
                ->values()
                ->all();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'stores' => array_values($storeOptions),
                'recentOrders' => $recentOrders,
            ]);
        }

        return Inertia::render('Cart', [
            'stores' => array_values($storeOptions),
            'recentOrders' => $recentOrders,
        ]);
    }

    private function orderStatusLabel(string $status, string $paymentStatus): string
    {
        if ($status === 'awaiting_payment' || $paymentStatus === 'pending' && $status === 'pending') {
            return $status === 'awaiting_payment' ? 'Awaiting payment' : 'Pending confirmation';
        }

        return match ($status) {
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'preparing' => 'Preparing',
            'ready_for_pickup', 'ready' => 'Ready for pickup',
            'out_for_delivery' => 'Out for delivery',
            'completed', 'delivered' => 'Completed',
            'cancelled' => 'Cancelled',
            'refunded' => 'Refunded',
            default => ucwords(str_replace('_', ' ', $status)),
        };
    }
}

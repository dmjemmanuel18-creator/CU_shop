<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SellerAdminController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $products = $store->products();
        $orders = $store->orders();
        $hasProducts = (clone $products)->exists();
        $pendingOrdersCount = (clone $orders)->whereIn('status', ['pending', 'awaiting_payment'])->count();
        $paidOrders = (clone $orders)->where('payment_status', 'paid');
        $recentOrders = (clone $orders)->with('items')->latest()->take(5)->get();

        return Inertia::render('Dashboard/Home', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'setup' => [
                    'hasProducts' => $hasProducts,
                    'hasDesign' => filled($store->logo_path) || filled($store->cover_image_path),
                    'hasPaymentsOrPickup' => $store->accepts_online_payment || $store->offers_pickup || $store->offers_delivery,
                ],
                'stats' => [
                    'products' => (clone $products)->count(),
                    'activeProducts' => (clone $products)->where('is_active', true)->count(),
                    'orders' => (clone $orders)->count(),
                    'pendingOrders' => $pendingOrdersCount,
                    'onlineSales' => (float) (clone $paidOrders)->sum('total'),
                    'paidOrders' => (clone $paidOrders)->count(),
                ],
                'recentOrders' => $recentOrders->map(fn (Order $order) => [
                    'id' => (int) $order->id,
                    'orderNumber' => $order->order_number,
                    'buyerName' => $order->buyer_name,
                    'status' => $order->status,
                    'paymentStatus' => $order->payment_status,
                    'total' => (float) $order->total,
                    'createdAt' => $order->created_at?->toIso8601String(),
                    'itemsCount' => $order->items->sum('quantity'),
                ])->values(),
            ],
        ));
    }
}

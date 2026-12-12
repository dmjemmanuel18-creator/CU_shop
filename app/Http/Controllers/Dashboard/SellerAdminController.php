<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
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

        $productStats = $store->products()
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active_count')
            ->first();
        $orderStats = $store->orders()
            ->selectRaw("
                COUNT(*) as total_count,
                COALESCE(SUM(CASE WHEN status IN ('pending', 'awaiting_payment') THEN 1 ELSE 0 END), 0) as pending_count,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END), 0) as paid_count,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total ELSE 0 END), 0) as paid_sales
            ")
            ->first();
        $recentOrders = $store->orders()
            ->withSum('items as items_count', 'quantity')
            ->latest()
            ->take(5)
            ->get(['id', 'order_number', 'buyer_name', 'status', 'payment_status', 'total', 'created_at']);

        return Inertia::render('Dashboard/Home', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'setup' => [
                    'hasProducts' => ((int) ($productStats?->total_count ?? 0)) > 0,
                    'hasDesign' => filled($store->logo_path) || filled($store->cover_image_path),
                    'hasPaymentsOrPickup' => $store->accepts_online_payment || $store->offers_pickup || $store->offers_delivery,
                ],
                'stats' => [
                    'products' => (int) ($productStats?->total_count ?? 0),
                    'activeProducts' => (int) ($productStats?->active_count ?? 0),
                    'orders' => (int) ($orderStats?->total_count ?? 0),
                    'pendingOrders' => (int) ($orderStats?->pending_count ?? 0),
                    'onlineSales' => (float) ($orderStats?->paid_sales ?? 0),
                    'paidOrders' => (int) ($orderStats?->paid_count ?? 0),
                ],
                'recentOrders' => $recentOrders->map(fn (Order $order) => [
                    'id' => (int) $order->id,
                    'orderNumber' => $order->order_number,
                    'buyerName' => $order->buyer_name,
                    'status' => $order->status,
                    'paymentStatus' => $order->payment_status,
                    'total' => (float) $order->total,
                    'createdAt' => $order->created_at?->toIso8601String(),
                    'itemsCount' => (int) ($order->items_count ?? 0),
                ])->values(),
            ],
        ));
    }
}

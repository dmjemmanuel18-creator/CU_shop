<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AnalyticsController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $orderStats = $store->orders()
            ->selectRaw("
                COUNT(*) as all_orders,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END), 0) as paid_orders,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total ELSE 0 END), 0) as paid_sales
            ")
            ->first();
        $paidCount = (int) ($orderStats?->paid_orders ?? 0);
        $paidSales = (float) ($orderStats?->paid_sales ?? 0);

        $salesByDay = $store->orders()
            ->where('payment_status', 'paid')
            ->where('paid_at', '>=', now()->subDays(6)->startOfDay())
            ->get(['paid_at', 'total'])
            ->groupBy(fn (Order $order) => $order->paid_at?->toDateString())
            ->map(fn ($orders) => (float) $orders->sum('total'));

        $dailySales = collect(range(6, 0))->map(function (int $daysAgo) use ($salesByDay) {
            $date = now()->subDays($daysAgo)->toDateString();

            return [
                'date' => $date,
                'label' => now()->subDays($daysAgo)->format('D'),
                'sales' => (float) ($salesByDay[$date] ?? 0),
            ];
        })->values();

        $topProducts = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $store->id)
            ->where('orders.payment_status', 'paid')
            ->selectRaw('order_items.product_name, SUM(order_items.quantity) as units_sold, SUM(order_items.line_total) as sales_total')
            ->groupBy('order_items.product_name')
            ->orderByDesc('units_sold')
            ->take(5)
            ->get()
            ->map(fn ($item) => [
                'name' => $item->product_name,
                'unitsSold' => (int) $item->units_sold,
                'sales' => (float) $item->sales_total,
            ])->values();

        $lowStockProducts = $store->products()
            ->where('is_active', true)
            ->where('stock', '<=', 5)
            ->orderBy('stock')
            ->take(6)
            ->get(['id', 'name', 'stock']);

        return Inertia::render('Dashboard/Analytics', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'stats' => [
                    'grossSales' => $paidSales,
                    'paidOrders' => $paidCount,
                    'averageOrderValue' => $paidCount > 0 ? round($paidSales / $paidCount, 2) : 0,
                    'lowStockCount' => (clone $store->products())->where('is_active', true)->where('stock', '<=', 5)->count(),
                    'allOrders' => (int) ($orderStats?->all_orders ?? 0),
                ],
                'dailySales' => $dailySales,
                'topProducts' => $topProducts,
                'lowStockProducts' => $lowStockProducts->map(fn (Product $product) => [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'stock' => (int) $product->stock,
                ])->values(),
            ],
        ));
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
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

        $paidOrders = $store->orders()->where('payment_status', 'paid');
        $paidCount = (clone $paidOrders)->count();
        $paidSales = (float) (clone $paidOrders)->sum('total');
        $salesByDay = (clone $paidOrders)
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
            ->whereHas('order', fn ($query) => $query->where('store_id', $store->id)->where('payment_status', 'paid'))
            ->selectRaw('product_name, SUM(quantity) as units_sold, SUM(line_total) as sales_total')
            ->groupBy('product_name')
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
                    'allOrders' => $store->orders()->count(),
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

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $search = trim((string) $request->query('q', ''));
        $matchingPhones = $store->orders()
            ->whereNotNull('buyer_phone_normalized')
            ->where('buyer_phone_normalized', '<>', '')
            ->select('buyer_phone_normalized');

        if ($search !== '') {
            $matchingPhones->where(function ($orders) use ($search) {
                $orders->where('buyer_name', 'like', "%{$search}%")
                    ->orWhere('buyer_email', 'like', "%{$search}%")
                    ->orWhere('buyer_phone', 'like', "%{$search}%");

                $normalizedSearch = preg_replace('/\D+/', '', $search) ?? '';
                if ($normalizedSearch !== '') {
                    $orders->orWhere('buyer_phone_normalized', 'like', "%{$normalizedSearch}%");
                }
            });
        }

        $matchingPhones->distinct();

        $customers = $store->orders()
            ->whereIn('buyer_phone_normalized', $matchingPhones)
            ->select('buyer_phone_normalized')
            ->selectRaw('MAX(created_at) as last_order_at')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN payment_status = ? THEN total ELSE 0 END) as paid_total', ['paid'])
            ->groupBy('buyer_phone_normalized')
            ->orderByDesc('last_order_at')
            ->paginate(25)
            ->withQueryString();

        $phoneKeys = $customers->getCollection()->pluck('buyer_phone_normalized')->all();
        if ($phoneKeys === []) {
            $latestOrders = collect();
        } else {
            $latestOrderIds = $store->orders()
                ->whereIn('buyer_phone_normalized', $phoneKeys)
                ->selectRaw('MAX(id) as latest_id')
                ->groupBy('buyer_phone_normalized')
                ->pluck('latest_id');
            $latestOrders = $store->orders()
                ->whereIn('id', $latestOrderIds)
                ->get(['id', 'buyer_name', 'buyer_phone', 'buyer_phone_normalized', 'buyer_email'])
                ->keyBy('buyer_phone_normalized');
        }

        $customers->setCollection($customers->getCollection()->map(function ($customer) use ($latestOrders) {
            $latest = $latestOrders->get($customer->buyer_phone_normalized);
            $phone = (string) $customer->buyer_phone_normalized;
            $name = $latest?->buyer_name ?? 'Campus buyer';

            return [
                'name' => $name,
                'phone' => $latest?->buyer_phone ?? $phone,
                'email' => $latest?->buyer_email,
                'whatsAppUrl' => 'https://wa.me/' . $phone . '?text=' . rawurlencode("Hi {$name}, this is your Campus Store shop following up on your order."),
                'ordersCount' => (int) $customer->orders_count,
                'paidTotal' => (float) $customer->paid_total,
                'lastOrderAt' => $customer->last_order_at,
            ];
        }));

        $allCustomers = $store->orders()
            ->whereNotNull('buyer_phone_normalized')
            ->where('buyer_phone_normalized', '<>', '')
            ->select('buyer_phone_normalized')
            ->selectRaw('COUNT(*) as orders_count')
            ->groupBy('buyer_phone_normalized');
        $repeatCustomers = DB::query()
            ->fromSub($allCustomers, 'customer_groups')
            ->where('orders_count', '>', 1)
            ->count();

        return Inertia::render('Dashboard/Customers', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'customers' => $customers,
                'repeatCustomers' => $repeatCustomers,
                'search' => $search,
            ],
        ));
    }
}

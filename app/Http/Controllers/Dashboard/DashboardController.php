<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $stores = $request->user()->stores()->withCount(['products', 'orders'])->get();

        if ($stores->isEmpty()) {
            return response()->json([
                'stores' => [],
                'active_store' => null,
                'products' => [],
                'recent_orders' => [],
            ]);
        }

        $selectedSlug = $request->query('store');
        /** @var Store $activeStore */
        $activeStore = $selectedSlug
            ? ($stores->firstWhere('slug', $selectedSlug) ?? $stores->first())
            : $stores->first();

        $products = $activeStore->products()->latest()->get();
        $recentOrders = $activeStore->orders()->with('items')->latest()->take(10)->get();

        return response()->json([
            'stores' => $stores,
            'active_store' => $activeStore,
            'products' => $products,
            'recent_orders' => $recentOrders,
        ]);
    }
}

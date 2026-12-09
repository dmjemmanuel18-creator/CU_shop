<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $stores = $request->user()->stores()->withCount(['products', 'orders'])->get();

        if ($request->expectsJson()) {
            if ($stores->isEmpty()) {
                return response()->json([
                    'stores' => [],
                    'active_store' => null,
                    'products' => [],
                    'recent_orders' => [],
                ]);
            }

            $selectedSlug = $request->query('store');
            $activeStore = $selectedSlug
                ? ($stores->firstWhere('slug', $selectedSlug) ?? $stores->first())
                : $stores->first();

            return response()->json([
                'stores' => $stores,
                'active_store' => $activeStore,
                'products' => $activeStore->products()->latest()->get(),
                'recent_orders' => $activeStore->orders()->with('items')->latest()->take(10)->get(),
            ]);
        }

        $activeStores = $stores->where('status', 'active')->where('is_active', true)->values();
        if ($activeStores->isEmpty()) {
            $hasDraft = $stores->contains(fn (Store $store) => $store->status === 'draft');
            if ($request->user()->role === 'vendor' && ($hasDraft || $request->session()->get('shop_setup_available') === true)) {
                return redirect()->route('stores.create');
            }

            return redirect()->route('explore');
        }

        $selectedSlug = $request->query('store');
        /** @var Store $activeStore */
        $activeStore = $selectedSlug
            ? ($activeStores->firstWhere('slug', $selectedSlug) ?? $activeStores->first())
            : $activeStores->first();
        $products = $activeStore->products()->latest()->get();
        return Inertia::render('Dashboard/Index', [
            'stores' => $activeStores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
            ])->values(),
            'activeStore' => [
                'id' => (int) $activeStore->id,
                'name' => $activeStore->name,
                'slug' => $activeStore->slug,
                'tagline' => $activeStore->tagline,
                'subcategories' => $activeStore->subcategories ?? [],
            ],
            'products' => $products->map(fn ($product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'subcategory' => $product->subcategory,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'active' => (bool) $product->is_active,
            ])->values(),
            'recentOrdersCount' => (int) $activeStore->orders_count,
        ]);
    }
}

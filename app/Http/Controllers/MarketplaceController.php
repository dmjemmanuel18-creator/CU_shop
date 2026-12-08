<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));

        $storesQuery = Store::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->latest();

        if ($category !== '') {
            $storesQuery->where('category', $category);
        }

        if ($search !== '') {
            $storesQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('bio', 'like', "%{$search}%")
                    ->orWhereHas('products', function ($productQuery) use ($search) {
                        $productQuery->where('is_active', true)
                            ->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $stores = $storesQuery->get();

        $matchingProducts = collect();
        if ($search !== '') {
            $matchingProducts = Product::query()
                ->with('store')
                ->where('is_active', true)
                ->whereHas('store', fn ($query) => $query->active())
                ->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                })
                ->latest()
                ->take(12)
                ->get();
        }

        return response()->json([
            'stores' => $stores,
            'matching_products' => $matchingProducts,
            'categories' => Store::CATEGORIES,
        ]);
    }
}

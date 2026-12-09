<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MarketplaceController extends Controller
{
    public function index(Request $request)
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

        $data = [
            'stores' => $stores,
            'matching_products' => $matchingProducts,
            'categories' => Store::CATEGORIES,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        $catalogProducts = Product::query()
            ->with('store')
            ->where('is_active', true)
            ->whereHas('store', function ($query) use ($category) {
                $query->active();

                if ($category !== '') {
                    $query->where('category', $category);
                }
            })
            ->when($search !== '', fn ($query) => $query->where(function ($productQuery) use ($search) {
                $productQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->latest()
            ->take(24)
            ->get();

        return Inertia::render('Marketplace/Explore', [
            'stores' => $stores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'bio' => $store->bio,
                'category' => $store->category,
                'verified' => $store->isVerified(),
                'productsCount' => (int) $store->products_count,
                'coverImageUrl' => $store->cover_image_url,
                'logoUrl' => $store->logo_url,
            ])->values(),
            'products' => $catalogProducts->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'store' => [
                    'name' => $product->store->name,
                    'slug' => $product->store->slug,
                    'category' => $product->store->category,
                    'verified' => $product->store->isVerified(),
                ],
            ])->values(),
            'categories' => Store::CATEGORIES,
            'search' => $search,
            'selectedCategory' => $category,
        ]);
    }

    public function products(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));

        $categoryImages = Product::query()
            ->with('store')
            ->where('is_active', true)
            ->whereNotNull('image_path')
            ->whereHas('store', fn ($query) => $query->active())
            ->latest()
            ->take(120)
            ->get()
            ->unique(fn (Product $product) => $product->store->category)
            ->mapWithKeys(fn (Product $product) => [$product->store->category => $product->imageUrl()])
            ->filter()
            ->all();

        $products = Product::query()
            ->with('store')
            ->where('is_active', true)
            ->whereHas('store', function ($query) use ($category) {
                $query->active();

                if ($category !== '') {
                    $query->where('category', $category);
                }
            })
            ->when($search !== '', fn ($query) => $query->where(function ($productQuery) use ($search) {
                $productQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->latest()
            ->take(48)
            ->get();

        $productPreviews = $products->map(fn (Product $product) => [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'imageUrl' => $product->imageUrl(),
            'store' => [
                'name' => $product->store->name,
                'slug' => $product->store->slug,
                'category' => $product->store->category,
                'verified' => $product->store->isVerified(),
            ],
        ])->values();

        if ($request->expectsJson()) {
            return response()->json([
                'products' => $productPreviews,
                'categories' => Store::CATEGORIES,
                'categoryImages' => $categoryImages,
                'search' => $search,
                'selectedCategory' => $category,
            ]);
        }

        return Inertia::render('Marketplace/Stores', [
            'products' => $productPreviews,
            'categories' => Store::CATEGORIES,
            'categoryImages' => $categoryImages,
            'search' => $search,
            'selectedCategory' => $category,
        ]);
    }

    public function shops(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));

        $stores = Store::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($search !== '', fn ($query) => $query->where(function ($storeQuery) use ($search) {
                $storeQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('bio', 'like', "%{$search}%");
            }))
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->latest()
            ->get();

        $storePreviews = $stores->map(fn (Store $store) => [
            'id' => (int) $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'bio' => $store->bio,
            'category' => $store->category,
            'verified' => $store->isVerified(),
            'productsCount' => (int) $store->products_count,
            'coverImageUrl' => $store->cover_image_url,
            'logoUrl' => $store->logo_url,
        ])->values();

        if ($request->expectsJson()) {
            return response()->json([
                'shops' => $storePreviews,
                'categories' => Store::CATEGORIES,
                'search' => $search,
                'selectedCategory' => $category,
            ]);
        }

        return Inertia::render('Marketplace/Shops', [
            'shops' => $storePreviews,
            'categories' => Store::CATEGORIES,
            'search' => $search,
            'selectedCategory' => $category,
        ]);
    }
}

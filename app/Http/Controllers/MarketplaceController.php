<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use App\Models\CategoryArtwork;
use App\Support\CatalogSearch;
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
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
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
        if ($search !== '' && $stores->isEmpty()) {
            $stores = $this->findSimilarStores($search, $category);
        }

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
                ->orderByRaw("(SELECT billing_tier FROM stores WHERE stores.id = products.store_id) = 'paid' DESC")
                ->latest()
                ->take(12)
                ->get();

            if ($matchingProducts->isEmpty()) {
                $matchingProducts = $this->findSimilarProducts($search, '', 12);
            }
        }

        $categoryImages = $this->categoryImages();

        $data = [
            'stores' => $stores,
            'matching_products' => $matchingProducts,
            'categories' => Store::CATEGORIES,
            'categoryImages' => $categoryImages,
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
            ->orderByRaw("(SELECT billing_tier FROM stores WHERE stores.id = products.store_id) = 'paid' DESC")
            ->latest()
            ->take(24)
            ->get();

        if ($search !== '' && $catalogProducts->isEmpty()) {
            $catalogProducts = $this->findSimilarProducts($search, $category, 24);
        }

        return Inertia::render('Marketplace/Explore', [
            'stores' => $stores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'bio' => $store->bio,
                'category' => $store->category,
                'verified' => $store->isVerified(),
                'billingTier' => $store->billing_tier,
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
                'promoTag' => $product->promo_tag,
                'store' => [
                    'name' => $product->store->name,
                    'slug' => $product->store->slug,
                    'category' => $product->store->category,
                    'verified' => $product->store->isVerified(),
                    'billingTier' => $product->store->billing_tier,
                ],
            ])->values(),
            'categories' => Store::CATEGORIES,
            'categoryImages' => $categoryImages,
            'search' => $search,
            'selectedCategory' => $category,
        ]);
    }

    public function products(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));

        $categoryImages = $this->categoryImages();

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
            ->orderByRaw("(SELECT billing_tier FROM stores WHERE stores.id = products.store_id) = 'paid' DESC")
            ->latest()
            ->take(48)
            ->get();

        if ($search !== '' && $products->isEmpty()) {
            $products = $this->findSimilarProducts($search, $category, 48);
        }

        $productPreviews = $products->map(fn (Product $product) => [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'promoTag' => $product->promo_tag,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'imageUrl' => $product->imageUrl(),
            'store' => [
                'name' => $product->store->name,
                'slug' => $product->store->slug,
                'category' => $product->store->category,
                'verified' => $product->store->isVerified(),
                'billingTier' => $product->store->billing_tier,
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
        $categoryImages = $this->categoryImages();

        $stores = Store::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($search !== '', fn ($query) => $query->where(function ($storeQuery) use ($search) {
                $storeQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('bio', 'like', "%{$search}%");
            }))
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->orderByRaw("(SELECT billing_tier FROM stores WHERE stores.id = products.store_id) = 'paid' DESC")
            ->latest()
            ->get();

        if ($search !== '' && $stores->isEmpty()) {
            $stores = $this->findSimilarStores($search, $category);
        }

        $storePreviews = $stores->map(fn (Store $store) => [
            'id' => (int) $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'bio' => $store->bio,
            'category' => $store->category,
            'verified' => $store->isVerified(),
            'billingTier' => $store->billing_tier,
            'productsCount' => (int) $store->products_count,
            'coverImageUrl' => $store->cover_image_url,
            'logoUrl' => $store->logo_url,
        ])->values();

        if ($request->expectsJson()) {
            return response()->json([
                'shops' => $storePreviews,
                'categories' => Store::CATEGORIES,
                'categoryImages' => $categoryImages,
                'search' => $search,
                'selectedCategory' => $category,
            ]);
        }

        return Inertia::render('Marketplace/Shops', [
            'shops' => $storePreviews,
            'categories' => Store::CATEGORIES,
            'categoryImages' => $categoryImages,
            'search' => $search,
            'selectedCategory' => $category,
        ]);
    }

    private function categoryImages(): array
    {
        return CategoryArtwork::query()
            ->pluck('image_path', 'category')
            ->map(fn (string $imagePath) => asset($imagePath))
            ->all();
    }

    private function findSimilarProducts(string $search, string $category, int $limit)
    {
        return Product::query()
            ->with('store')
            ->where('is_active', true)
            ->whereHas('store', function ($query) use ($category) {
                $query->active();

                if ($category !== '') {
                    $query->where('category', $category);
                }
            })
            ->latest()
            ->get()
            ->map(function (Product $product) use ($search) {
                $score = CatalogSearch::score($search, [
                    $product->name,
                    $product->description,
                    $product->subcategory,
                    $product->store->name,
                    $product->store->category,
                ]);

                return $score === null ? null : [
                    'product' => $product,
                    'score' => $score,
                    'pro' => $product->store->billing_tier === 'paid' ? 1 : 0,
                ];
            })
            ->filter()
            ->sort(fn (array $left, array $right) => ($right['score'] <=> $left['score']) ?: ($right['pro'] <=> $left['pro']))
            ->take($limit)
            ->map(fn (array $match) => $match['product'])
            ->values();
    }

    private function findSimilarStores(string $search, string $category)
    {
        return Store::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->with(['products' => fn ($query) => $query
                ->where('is_active', true)
                ->select(['id', 'store_id', 'name', 'description'])])
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->latest()
            ->get()
            ->map(function (Store $store) use ($search) {
                $productFields = $store->products->flatMap(fn (Product $product) => [
                    $product->name,
                    $product->description,
                ])->all();
                $score = CatalogSearch::score($search, [
                    $store->name,
                    $store->bio,
                    $store->category,
                    implode(' ', $store->subcategories ?? []),
                    ...$productFields,
                ]);

                return $score === null ? null : [
                    'store' => $store,
                    'score' => $score,
                    'pro' => $store->billing_tier === 'paid' ? 1 : 0,
                ];
            })
            ->filter()
            ->sort(fn (array $left, array $right) => ($right['score'] <=> $left['score']) ?: ($right['pro'] <=> $left['pro']))
            ->map(fn (array $match) => $match['store'])
            ->values();
    }
}

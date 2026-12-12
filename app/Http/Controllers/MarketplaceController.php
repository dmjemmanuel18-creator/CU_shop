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
        $hall = trim((string) $request->query('hall', ''));
        $businessType = trim((string) $request->query('business_type', ''));
        $sort = trim((string) $request->query('sort', 'featured'));
        $inStock = $request->boolean('in_stock');
        $minPrice = is_numeric($request->query('min_price')) ? (float) $request->query('min_price') : null;
        $maxPrice = is_numeric($request->query('max_price')) ? (float) $request->query('max_price') : null;
        $minRating = is_numeric($request->query('min_rating')) ? (float) $request->query('min_rating') : null;

        $storesQuery = Store::query()
            ->active()
            ->withCount([
                'products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden'),
                'reviews as reviews_count' => fn ($query) => $query->published(),
            ])
            ->withAvg(['reviews as rating_avg' => fn ($query) => $query->published()], 'rating')
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($hall !== '', fn ($q) => $q->where('campus_zone', $hall))
            ->when($businessType !== '', fn ($q) => $q->where('business_type', $businessType))
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->latest();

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
        if ($minRating !== null && $minRating > 0) {
            $stores = $stores->filter(fn (Store $s) => (float) ($s->rating_avg ?? 0) >= $minRating)->values();
        }
        if ($search !== '' && $stores->isEmpty()) {
            $stores = $this->findSimilarStores($search, $category);
        }

        $productQuery = Product::query()
            ->with(['store' => fn ($q) => $q->withAvg(['reviews as rating_avg' => fn ($r) => $r->published()], 'rating')])
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->whereHas('store', function ($query) use ($category, $hall, $businessType) {
                $query->active()
                    ->when($category !== '', fn ($q) => $q->where('category', $category))
                    ->when($hall !== '', fn ($q) => $q->where('campus_zone', $hall))
                    ->when($businessType !== '', fn ($q) => $q->where('business_type', $businessType));
            })
            ->when($search !== '', fn ($query) => $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->when($inStock, fn ($q) => $q->where('stock', '>', 0))
            ->when($minPrice !== null, fn ($q) => $q->where('price', '>=', $minPrice))
            ->when($maxPrice !== null, fn ($q) => $q->where('price', '<=', $maxPrice));

        match ($sort) {
            'price_asc' => $productQuery->orderBy('price'),
            'price_desc' => $productQuery->orderByDesc('price'),
            'newest' => $productQuery->latest(),
            default => $productQuery->orderByRaw("(SELECT billing_tier FROM stores WHERE stores.id = products.store_id) = 'paid' DESC")->latest(),
        };

        $catalogProducts = $productQuery->take(24)->get();
        if ($search !== '' && $catalogProducts->isEmpty()) {
            $catalogProducts = $this->findSimilarProducts($search, $category, 24);
        }

        $categoryImages = $this->categoryImages();

        $data = [
            'stores' => $stores,
            'matching_products' => $search !== '' ? $catalogProducts->take(12)->values() : collect(),
            'categories' => Store::CATEGORIES,
            'categoryImages' => $categoryImages,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return Inertia::render('Marketplace/Explore', [
            'stores' => $stores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'bio' => $store->bio,
                'category' => $store->category,
                'campusZone' => $store->campus_zone,
                'ratingAvg' => round((float) ($store->rating_avg ?? 0), 1),
                'reviewsCount' => (int) ($store->reviews_count ?? 0),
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
                'isService' => (bool) $product->is_service,
                'store' => [
                    'name' => $product->store->name,
                    'slug' => $product->store->slug,
                    'category' => $product->store->category,
                    'verified' => $product->store->isVerified(),
                    'billingTier' => $product->store->billing_tier,
                ],
            ])->values(),
            'categories' => Store::CATEGORIES,
            'campusZones' => Store::CAMPUS_ZONES,
            'categoryImages' => $categoryImages,
            'search' => $search,
            'selectedCategory' => $category,
            'filters' => [
                'q' => $search,
                'category' => $category,
                'hall' => $hall,
                'min_price' => $minPrice !== null ? (string) $minPrice : '',
                'max_price' => $maxPrice !== null ? (string) $maxPrice : '',
                'min_rating' => $minRating !== null ? (string) $minRating : '',
                'in_stock' => $inStock,
                'business_type' => $businessType,
                'sort' => $sort,
            ],
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'Explore Campus Store — Covenant University',
            'description' => 'Browse student-run shops and products across every hall at Covenant University.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('explore'),
        ]);
    }

    public function products(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $hall = trim((string) $request->query('hall', ''));
        $businessType = trim((string) $request->query('business_type', ''));
        $sort = trim((string) $request->query('sort', 'featured'));
        $inStock = $request->boolean('in_stock');
        $minPrice = is_numeric($request->query('min_price')) ? (float) $request->query('min_price') : null;
        $maxPrice = is_numeric($request->query('max_price')) ? (float) $request->query('max_price') : null;

        $categoryImages = $this->categoryImages();

        $query = Product::query()
            ->with('store')
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->whereHas('store', function ($query) use ($category, $hall, $businessType) {
                $query->active()
                    ->when($category !== '', fn ($q) => $q->where('category', $category))
                    ->when($hall !== '', fn ($q) => $q->where('campus_zone', $hall))
                    ->when($businessType !== '', fn ($q) => $q->where('business_type', $businessType));
            })
            ->when($search !== '', fn ($query) => $query->where(function ($productQuery) use ($search) {
                $productQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->when($inStock, fn ($q) => $q->where('stock', '>', 0))
            ->when($minPrice !== null, fn ($q) => $q->where('price', '>=', $minPrice))
            ->when($maxPrice !== null, fn ($q) => $q->where('price', '<=', $maxPrice));

        match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'newest' => $query->latest(),
            default => $query->orderByRaw("(SELECT billing_tier FROM stores WHERE stores.id = products.store_id) = 'paid' DESC")->latest(),
        };

        $paginated = $query->paginate(24)->withQueryString();
        $products = $paginated->getCollection();
        $pagination = [
            'currentPage' => $paginated->currentPage(),
            'lastPage' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'links' => $paginated->linkCollection()->map(fn ($link) => [
                'url' => $link['url'],
                'label' => $link['label'],
                'active' => $link['active'],
            ])->values(),
        ];

        if ($search !== '' && $products->isEmpty() && $paginated->currentPage() === 1) {
            $products = $this->findSimilarProducts($search, $category, 24);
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
            'isService' => (bool) $product->is_service,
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
                'pagination' => $pagination,
                'categories' => Store::CATEGORIES,
                'categoryImages' => $categoryImages,
                'search' => $search,
                'selectedCategory' => $category,
            ]);
        }

        return Inertia::render('Marketplace/Stores', [
            'products' => $productPreviews,
            'pagination' => $pagination,
            'categories' => Store::CATEGORIES,
            'campusZones' => Store::CAMPUS_ZONES,
            'categoryImages' => $categoryImages,
            'search' => $search,
            'selectedCategory' => $category,
            'filters' => [
                'q' => $search,
                'category' => $category,
                'hall' => $hall,
                'min_price' => $minPrice !== null ? (string) $minPrice : '',
                'max_price' => $maxPrice !== null ? (string) $maxPrice : '',
                'in_stock' => $inStock,
                'business_type' => $businessType,
                'sort' => $sort,
            ],
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'All Products — Campus Store',
            'description' => 'Shop student-made goods, snacks, gadgets, books, and campus services on Campus Store.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('stores.list'),
        ]);
    }

    public function shops(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $hall = trim((string) $request->query('hall', ''));
        $businessType = trim((string) $request->query('business_type', ''));
        $sort = trim((string) $request->query('sort', 'featured'));
        $minRating = is_numeric($request->query('min_rating')) ? (float) $request->query('min_rating') : null;
        $categoryImages = $this->categoryImages();

        $query = Store::query()
            ->active()
            ->withCount([
                'products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden'),
                'reviews as reviews_count' => fn ($query) => $query->published(),
            ])
            ->withAvg(['reviews as rating_avg' => fn ($query) => $query->published()], 'rating')
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($hall !== '', fn ($query) => $query->where('campus_zone', $hall))
            ->when($businessType !== '', fn ($query) => $query->where('business_type', $businessType))
            ->when($search !== '', fn ($query) => $query->where(function ($storeQuery) use ($search) {
                $storeQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('bio', 'like', "%{$search}%");
            }));

        if ($minRating !== null && $minRating > 0) {
            $query->whereRaw(
                '(SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE reviews.store_id = stores.id AND reviews.is_hidden = 0) >= ?',
                [$minRating],
            );
        }

        match ($sort) {
            'top_rated' => $query->orderByDesc('rating_avg')->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END"),
            'newest' => $query->latest(),
            default => $query->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
                ->latest(),
        };

        $paginated = $query->paginate(18)->withQueryString();
        $stores = $paginated->getCollection();
        $pagination = [
            'currentPage' => $paginated->currentPage(),
            'lastPage' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'links' => $paginated->linkCollection()->map(fn ($link) => [
                'url' => $link['url'],
                'label' => $link['label'],
                'active' => $link['active'],
            ])->values(),
        ];

        if ($search !== '' && $stores->isEmpty() && $paginated->currentPage() === 1) {
            $stores = $this->findSimilarStores($search, $category);
        }

        $storePreviews = $stores->map(fn (Store $store) => [
            'id' => (int) $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'bio' => $store->bio,
            'category' => $store->category,
            'campusZone' => $store->campus_zone,
            'ratingAvg' => round((float) ($store->rating_avg ?? 0), 1),
            'reviewsCount' => (int) ($store->reviews_count ?? 0),
            'verified' => $store->isVerified(),
            'billingTier' => $store->billing_tier,
            'productsCount' => (int) $store->products_count,
            'coverImageUrl' => $store->cover_image_url,
            'logoUrl' => $store->logo_url,
        ])->values();

        if ($request->expectsJson()) {
            return response()->json([
                'shops' => $storePreviews,
                'pagination' => $pagination,
                'categories' => Store::CATEGORIES,
                'categoryImages' => $categoryImages,
                'search' => $search,
                'selectedCategory' => $category,
            ]);
        }

        return Inertia::render('Marketplace/Shops', [
            'shops' => $storePreviews,
            'pagination' => $pagination,
            'categories' => Store::CATEGORIES,
            'campusZones' => Store::CAMPUS_ZONES,
            'categoryImages' => $categoryImages,
            'search' => $search,
            'selectedCategory' => $category,
            'filters' => [
                'q' => $search,
                'category' => $category,
                'hall' => $hall,
                'min_rating' => $minRating !== null ? (string) $minRating : '',
                'business_type' => $businessType,
                'sort' => $sort,
            ],
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'All Shops — Campus Store',
            'description' => 'Discover student-owned storefronts across Covenant University halls.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('shops.list'),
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
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden')])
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

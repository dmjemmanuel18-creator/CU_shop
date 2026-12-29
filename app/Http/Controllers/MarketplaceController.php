<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use App\Models\CategoryArtwork;
use App\Support\CatalogSearch;
use App\Support\StoreHours;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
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
        $openNow = $request->boolean('open_now');
        $minPrice = is_numeric($request->query('min_price')) ? (float) $request->query('min_price') : null;
        $maxPrice = is_numeric($request->query('max_price')) ? (float) $request->query('max_price') : null;
        $minRating = is_numeric($request->query('min_rating')) ? (float) $request->query('min_rating') : null;

        $user = $request->user();
        $excludedStoreIds = $user ? $user->ownedOrManagedStoreIds() : [];
        $excludedUserId = $user?->id;

        $storesQuery = Store::query()
            ->active()
            ->when($excludedStoreIds !== [], fn ($q) => $q->whereNotIn('stores.id', $excludedStoreIds))
            ->withCount([
                'products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden'),
                'reviews as reviews_count' => fn ($query) => $query->published(),
            ])
            ->withAvg(['reviews as rating_avg' => fn ($query) => $query->published()], 'rating')
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($hall !== '', fn ($q) => $q->where('campus_zone', $hall))
            ->when($businessType !== '', fn ($q) => $q->where('business_type', $businessType))
            ->when($minRating !== null && $minRating > 0, fn ($q) => $q->whereRaw(
                '(SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE reviews.store_id = stores.id AND reviews.is_hidden = 0) >= ?',
                [$minRating],
            ))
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
        if ($openNow) {
            $stores = $stores->filter(fn (Store $store) => StoreHours::status($store->operating_hours)['isOpenNow'])->values();
        }
        if ($search !== '' && $stores->isEmpty() && ! $openNow) {
            $stores = $this->findSimilarStores($search, $category, $excludedStoreIds);
        }

        $productQuery = $this->activeCatalogProductsQuery(
            search: $search,
            category: $category,
            hall: $hall,
            businessType: $businessType,
            sort: $sort,
            inStock: $inStock,
            minPrice: $minPrice,
            maxPrice: $maxPrice,
            excludedUserId: $excludedUserId,
            excludedStoreIds: $excludedStoreIds,
        );

        $catalogProducts = $productQuery->take(24)->get();
        if ($search !== '' && $catalogProducts->isEmpty()) {
            $catalogProducts = $this->findSimilarProducts($search, $category, 24, $excludedUserId, $excludedStoreIds);
        }

        $trendingProducts = $this->activeCatalogProductsQuery(
            search: '',
            category: '',
            hall: '',
            businessType: '',
            sort: 'featured',
            inStock: false,
            minPrice: null,
            maxPrice: null,
            excludedUserId: $excludedUserId,
            excludedStoreIds: $excludedStoreIds,
        )
            ->reorder()
            ->orderByRaw('(COALESCE(products.views_count, 0) + (SELECT COUNT(*) FROM order_items WHERE order_items.product_id = products.id) * 5) DESC')
            ->latest('products.created_at')
            ->take(8)
            ->get();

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
            'stores' => $stores->map(fn (Store $store) => $this->formatStorePreview($store))->values(),
            'products' => $catalogProducts->map(fn (Product $product) => $this->formatProductPreview($product))->values(),
            'trendingProducts' => $trendingProducts->map(fn (Product $product) => $this->formatProductPreview($product))->values(),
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
                'open_now' => $openNow,
                'business_type' => $businessType,
                'sort' => $sort,
            ],
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'Explore Campus Store - Covenant University',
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
        $openNow = $request->boolean('open_now');
        $minPrice = is_numeric($request->query('min_price')) ? (float) $request->query('min_price') : null;
        $maxPrice = is_numeric($request->query('max_price')) ? (float) $request->query('max_price') : null;

        $user = $request->user();
        $excludedStoreIds = $user ? $user->ownedOrManagedStoreIds() : [];
        $excludedUserId = $user?->id;

        $categoryImages = $this->categoryImages();

        $query = $this->activeCatalogProductsQuery(
            search: $search,
            category: $category,
            hall: $hall,
            businessType: $businessType,
            sort: $sort,
            inStock: $inStock,
            minPrice: $minPrice,
            maxPrice: $maxPrice,
            excludedUserId: $excludedUserId,
            excludedStoreIds: $excludedStoreIds,
        );

        $paginated = $query->paginate(24)->withQueryString();
        $products = $paginated->getCollection();
        $pagination = $this->formatPagination($paginated);

        if ($search !== '' && $products->isEmpty() && $paginated->currentPage() === 1) {
            $products = $this->findSimilarProducts($search, $category, 24, $excludedUserId, $excludedStoreIds);
        }

        $productPreviews = $products->map(fn (Product $product) => $this->formatProductPreview($product))->values();
        $carouselProducts = $this->buildCarouselProducts(
            category: $category,
            excludedUserId: $excludedUserId,
            excludedStoreIds: $excludedStoreIds,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'products' => $productPreviews,
                'carouselProducts' => $carouselProducts,
                'pagination' => $pagination,
                'categories' => Store::CATEGORIES,
                'categoryImages' => $categoryImages,
                'search' => $search,
                'selectedCategory' => $category,
            ]);
        }

        return Inertia::render('Marketplace/Stores', [
            'products' => $productPreviews,
            'carouselProducts' => $carouselProducts,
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
                'open_now' => $openNow,
                'business_type' => $businessType,
                'sort' => $sort,
            ],
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'All Products - Campus Store',
            'description' => 'Shop student-made goods, snacks, gadgets, books, and campus services on Campus Store.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('stores.list'),
        ]);
    }

    /**
     * Pick up to 5 dynamic carousel products from available marketplace products,
     * prioritizing active discounts (highest % off first) and active promo tags.
     * Returns an empty list if no products are available.
     *
     * @param  array<int, int>  $excludedStoreIds
     * @return array<int, array<string, mixed>>
     */
    private function buildCarouselProducts(
        string $category,
        ?int $excludedUserId,
        array $excludedStoreIds,
    ): array {
        $candidates = $this->activeCatalogProductsQuery(
            search: '',
            category: $category,
            hall: '',
            businessType: '',
            sort: 'featured',
            inStock: false,
            minPrice: null,
            maxPrice: null,
            excludedUserId: $excludedUserId,
            excludedStoreIds: $excludedStoreIds,
        )
            ->reorder()
            ->orderByRaw("CASE WHEN products.promo_price IS NOT NULL AND products.promo_price > 0 AND products.promo_price < products.price THEN 0 WHEN products.promo_tag IS NOT NULL AND products.promo_tag != '' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE WHEN stores.billing_tier = 'paid' AND stores.locked_at IS NULL THEN 0 ELSE 1 END")
            ->latest('products.created_at')
            ->limit(60)
            ->get();

        if ($candidates->isEmpty()) {
            return [];
        }

        return $candidates
            ->map(function (Product $product): array {
                $basePrice = (float) $product->price;
                $effectivePrice = $product->effectivePrice();
                $hasDiscount = $basePrice > 0 && $effectivePrice < $basePrice;
                $discountPercent = $hasDiscount
                    ? max(1, min(99, (int) round((1 - ($effectivePrice / $basePrice)) * 100)))
                    : 0;
                $promoTag = $product->activePromoTag();
                $hasPromo = $hasDiscount || $promoTag !== null;
                $isPro = $product->store !== null
                    ? $product->store->billing_tier === 'paid'
                    : (bool) $product->seller?->hasActiveDirectPlusPlan();

                return [
                    'product' => $product,
                    'hasDiscount' => $hasDiscount,
                    'discountPercent' => $discountPercent,
                    'savingsAmount' => $hasDiscount ? round($basePrice - $effectivePrice, 2) : 0.0,
                    'hasPromo' => $hasPromo,
                    'inStock' => (int) $product->stock > 0,
                    'isPro' => $isPro,
                ];
            })
            ->sort(function (array $a, array $b): int {
                return [
                    $b['hasDiscount'] ? 1 : 0,
                    $b['discountPercent'],
                    $b['hasPromo'] ? 1 : 0,
                    $b['inStock'] ? 1 : 0,
                    $b['isPro'] ? 1 : 0,
                    (int) $b['product']->id,
                ] <=> [
                    $a['hasDiscount'] ? 1 : 0,
                    $a['discountPercent'],
                    $a['hasPromo'] ? 1 : 0,
                    $a['inStock'] ? 1 : 0,
                    $a['isPro'] ? 1 : 0,
                    (int) $a['product']->id,
                ];
            })
            ->take(5)
            ->map(function (array $entry): array {
                /** @var Product $product */
                $product = $entry['product'];
                $formatted = $this->formatProductPreview($product);
                $resolvedCategory = in_array($product->category, Store::CATEGORIES, true)
                    ? $product->category
                    : ($product->store?->category ?: ($product->category ?: 'Campus Finds'));

                return array_merge($formatted, [
                    'category' => $resolvedCategory,
                    'hasDiscount' => $entry['hasDiscount'],
                    'discountPercent' => $entry['discountPercent'],
                    'savingsAmount' => $entry['savingsAmount'],
                ]);
            })
            ->values()
            ->all();
    }

    public function shops(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $hall = trim((string) $request->query('hall', ''));
        $businessType = trim((string) $request->query('business_type', ''));
        $sort = trim((string) $request->query('sort', 'featured'));
        $openNow = $request->boolean('open_now');
        $minRating = is_numeric($request->query('min_rating')) ? (float) $request->query('min_rating') : null;
        $categoryImages = $this->categoryImages();

        $user = $request->user();
        $excludedStoreIds = $user ? $user->ownedOrManagedStoreIds() : [];

        $query = Store::query()
            ->active()
            ->when($excludedStoreIds !== [], fn ($q) => $q->whereNotIn('stores.id', $excludedStoreIds))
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

        if ($openNow) {
            $openStoreIds = Store::query()
                ->active()
                ->whereNotNull('operating_hours')
                ->get(['id', 'operating_hours'])
                ->filter(fn (Store $store) => StoreHours::status($store->operating_hours)['isOpenNow'])
                ->pluck('id')
                ->all();

            $query->whereIn('stores.id', $openStoreIds === [] ? [0] : $openStoreIds);
        }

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
        $pagination = $this->formatPagination($paginated);

        if ($search !== '' && $stores->isEmpty() && $paginated->currentPage() === 1 && ! $openNow) {
            $stores = $this->findSimilarStores($search, $category, $excludedStoreIds);
        }

        $storePreviews = $stores->map(fn (Store $store) => $this->formatStorePreview($store))->values();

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
                'open_now' => $openNow,
                'business_type' => $businessType,
                'sort' => $sort,
            ],
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'All Shops - Campus Store',
            'description' => 'Discover student-owned storefronts across Covenant University halls.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('shops.list'),
        ]);
    }

    private function activeCatalogProductsQuery(
        string $search,
        string $category,
        string $hall,
        string $businessType,
        string $sort,
        bool $inStock,
        ?float $minPrice,
        ?float $maxPrice,
        ?int $excludedUserId = null,
        array $excludedStoreIds = [],
    ) {
        $query = Product::query()
            ->select('products.*')
            ->leftJoin('stores', 'stores.id', '=', 'products.store_id')
            ->leftJoin('users as store_owners', 'store_owners.id', '=', 'stores.user_id')
            ->leftJoin('users as direct_sellers', 'direct_sellers.id', '=', 'products.user_id')
            ->with(['store.user', 'user'])
            ->where('products.is_active', true)
            ->where('products.moderation_status', '!=', 'hidden')
            ->when($excludedUserId !== null, function ($q) use ($excludedUserId, $excludedStoreIds) {
                $q->where(function ($sub) use ($excludedUserId) {
                    $sub->whereNull('products.user_id')
                        ->orWhere('products.user_id', '!=', $excludedUserId);
                });
                if ($excludedStoreIds !== []) {
                    $q->where(function ($sub) use ($excludedStoreIds) {
                        $sub->whereNull('products.store_id')
                            ->orWhereNotIn('products.store_id', $excludedStoreIds);
                    });
                }
            })
            ->where(function ($query) {
                $query->where(function ($storeProduct) {
                    $storeProduct->whereNotNull('products.store_id')
                        ->where('stores.is_active', true)
                        ->where('stores.status', 'active')
                        ->where('stores.is_demo', false)
                        ->whereNull('stores.locked_at')
                        ->whereNull('stores.suspended_at')
                        ->where('store_owners.is_suspended', false);
                })->orWhere(function ($standaloneProduct) {
                    $standaloneProduct->whereNull('products.store_id')
                        ->whereNotNull('products.user_id')
                        ->where('direct_sellers.is_suspended', false);
                })->orWhere(function ($lockedStoreProduct) {
                    $lockedStoreProduct->whereNotNull('products.store_id')
                        ->where('stores.is_demo', false)
                        ->whereNull('stores.suspended_at')
                        ->where(fn ($s) => $s->whereNotNull('stores.locked_at')->orWhere('stores.status', 'draft'))
                        ->where('store_owners.is_suspended', false);
                });
            })
            ->when($category !== '', function ($q) use ($category) {
                $q->where(function ($catQuery) use ($category) {
                    $catQuery->where('stores.category', $category)
                        ->orWhere(fn ($sq) => $sq->whereNull('products.store_id')->where('products.category', $category));
                });
            })
            ->when($hall !== '', function ($q) use ($hall) {
                $q->where(function ($hallQuery) use ($hall) {
                    $hallQuery->where('stores.campus_zone', $hall)
                        ->orWhere(fn ($sq) => $sq->whereNull('products.store_id')->where('direct_sellers.campus_zone', $hall));
                });
            })
            ->when($businessType !== '', fn ($q) => $q->where('stores.business_type', $businessType))
            ->when($search !== '', fn ($q) => $q->where(function ($productQuery) use ($search) {
                $productQuery->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.description', 'like', "%{$search}%");
            }))
            ->when($inStock, fn ($q) => $q->where('products.stock', '>', 0))
            ->when($minPrice !== null, fn ($q) => $q->where('products.price', '>=', $minPrice))
            ->when($maxPrice !== null, fn ($q) => $q->where('products.price', '<=', $maxPrice));

        return match ($sort) {
            'price_asc' => $query->orderBy('products.price'),
            'price_desc' => $query->orderByDesc('products.price'),
            'newest' => $query->latest('products.created_at'),
            default => $query->orderByRaw("CASE WHEN stores.billing_tier = 'paid' AND stores.locked_at IS NULL THEN 0 ELSE 1 END")
                ->latest('products.created_at'),
        };
    }

    /** @return array<string, mixed> */
    private function formatStorePreview(Store $store): array
    {
        $hours = StoreHours::status($store->operating_hours);

        return [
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
            'landingCardImageUrl' => $store->landing_card_image_url,
            'bannerStyle' => $store->banner_style ?? 'emerald',
            'accentColor' => $store->accent_color,
            'logoUrl' => $store->logo_url,
            'isOpenNow' => $hours['isOpenNow'],
            'hoursStatusLabel' => $hours['statusLabel'],
        ];
    }

    /** @return array<string, mixed> */
    private function formatProductPreview(Product $product): array
    {
        $isStandalone = $product->isSoldAsStandalone();
        $seller = $isStandalone ? $product->resolveSeller() : null;

        $effectivePrice = $isStandalone ? (float) $product->price : $product->effectivePrice();
        $originalPrice = (! $isStandalone && $effectivePrice < (float) $product->price) ? (float) $product->price : null;

        return [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'promoTag' => $isStandalone ? null : $product->activePromoTag(),
            'promoEndsAt' => (! $isStandalone && $product->isPromoActive()) ? $product->promo_ends_at?->toIso8601String() : null,
            'price' => $effectivePrice,
            'originalPrice' => $originalPrice,
            'stock' => (int) $product->stock,
            'imageUrl' => $product->imageUrl(),
            'isService' => (bool) $product->is_service,
            'isPreorder' => (bool) $product->is_preorder,
            'preorderDate' => $product->preorder_date?->toDateString(),
            'store' => $isStandalone ? [
                'name' => $seller?->name ?? 'Direct seller',
                'slug' => 'seller-' . ($seller?->id ?? $product->user_id),
                'sellerProfileSlug' => ($seller && ($seller->hasActiveDirectPlusPlan() || $seller->isAdmin())) ? $seller->ensureSellerSlug() : null,
                'category' => $product->category ?: ($product->store?->category ?? Store::CATEGORIES[0]),
                'verified' => (bool) $seller?->isDirectVerified(),
                'billingTier' => 'basic',
                'isStandalone' => true,
            ] : [
                'name' => $product->store->name,
                'slug' => $product->store->slug,
                'category' => $product->store->category,
                'verified' => $product->store->isVerified(),
                'billingTier' => $product->store->billing_tier,
                'isStandalone' => false,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function formatPagination(LengthAwarePaginator $paginated): array
    {
        return [
            'currentPage' => $paginated->currentPage(),
            'lastPage' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'links' => $paginated->linkCollection()->map(fn ($link) => [
                'url' => $link['url'],
                'label' => $link['label'],
                'active' => $link['active'],
            ])->values(),
        ];
    }

    private function categoryImages(): array
    {
        return CategoryArtwork::query()
            ->pluck('image_path', 'category')
            ->map(fn (string $imagePath) => asset($imagePath))
            ->all();
    }

    private function findSimilarProducts(
        string $search,
        string $category,
        int $limit,
        ?int $excludedUserId = null,
        array $excludedStoreIds = [],
    ) {
        return Product::query()
            ->with(['store.user', 'user'])
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->when($excludedUserId !== null, function ($q) use ($excludedUserId, $excludedStoreIds) {
                $q->where(function ($sub) use ($excludedUserId) {
                    $sub->whereNull('user_id')
                        ->orWhere('user_id', '!=', $excludedUserId);
                });
                if ($excludedStoreIds !== []) {
                    $q->where(function ($sub) use ($excludedStoreIds) {
                        $sub->whereNull('store_id')
                            ->orWhereNotIn('store_id', $excludedStoreIds);
                    });
                }
            })
            ->where(function ($query) use ($category) {
                $query->whereHas('store', function ($storeQuery) use ($category) {
                    $storeQuery->active();

                    if ($category !== '') {
                        $storeQuery->where('category', $category);
                    }
                })->orWhere(function ($standaloneQuery) use ($category) {
                    $standaloneQuery->whereNull('store_id')
                        ->whereNotNull('user_id')
                        ->whereHas('user', fn ($u) => $u->where('is_suspended', false));

                    if ($category !== '') {
                        $standaloneQuery->where('category', $category);
                    }
                })->orWhereHas('store', function ($lockedStoreQuery) use ($category) {
                    $lockedStoreQuery->where('is_demo', false)
                        ->whereNull('suspended_at')
                        ->where(fn ($s) => $s->whereNotNull('locked_at')->orWhere('status', 'draft'))
                        ->whereHas('user', fn ($u) => $u->where('is_suspended', false));

                    if ($category !== '') {
                        $lockedStoreQuery->where('category', $category);
                    }
                });
            })
            ->latest()
            ->get()
            ->map(function (Product $product) use ($search) {
                $sellerName = $product->store?->name ?? $product->user?->name ?? 'Direct seller';
                $catName = $product->store?->category ?? $product->category ?? '';
                $score = CatalogSearch::score($search, [
                    $product->name,
                    $product->description,
                    $product->subcategory,
                    $sellerName,
                    $catName,
                ]);

                return $score === null ? null : [
                    'product' => $product,
                    'score' => $score,
                    'pro' => (! $product->isSoldAsStandalone() && $product->store?->billing_tier === 'paid') ? 1 : 0,
                ];
            })
            ->filter()
            ->sort(fn (array $left, array $right) => ($right['score'] <=> $left['score']) ?: ($right['pro'] <=> $left['pro']))
            ->take($limit)
            ->map(fn (array $match) => $match['product'])
            ->values();
    }

    private function findSimilarStores(string $search, string $category, array $excludedStoreIds = [])
    {
        return Store::query()
            ->active()
            ->when($excludedStoreIds !== [], fn ($q) => $q->whereNotIn('stores.id', $excludedStoreIds))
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

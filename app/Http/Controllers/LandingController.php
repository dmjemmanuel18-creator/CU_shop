<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LandingController extends Controller
{
    public function index(Request $request, PaystackService $paystack)
    {
        $user = $request->user();
        $excludedStoreIds = $user ? $user->ownedOrManagedStoreIds() : [];
        $excludedUserId = $user?->id;

        $featuredStores = Store::query()
            ->active()
            ->when($excludedStoreIds !== [], fn ($q) => $q->whereNotIn('stores.id', $excludedStoreIds))
            ->with(['products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden')->inRandomOrder()])
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden')])
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->inRandomOrder()
            ->take(5)
            ->get();

        $featuredProducts = Product::query()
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
            ->orderByRaw("CASE WHEN stores.billing_tier = 'paid' AND stores.locked_at IS NULL THEN 0 ELSE 1 END")
            ->inRandomOrder()
            ->take(4)
            ->get();

        $trendingProducts = Product::query()
            ->select('products.*')
            ->leftJoin('stores', 'stores.id', '=', 'products.store_id')
            ->leftJoin('users as store_owners', 'store_owners.id', '=', 'stores.user_id')
            ->leftJoin('users as direct_sellers', 'direct_sellers.id', '=', 'products.user_id')
            ->with(['store.user', 'user'])
            ->withCount('orderItems')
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
            ->orderByRaw('(COALESCE(products.views_count, 0) + (SELECT COUNT(*) FROM order_items WHERE order_items.product_id = products.id) * 5) DESC')
            ->latest('products.created_at')
            ->take(8)
            ->get();

        $data = [
            'app' => config('app.name'),
            'featured_stores' => $featuredStores,
            'featured_products' => $featuredProducts,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        $formatProduct = function (Product $product) use ($paystack, $request) {
            $isStandalone = $product->isSoldAsStandalone();
            $seller = $product->resolveSeller();
            $target = $isStandalone ? $seller : $product->store;

            $effectivePrice = $isStandalone ? (float) $product->price : $product->effectivePrice();
            $originalPrice = (! $isStandalone && $effectivePrice < (float) $product->price) ? (float) $product->price : null;

            return [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'price' => $effectivePrice,
                'originalPrice' => $originalPrice,
                'buyerPrice' => $target ? $paystack->customerTotal($effectivePrice, $target, $request->user()) : $effectivePrice,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'promoTag' => $isStandalone ? null : $product->activePromoTag(),
                'promoEndsAt' => (! $isStandalone && $product->isPromoActive()) ? $product->promo_ends_at?->toIso8601String() : null,
                'isPreorder' => (bool) $product->is_preorder,
                'preorderDate' => $product->preorder_date?->toDateString(),
                'store' => $isStandalone ? [
                    'name' => ($seller?->name ?? 'Direct seller') . ($product->store !== null ? ' · Direct seller' : ''),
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
        };

        return Inertia::render('Landing', [
            'featuredStores' => $featuredStores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'bio' => $store->bio,
                'category' => $store->category,
                'verified' => $store->isVerified(),
                'billingTier' => $store->billing_tier,
                'productsCount' => (int) $store->products_count,
                'coverImageUrl' => $store->cover_image_url,
                'landingCardImageUrl' => $store->landing_card_image_url,
                'bannerStyle' => $store->banner_style ?? 'emerald',
                'accentColor' => $store->accent_color,
                'logoUrl' => $store->logo_url,
            ])->values(),
            'featuredProducts' => $featuredProducts->map($formatProduct)->values(),
            'trendingProducts' => $trendingProducts->map($formatProduct)->values(),
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'Campus Store - Covenant University Student Marketplace',
            'description' => 'Discover student-run storefronts, snacks, study essentials, tech, and campus services across Covenant University.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('home'),
        ]);
    }
}

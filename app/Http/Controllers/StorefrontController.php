<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\StorePage;
use App\Models\User;
use App\Services\CouponService;
use App\Services\NotificationDispatcher;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
use App\Support\ReceiptRenderer;
use App\Support\StoreHours;
use App\Support\StorefrontLayout;
use App\Support\StoreThemeCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StorefrontController extends Controller
{
    public function show(Request $request, Store $store, PaystackService $paystack)
    {
        return $this->renderStorefrontPage($request, $store, $paystack, null);
    }

    public function page(Request $request, Store $store, string $pageSlug, PaystackService $paystack)
    {
        return $this->renderStorefrontPage($request, $store, $paystack, $pageSlug);
    }

    private function renderStorefrontPage(Request $request, Store $store, PaystackService $paystack, ?string $pageSlug)
    {
        $isManager = $store->isManagedBy($request->user());
        $editorPreview = $request->boolean('shop_editor_preview') && $isManager;
        $previewDraft = ($editorPreview || $request->boolean('preview_draft')) && $isManager;
        abort_unless($this->isStoreAccessible($store, $previewDraft, $request->user()), 404);

        $hasEditorBenefit = app(PlanBenefitService::class)->hasStorefrontEditor($store);
        $useV2Builder = $hasEditorBenefit && ($previewDraft || (int) ($store->builder_version ?? 1) >= 2);

        /** @var StorePage|null $targetPage */
        $targetPage = null;
        if ($pageSlug !== null) {
            abort_unless($useV2Builder, 404);
            $targetPage = $store->pages()->where('slug', $pageSlug)->firstOrFail();
            if ($targetPage->is_home && ! $editorPreview && ! $previewDraft) {
                return redirect()->route('storefront.show', ['store' => $store->slug]);
            }
            if (! $previewDraft && ! $targetPage->is_published) {
                abort(404);
            }
        }

        $products = $store->products()
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->orderBy('id'), 'images'])
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->orderByDesc('stock')
            ->latest()
            ->get();

        $publishedReviews = Review::with(['user:id,name', 'product:id,name'])
            ->where('store_id', $store->id)
            ->published()
            ->latest()
            ->take(20)
            ->get();
        $ratingStats = Review::where('store_id', $store->id)
            ->published()
            ->selectRaw('COUNT(*) as review_count, COALESCE(AVG(rating), 0) as avg_rating')
            ->first();

        if ($useV2Builder && $targetPage === null) {
            $targetPage = $previewDraft
                ? StorefrontLayout::ensureHomePage($store)
                : $store->pages()->where('is_home', true)->first();
        }

        $pageUrl = ($targetPage && ! $targetPage->is_home)
            ? route('storefront.page', ['store' => $store->slug, 'pageSlug' => $targetPage->slug])
            : route('storefront.show', ['store' => $store->slug]);
        $defaultTitle = ($targetPage && ! $targetPage->is_home)
            ? $targetPage->title . ' - ' . $store->name . ' | Campus Store'
            : $store->name . ' - Campus Store';
        $defaultDescription = trim((string) $store->tagline) !== ''
            ? $store->tagline
            : (trim((string) $store->bio) !== ''
                ? $store->bio
                : 'Discover ' . $store->name . ' on Campus Store, the Campus Marketplace for Covenant University.');

        $seoTitle = ($targetPage && filled($targetPage->seo_title)) ? $targetPage->seo_title : $defaultTitle;
        $seoDescription = ($targetPage && filled($targetPage->seo_description)) ? $targetPage->seo_description : $defaultDescription;

        $rawOgImageUrl = $store->cover_image_url
            ?? $products->first()?->imageUrl()
            ?? $store->logo_url
            ?? asset('images/campus-store-logo.png');
        $ogImageUrl = Str::startsWith($rawOgImageUrl, '//')
            ? 'https:' . $rawOgImageUrl
            : (Str::startsWith($rawOgImageUrl, ['http://', 'https://'])
                ? $rawOgImageUrl
                : url('/' . ltrim($rawOgImageUrl, '/')));
        $socialMeta = [
            'type' => 'website',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'imageUrl' => $ogImageUrl,
            'url' => $pageUrl,
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'Store',
                'name' => $store->name,
                'url' => route('storefront.show', ['store' => $store->slug]),
                'image' => $ogImageUrl,
                'description' => $seoDescription,
                'aggregateRating' => ((int) ($ratingStats?->review_count ?? 0)) > 0 ? [
                    '@type' => 'AggregateRating',
                    'ratingValue' => round((float) $ratingStats->avg_rating, 1),
                    'reviewCount' => (int) $ratingStats->review_count,
                ] : null,
            ],
        ];

        $data = [
            'store' => $store,
            'products' => $products,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        $currentUser = $request->user();
        $hasReviewedStore = $currentUser
            ? Review::where('store_id', $store->id)
                ->whereNull('product_id')
                ->where('user_id', $currentUser->id)
                ->exists()
            : false;
        $canReviewStore = $currentUser !== null
            && $currentUser->hasVerifiedEmail()
            && ! $currentUser->is_suspended
            && ! $store->isManagedBy($currentUser)
            && ! $hasReviewedStore;

        $hoursStatus = StoreHours::status($store->operating_hours);
        $v2Tree = null;
        $activeThemeConfig = null;

        if ($useV2Builder) {
            if ($targetPage) {
                $rawTree = $previewDraft
                    ? ($targetPage->draft_tree ?? $targetPage->published_tree)
                    : ($targetPage->published_tree ?? $targetPage->draft_tree);
                $v2Tree = StorefrontLayout::hydrateV2Tree($rawTree);
            }

            $activeThemeConfig = StorefrontLayout::themeConfigForStore($store, $previewDraft);
        }

        $now = now();
        $activeCoupons = Coupon::query()
            ->where('store_id', $store->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
            ->orderByDesc('value')
            ->take(6)
            ->get()
            ->map(fn (Coupon $c) => [
                'code' => $c->code,
                'type' => $c->type,
                'value' => (float) $c->value,
                'minOrderAmount' => $c->min_order_amount !== null ? (float) $c->min_order_amount : null,
                'expiresAt' => $c->expires_at?->toIso8601String(),
            ])
            ->values();

        $usedFonts = StorefrontLayout::collectUsedFonts($store, $v2Tree, $activeThemeConfig);
        $googleFontsUrl = StoreThemeCatalog::googleFontsUrl($usedFonts);
        $resolvedHeadingFont = (string) ($activeThemeConfig['headingFont'] ?? $store->heading_font ?: 'Manrope');
        $resolvedBodyFont = (string) ($activeThemeConfig['bodyFont'] ?? $store->body_font ?: 'DM Sans');
        $activePageSlug = $targetPage?->slug ?? 'home';

        return Inertia::render('Storefront/Show', [
            'editorPreview' => $editorPreview,
            'previewDraft' => $previewDraft && ! $editorPreview,
            'builderVersion' => $v2Tree !== null ? 2 : 1,
            'v2Tree' => $v2Tree,
            'themeConfig' => $activeThemeConfig,
            'googleFontsUrl' => $googleFontsUrl,
            'currentPage' => [
                'slug' => $activePageSlug,
                'title' => $targetPage?->title ?? 'Home',
                'isHome' => $targetPage ? (bool) $targetPage->is_home : true,
            ],
            'activeCoupons' => $activeCoupons,
            'socialMeta' => $socialMeta,
            'storefrontChrome' => StorefrontLayout::footerFor($store, null, $activeThemeConfig, $previewDraft, $activePageSlug),
            'layout' => StorefrontLayout::forStore($store),
            'ratingSummary' => [
                'average' => round((float) ($ratingStats?->avg_rating ?? 0), 1),
                'count' => (int) ($ratingStats?->review_count ?? 0),
            ],
            'canReviewStore' => $canReviewStore,
            'hasReviewedStore' => $hasReviewedStore,
            'reviews' => $publishedReviews->map(fn (Review $review) => [
                'id' => (int) $review->id,
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'authorName' => $review->user?->name ?? 'Verified buyer',
                'productName' => $review->product?->name,
                'verifiedPurchase' => $review->order_id !== null,
                'sellerReply' => $review->seller_reply,
                'sellerRepliedAt' => $review->seller_replied_at?->toIso8601String(),
                'createdAt' => $review->created_at?->toIso8601String(),
            ])->values(),
            'store' => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'tagline' => $activeThemeConfig['tagline'] ?? $store->tagline,
                'bio' => $activeThemeConfig['bio'] ?? $store->bio,
                'category' => $store->category,
                'businessType' => $store->business_type,
                'subcategories' => $store->subcategories ?? [],
                'verified' => $store->isVerified(),
                'isOwnStore' => $store->isManagedBy($request->user()),
                'billingTier' => $store->billing_tier,
                'productsCount' => $products->count(),
                'whatsappNumber' => $store->whatsapp_number,
                'coverImageUrl' => ($activeThemeConfig['coverImageUrl'] ?? $store->cover_image_url) ?? $products->first()?->imageUrl(),
                'logoUrl' => $activeThemeConfig['logoUrl'] ?? $store->logo_url,
                'colorPreset' => $activeThemeConfig['colorPreset'] ?? $store->color_preset,
                'accentColor' => $activeThemeConfig['accentColor'] ?? $store->accent_color,
                'backgroundColor' => $activeThemeConfig['backgroundColor'] ?? $store->background_color,
                'surfaceColor' => $activeThemeConfig['surfaceColor'] ?? $store->surface_color,
                'textColor' => $activeThemeConfig['textColor'] ?? $store->text_color,
                'mutedTextColor' => $activeThemeConfig['mutedTextColor'] ?? $store->muted_text_color,
                'borderColor' => $activeThemeConfig['borderColor'] ?? $store->border_color,
                'headingFont' => $resolvedHeadingFont,
                'bodyFont' => $resolvedBodyFont,
                'headingFontStack' => StoreThemeCatalog::fontStackFor($resolvedHeadingFont, "'Manrope', sans-serif"),
                'bodyFontStack' => StoreThemeCatalog::fontStackFor($resolvedBodyFont, "'DM Sans', sans-serif"),
                'buttonRadius' => $activeThemeConfig['buttonRadius'] ?? 'pill',
                'cardStyle' => $activeThemeConfig['cardStyle'] ?? 'elevated',
                'containerWidth' => $activeThemeConfig['containerWidth'] ?? 'standard',
                'bannerStyle' => $activeThemeConfig['bannerStyle'] ?? $store->banner_style,
                'layoutStyle' => $activeThemeConfig['layoutStyle'] ?? $store->layout_style,
                'announcementBanner' => $activeThemeConfig['announcementBanner'] ?? $store->announcement_banner,
                'instagramHandle' => $store->instagram_handle,
                'telegramHandle' => $store->telegram_handle,
                'snapchatHandle' => $store->snapchat_handle,
                'tiktokHandle' => $store->tiktok_handle,
                'campusZone' => $store->campus_zone,
                'pickupLocation' => $store->pickup_location,
                'deliveryZones' => $store->delivery_zones ?? [],
                'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
                'offersPickup' => $store->offers_pickup,
                'offersDelivery' => $store->offers_delivery,
                'prepOrDeliveryTime' => $store->prep_or_delivery_time,
                'operatingHours' => $store->operating_hours ?? [],
                'isOpenNow' => $hoursStatus['isOpenNow'],
                'hoursStatusLabel' => $hoursStatus['statusLabel'],
                'acceptsWhatsappOrders' => $store->accepts_whatsapp_orders,
                'onlineCheckoutEnabled' => (bool) $store->accepts_online_payment,
                'onlineCheckoutAvailable' => $paystack->canCheckoutStore($store),
                'onlineCheckoutMessage' => $paystack->checkoutUnavailableReason($store),
                'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($store),
                'returnPolicy' => $store->return_policy,
                'orderInstructions' => $store->order_instructions,
            ],
            'products' => $products->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'specifications' => $product->specifications ?? [],
                'usefulInfo' => $product->useful_info,
                'subcategory' => $product->subcategory,
                'promoTag' => $product->activePromoTag(),
                'promoEndsAt' => $product->isPromoActive() ? $product->promo_ends_at?->toIso8601String() : null,
                'price' => $product->effectivePrice(),
                'originalPrice' => $product->effectivePrice() < (float) $product->price ? (float) $product->price : null,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'galleryUrls' => $product->galleryUrls(),
                'isService' => (bool) $product->is_service,
                'serviceDurationMinutes' => $product->service_duration_minutes,
                'requiresBookingSlot' => (bool) $product->requires_booking_slot,
                'isPreorder' => (bool) $product->is_preorder,
                'preorderDate' => $product->preorder_date?->toDateString(),
                'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                    'id' => (int) $variant->id,
                    'name' => $variant->name,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'price' => $variant->price !== null ? (float) $variant->price : null,
                    'stock' => (int) $variant->stock,
                ])->values(),
            ])->values(),
        ])->withViewData('socialMeta', $socialMeta);
    }

    public function product(Request $request, Store $store, string $productSlug, PaystackService $paystack)
    {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);

        $product = $store->products()
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->orderBy('id'), 'images'])
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->where('slug', $productSlug)
            ->firstOrFail();

        $product->recordView($request);

        $currentUser = $request->user();
        $excludedStoreIds = $currentUser ? $currentUser->ownedOrManagedStoreIds() : [];

        $moreLikeThis = Product::query()
            ->with('store')
            ->where('id', '!=', $product->id)
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->when($currentUser !== null, function ($q) use ($currentUser, $excludedStoreIds) {
                $q->where(function ($sub) use ($currentUser) {
                    $sub->whereNull('user_id')->orWhere('user_id', '!=', $currentUser->id);
                });
                if ($excludedStoreIds !== []) {
                    $q->where(function ($sub) use ($excludedStoreIds) {
                        $sub->whereNull('store_id')->orWhereNotIn('store_id', $excludedStoreIds);
                    });
                }
            })
            ->whereHas('store', fn ($query) => $query->active()->where('category', $store->category))
            ->when($product->subcategory, fn ($query) => $query->orderByRaw(
                'CASE WHEN subcategory = ? THEN 0 WHEN store_id = ? THEN 1 ELSE 2 END',
                [$product->subcategory, $store->id],
            ), fn ($query) => $query->orderByRaw('CASE WHEN store_id = ? THEN 0 ELSE 1 END', [$store->id]))
            ->latest()
            ->take(4)
            ->get();

        $imageUrl = $product->imageUrl()
            ?? $store->cover_image_url
            ?? $store->logo_url
            ?? asset('images/campus-store-logo.png');
        $absoluteImageUrl = Str::startsWith($imageUrl, '//')
            ? 'https:' . $imageUrl
            : (Str::startsWith($imageUrl, ['http://', 'https://'])
                ? $imageUrl
                : url('/' . ltrim($imageUrl, '/')));
        $productRatingStats = Review::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->published()
            ->selectRaw('COUNT(*) as review_count, COALESCE(AVG(rating), 0) as avg_rating')
            ->first();

        $socialMeta = [
            'type' => 'product',
            'title' => $product->name . ' - ' . $store->name . ' | Campus Store',
            'description' => trim((string) $product->description) !== ''
                ? $product->description
                : $product->name . ' is available from ' . $store->name . ' on Campus Store.',
            'imageUrl' => $absoluteImageUrl,
            'url' => route('storefront.products.show', ['store' => $store->slug, 'productSlug' => $product->slug]),
            'priceAmount' => number_format((float) $product->price, 2, '.', ''),
            'priceCurrency' => 'NGN',
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $product->name,
                'description' => $product->description ?: $product->name,
                'image' => $absoluteImageUrl,
                'aggregateRating' => ((int) ($productRatingStats?->review_count ?? 0)) > 0 ? [
                    '@type' => 'AggregateRating',
                    'ratingValue' => round((float) $productRatingStats->avg_rating, 1),
                    'reviewCount' => (int) $productRatingStats->review_count,
                ] : null,
                'additionalProperty' => collect($product->specifications ?? [])
                    ->map(fn (array $spec) => [
                        '@type' => 'PropertyValue',
                        'name' => $spec['label'] ?? '',
                        'value' => $spec['value'] ?? '',
                    ])->values()->all() ?: null,
                'offers' => [
                    '@type' => 'Offer',
                    'priceCurrency' => 'NGN',
                    'price' => number_format((float) $product->price, 2, '.', ''),
                    'availability' => $product->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                    'url' => route('storefront.products.show', ['store' => $store->slug, 'productSlug' => $product->slug]),
                ],
            ],
        ];

        $productPageTheme = (app(PlanBenefitService::class)->hasStorefrontEditor($store) && (int) ($store->builder_version ?? 1) >= 2)
            ? StorefrontLayout::themeConfigForStore($store, false)
            : null;

        $storeData = [
            'logoUrl' => $store->logo_url,
            'storefrontChrome' => StorefrontLayout::footerFor($store, null, $productPageTheme, false, null),
            'name' => $store->name,
            'slug' => $store->slug,
            'category' => $store->category,
            'verified' => $store->isVerified(),
            'isOwnStore' => $store->isManagedBy($request->user()),
            'billingTier' => $store->billing_tier,
            'accentColor' => $store->accent_color,
            'backgroundColor' => $store->background_color,
            'surfaceColor' => $store->surface_color,
            'textColor' => $store->text_color,
            'mutedTextColor' => $store->muted_text_color,
            'borderColor' => $store->border_color,
            'onlineCheckoutEnabled' => (bool) $store->accepts_online_payment,
            'onlineCheckoutAvailable' => $paystack->canCheckoutStore($store),
            'onlineCheckoutMessage' => $paystack->checkoutUnavailableReason($store),
            'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($store),
            'offersPickup' => $store->offers_pickup,
            'offersDelivery' => $store->offers_delivery,
            'pickupLocation' => $store->pickup_location,
            'deliveryZones' => $store->delivery_zones ?? [],
            'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
            'contacts' => collect($store->contactMethods())
                ->map(fn (array $contact, string $key) => [
                    'key' => $key,
                    'label' => $contact['label'],
                    'url' => $store->contactUrl($key, "Hi! I'm interested in {$product->name} from {$store->name} on Campus Store."),
                ])
                ->values(),
        ];
        $productData = [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'specifications' => $product->specifications ?? [],
            'usefulInfo' => $product->useful_info,
            'subcategory' => $product->subcategory,
            'promoTag' => $product->promo_tag,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'imageUrl' => $product->imageUrl(),
            'galleryUrls' => $product->galleryUrls(),
            'isService' => (bool) $product->is_service,
            'serviceDurationMinutes' => $product->service_duration_minutes,
            'requiresBookingSlot' => (bool) $product->requires_booking_slot,
            'isPreorder' => (bool) $product->is_preorder,
            'preorderDate' => $product->preorder_date?->toDateString(),
            'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                'id' => (int) $variant->id,
                'name' => $variant->name,
                'size' => $variant->size,
                'color' => $variant->color,
                'price' => $variant->price !== null ? (float) $variant->price : null,
                'stock' => (int) $variant->stock,
            ])->values(),
        ];
        $productReviews = Review::with('user:id,name')
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->published()
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (Review $review) => [
                'id' => (int) $review->id,
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'authorName' => $review->user?->name ?? 'Buyer',
                'verifiedPurchase' => $review->order_id !== null,
                'sellerReply' => $review->seller_reply,
                'createdAt' => $review->created_at?->toIso8601String(),
            ])->values();

        $currentUser = $request->user();
        $hasReviewedProduct = $currentUser
            ? Review::where('store_id', $store->id)
                ->where('product_id', $product->id)
                ->where('user_id', $currentUser->id)
                ->exists()
            : false;
        $canReviewProduct = $currentUser !== null
            && $currentUser->hasVerifiedEmail()
            && ! $currentUser->is_suspended
            && ! $store->isManagedBy($currentUser)
            && ! $hasReviewedProduct;
        $relatedProducts = $moreLikeThis->map(fn (Product $related) => [
            'id' => (int) $related->id,
            'name' => $related->name,
            'slug' => $related->slug,
            'description' => $related->description,
            'subcategory' => $related->subcategory,
            'price' => (float) $related->price,
            'stock' => (int) $related->stock,
            'imageUrl' => $related->imageUrl(),
            'promoTag' => $related->promo_tag,
            'isPreorder' => (bool) $related->is_preorder,
            'preorderDate' => $related->preorder_date?->toDateString(),
            'store' => [
                'name' => $related->store->name,
                'slug' => $related->store->slug,
                'category' => $related->store->category,
                'verified' => $related->store->isVerified(),
                'billingTier' => $related->store->billing_tier,
            ],
        ])->values();

        if ($request->expectsJson()) {
            return response()->json(['store' => $storeData, 'product' => $productData, 'moreLikeThis' => $relatedProducts]);
        }

        return Inertia::render('Storefront/Product', [
            'store' => $storeData,
            'product' => $productData,
            'reviews' => $productReviews,
            'ratingSummary' => [
                'average' => round((float) ($productRatingStats?->avg_rating ?? 0), 1),
                'count' => (int) ($productRatingStats?->review_count ?? 0),
            ],
            'canReviewProduct' => $canReviewProduct,
            'hasReviewedProduct' => $hasReviewedProduct,
            'moreLikeThis' => $relatedProducts,
        ])->withViewData('socialMeta', $socialMeta);
    }

    public function checkout(Request $request, Store $store, PaystackService $paystack)
    {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);

        $productPageTheme = (app(PlanBenefitService::class)->hasStorefrontEditor($store) && (int) ($store->builder_version ?? 1) >= 2)
            ? StorefrontLayout::themeConfigForStore($store, false)
            : null;

        $storeData = [
            'logoUrl' => $store->logo_url,
            'storefrontChrome' => StorefrontLayout::footerFor($store, null, $productPageTheme, false, null),
            'name' => $store->name,
            'slug' => $store->slug,
            'category' => $store->category,
            'verified' => $store->isVerified(),
            'isOwnStore' => $store->isManagedBy($request->user()),
            'billingTier' => $store->billing_tier,
            'accentColor' => $store->accent_color,
            'backgroundColor' => $store->background_color,
            'surfaceColor' => $store->surface_color,
            'textColor' => $store->text_color,
            'mutedTextColor' => $store->muted_text_color,
            'borderColor' => $store->border_color,
            'onlineCheckoutEnabled' => (bool) $store->accepts_online_payment,
            'onlineCheckoutAvailable' => $paystack->canCheckoutStore($store),
            'onlineCheckoutMessage' => $paystack->checkoutUnavailableReason($store),
            'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($store),
            'offersPickup' => $store->offers_pickup,
            'offersDelivery' => $store->offers_delivery,
            'pickupLocation' => $store->pickup_location,
            'deliveryZones' => $store->delivery_zones ?? [],
            'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
            'contacts' => collect($store->contactMethods())
                ->map(fn (array $contact, string $key) => [
                    'key' => $key,
                    'label' => $contact['label'],
                    'url' => $store->contactUrl($key, "Hi! I found {$store->name} on Campus Store and have a question about my order."),
                ])
                ->values(),
        ];

        if ($request->expectsJson()) {
            return response()->json(['store' => $storeData]);
        }

        return Inertia::render('Storefront/Checkout', [
            'store' => $storeData,
        ]);
    }

    public function placeOrder(Request $request, Store $store, PaystackService $paystack, NotificationDispatcher $notifications): JsonResponse
    {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);

        if ($store->isManagedBy($request->user())) {
            throw ValidationException::withMessages([
                'quantities' => 'You cannot purchase from your own shop.',
            ]);
        }

        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['required_if:payment_method,paystack', 'nullable', 'email', 'max:255'],
            'fulfillment_type' => ['required', Rule::in(['campus_pickup', 'hostel_delivery'])],
            'delivery_zone' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['required', Rule::in(['contact', 'paystack'])],
            'contact_method' => ['required_if:payment_method,contact', 'nullable', Rule::in(array_keys($store->contactMethods()))],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:99'],
            'variant_quantities' => ['nullable', 'array'],
            'variant_quantities.*' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        if ($validated['fulfillment_type'] === 'campus_pickup' && ! $store->offers_pickup) {
            throw ValidationException::withMessages(['fulfillment_type' => 'This shop does not currently offer campus pickup.']);
        }
        if ($validated['fulfillment_type'] === 'hostel_delivery' && ! $store->offers_delivery) {
            throw ValidationException::withMessages(['fulfillment_type' => 'This shop does not currently offer campus delivery.']);
        }

        $deliveryZone = null;
        $deliveryFee = 0.0;
        if ($validated['fulfillment_type'] === 'hostel_delivery') {
            $deliveryZone = collect($store->delivery_zones ?? [])
                ->firstWhere('name', $validated['delivery_zone'] ?? null);

            if (! $deliveryZone) {
                throw ValidationException::withMessages(['delivery_zone' => 'Choose one of this shop’s listed delivery areas.']);
            }

            $deliveryFee = (float) $deliveryZone['fee'];
        }

        if ($validated['payment_method'] === 'paystack' && ! $paystack->canCheckoutStore($store)) {
            throw ValidationException::withMessages(['payment_method' => 'Online checkout is not available for this shop. Choose contact checkout instead.']);
        }

        $contactMethods = $store->contactMethods();
        if ($validated['payment_method'] === 'contact' && ! isset($contactMethods[$validated['contact_method'] ?? ''])) {
            throw ValidationException::withMessages(['contact_method' => 'Choose a contact method currently offered by this shop.']);
        }

        $selectedProducts = collect($validated['quantities'] ?? [])
            ->map(fn ($qty) => (int) $qty)
            ->filter(fn (int $qty) => $qty > 0);
        $selectedVariants = collect($validated['variant_quantities'] ?? [])
            ->map(fn ($qty) => (int) $qty)
            ->filter(fn (int $qty) => $qty > 0);

        if ($selectedProducts->isEmpty() && $selectedVariants->isEmpty()) {
            throw ValidationException::withMessages([
                'quantities' => 'Please select at least one product quantity to place an order.',
            ]);
        }

        $isPaystackCheckout = $validated['payment_method'] === 'paystack';
        $couponService = app(CouponService::class);
        $lowStockAlerts = [];
        $order = DB::transaction(function () use ($request, $store, $validated, $selectedProducts, $selectedVariants, $deliveryZone, $deliveryFee, $isPaystackCheckout, $paystack, $couponService, &$lowStockAlerts): Order {
            $subtotal = 0;
            $preparedItems = [];

            if ($selectedProducts->isNotEmpty()) {
                $products = Product::where('store_id', $store->id)
                    ->where('is_active', true)
                    ->where('moderation_status', '!=', 'hidden')
                    ->whereIn('id', $selectedProducts->keys()->all())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $selectedProducts->count()) {
                    throw ValidationException::withMessages([
                        'quantities' => 'One or more selected products are no longer available.',
                    ]);
                }

                foreach ($selectedProducts as $productId => $qty) {
                    /** @var Product $product */
                    $product = $products[$productId];

                    if ($product->stock < $qty) {
                        throw ValidationException::withMessages([
                            'quantities' => "Not enough stock for {$product->name} (only {$product->stock} left).",
                        ]);
                    }

                    $product->decrement('stock', $qty);
                    $lowStockAlerts[] = [$product->fresh(), null];

                    $unitPrice = $product->effectivePrice();
                    $lineTotal = round($unitPrice * $qty, 2);
                    $subtotal += $lineTotal;

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'product_variant_id' => null,
                        'product_name' => $product->name,
                        'variant_name' => null,
                        'unit_price' => $unitPrice,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                    ];
                }
            }

            if ($selectedVariants->isNotEmpty()) {
                $variants = ProductVariant::with('product')
                    ->where('is_active', true)
                    ->whereIn('id', $selectedVariants->keys()->all())
                    ->whereHas('product', fn ($q) => $q->where('store_id', $store->id)->where('is_active', true)->where('moderation_status', '!=', 'hidden'))
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($variants->count() !== $selectedVariants->count()) {
                    throw ValidationException::withMessages([
                        'variant_quantities' => 'One or more selected product options are no longer available.',
                    ]);
                }

                foreach ($selectedVariants as $variantId => $qty) {
                    /** @var ProductVariant $variant */
                    $variant = $variants[$variantId];
                    $product = $variant->product;

                    if ($variant->stock < $qty) {
                        throw ValidationException::withMessages([
                            'variant_quantities' => "Not enough stock for {$product->name} ({$variant->name}) - only {$variant->stock} left.",
                        ]);
                    }

                    $variant->decrement('stock', $qty);
                    $product->syncStockFromVariants();
                    $lowStockAlerts[] = [$product->fresh(), $variant->fresh()];

                    $unitPrice = $variant->effectivePrice();
                    $lineTotal = round($unitPrice * $qty, 2);
                    $subtotal += $lineTotal;

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'product_variant_id' => $variant->id,
                        'product_name' => $product->name,
                        'variant_name' => $variant->name,
                        'unit_price' => $unitPrice,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                    ];
                }
            }

            $subtotal = round($subtotal, 2);

            if ($validated['fulfillment_type'] === 'hostel_delivery'
                && $store->free_delivery_threshold !== null
                && $subtotal >= (float) $store->free_delivery_threshold) {
                $deliveryFee = 0.0;
            }

            $appliedCoupon = null;
            $discountAmount = 0.0;
            if (filled($validated['coupon_code'] ?? null)) {
                $resolvedCoupon = $couponService->validateForStore($store, (string) $validated['coupon_code'], $subtotal, true);
                $appliedCoupon = $resolvedCoupon['coupon'];
                $discountAmount = $resolvedCoupon['discount'];
                $appliedCoupon->increment('used_count');
            }

            $total = max(0.0, round($subtotal - $discountAmount + $deliveryFee, 2));
            $isFreePaystack = $isPaystackCheckout && $total <= 0.0;
            $reference = ($isPaystackCheckout && ! $isFreePaystack) ? 'CS-PAY-' . strtoupper(Str::random(24)) : null;
            $order = Order::create([
                'store_id' => $store->id,
                'user_id' => $request->user()?->id,
                'order_number' => 'CS-' . strtoupper(Str::random(10)),
                'buyer_name' => $validated['buyer_name'],
                'buyer_phone' => $validated['buyer_phone'],
                'buyer_email' => $validated['buyer_email'] ?? $request->user()?->email,
                'status' => $isFreePaystack ? 'confirmed' : ($isPaystackCheckout ? 'awaiting_payment' : 'pending'),
                'payment_method' => $validated['payment_method'],
                'payment_status' => $isFreePaystack ? 'paid' : ($isPaystackCheckout ? 'pending' : 'contact_pending'),
                'payment_reference' => $reference,
                'checkout_expires_at' => ($isPaystackCheckout && ! $isFreePaystack)
                    ? now()->addMinutes(max(5, (int) config('paystack.checkout_expiry_minutes', 60)))
                    : null,
                'paid_at' => $isFreePaystack ? now() : null,
                'stock_reserved' => $isPaystackCheckout && ! $isFreePaystack,
                'fulfillment_type' => $validated['fulfillment_type'],
                'pickup_location' => $validated['fulfillment_type'] === 'campus_pickup' ? $store->pickup_location : null,
                'delivery_zone' => $deliveryZone['name'] ?? null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'coupon_code' => $appliedCoupon?->code,
                'discount_amount' => $discountAmount,
                'total' => $total,
                'payment_total' => $isPaystackCheckout
                    ? ($isFreePaystack ? 0.0 : $paystack->customerTotal($total, $store, $request->user()))
                    : null,
                'commission_rate' => $isPaystackCheckout
                    ? $paystack->checkoutCommissionPercentage($store)
                    : null,
                'seller_commission_waived' => false,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($preparedItems as $item) {
                OrderItem::create(array_merge($item, ['order_id' => $order->id]));
            }

            return $order->load(['items', 'store']);
        });

        foreach ($lowStockAlerts as [$lowProduct, $lowVariant]) {
            if ($lowProduct) {
                $notifications->notifyLowStock($lowProduct, $lowVariant);
            }
        }

        if ($isPaystackCheckout && $order->payment_status === 'paid') {
            $notifications->notifyOrderPlaced($order);
            $notifications->notifyPaymentConfirmed($order->fresh(['store.user', 'user']) ?? $order);

            return response()->json([
                'payment_method' => 'paystack',
                'order_number' => $order->order_number,
                'confirmation_url' => route('storefront.order-confirmation', [
                    'store' => $store->slug,
                    'order' => $order->order_number,
                ]),
            ], 201);
        }

        if ($isPaystackCheckout) {
            try {
                $payment = $paystack->initialize($order, $store, (string) $order->buyer_email);

                $notifications->notifyOrderPlaced($order);

                return response()->json([
                    'payment_method' => 'paystack',
                    'order_number' => $order->order_number,
                    'authorization_url' => $payment['authorization_url'] ?? null,
                    'payment_reference' => $order->payment_reference,
                    'paystack' => $payment,
                ], 201);
            } catch (Throwable $exception) {
                report($exception);
                DB::transaction(function () use ($order): void {
                    $locked = Order::with('items')->whereKey($order->id)->lockForUpdate()->first();
                    if (! $locked || ! $locked->stock_reserved) {
                        return;
                    }

                    foreach ($locked->items->sortBy('product_id') as $item) {
                        if ($item->product_variant_id) {
                            $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->first();
                            if ($variant) {
                                $variant->increment('stock', $item->quantity);
                                $variant->product?->syncStockFromVariants();
                                continue;
                            }
                        }

                        Product::query()->whereKey($item->product_id)->lockForUpdate()->first()?->increment('stock', $item->quantity);
                    }

                    if (filled($locked->coupon_code) && $locked->store_id !== null) {
                        Coupon::query()
                            ->where('store_id', $locked->store_id)
                            ->where('code', $locked->coupon_code)
                            ->where('used_count', '>', 0)
                            ->decrement('used_count');
                    }

                    $locked->update(['status' => 'payment_failed', 'payment_status' => 'failed', 'stock_reserved' => false]);
                });

                return response()->json(['message' => 'Paystack could not start this payment. Your stock has been released; please try again.'], 503);
            }
        }

        $notifications->notifyOrderPlaced($order);

        $contactMethod = $validated['contact_method'];
        $summary = $order->contactSummaryText();

        return response()->json([
            'payment_method' => 'contact',
            'order_number' => $order->order_number,
            'contact_method' => $contactMethod,
            'contact_label' => $contactMethods[$contactMethod]['label'],
            'contact_url' => $store->contactUrl($contactMethod, $contactMethod === 'whatsapp' ? $summary : null),
            'order_summary' => $summary,
        ], 201);
    }

    public function validateCoupon(Request $request, Store $store, CouponService $coupons): JsonResponse
    {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $resolved = $coupons->validateForStore($store, $validated['code'], (float) $validated['subtotal']);

        return response()->json([
            'code' => $resolved['coupon']->code,
            'type' => $resolved['coupon']->type,
            'value' => (float) $resolved['coupon']->value,
            'discount' => (float) $resolved['discount'],
        ]);
    }

    public function createBooking(
        Request $request,
        Store $store,
        Product $product,
        NotificationDispatcher $notifications,
    ): JsonResponse|\Illuminate\Http\RedirectResponse {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);
        abort_unless($product->store_id === $store->id && $product->is_active && $product->is_service, 404);

        if ($store->isManagedBy($request->user())) {
            throw ValidationException::withMessages([
                'scheduled_date' => 'You cannot book a service from your own shop.',
            ]);
        }

        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'scheduled_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', 'string', 'max:60'],
            'location_note' => ['nullable', 'string', 'max:200'],
            'custom_requirements' => ['nullable', 'string', 'max:1000'],
        ]);

        $booking = ServiceBooking::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $request->user()?->id,
            'buyer_name' => $validated['buyer_name'],
            'buyer_phone' => $validated['buyer_phone'],
            'buyer_email' => $validated['buyer_email'] ?? $request->user()?->email,
            'scheduled_date' => $validated['scheduled_date'],
            'time_slot' => $validated['time_slot'],
            'location_note' => $validated['location_note'] ?? null,
            'custom_requirements' => $validated['custom_requirements'] ?? null,
            'status' => 'requested',
        ]);

        $notifications->notifyBookingCreated($booking);

        if ($request->expectsJson()) {
            return response()->json(['booking' => $booking], 201);
        }

        return back()->with('status', "Booking request submitted for {$validated['scheduled_date']} ({$validated['time_slot']}).");
    }

    public function confirmation(Request $request, Store $store, string $orderNumber)
    {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);

        $order = Order::with('items')
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $vatAmount = $order->payment_total !== null
            ? max(0.0, round((float) $order->payment_total - (float) $order->total, 2))
            : 0.0;
        $amountPaid = round((float) ($order->payment_total ?? $order->total), 2);

        $data = [
            'store' => [
                'name' => $store->name,
                'slug' => $store->slug,
                'storefrontChrome' => StorefrontLayout::footerFor($store),
                'logoUrl' => $store->logo_url,
                'accentColor' => $store->accent_color,
                'backgroundColor' => $store->background_color,
                'surfaceColor' => $store->surface_color,
                'textColor' => $store->text_color,
                'mutedTextColor' => $store->muted_text_color,
                'borderColor' => $store->border_color,
                'contacts' => collect($store->contactMethods())
                    ->map(fn (array $contact, string $key) => [
                        'key' => $key,
                        'label' => $contact['label'],
                        'url' => $store->contactUrl($key, $order->contactSummaryText()),
                    ])
                    ->filter(fn (array $contact) => filled($contact['url']))
                    ->values(),
            ],
            'order' => [
                'orderNumber' => $order->order_number,
                'status' => $order->status,
                'paymentMethod' => $order->payment_method,
                'paymentStatus' => $order->payment_status,
                'paymentReference' => $order->payment_reference,
                'buyerName' => $order->buyer_name,
                'buyerPhone' => $order->buyer_phone,
                'buyerEmail' => $order->buyer_email,
                'subtotal' => (float) $order->subtotal,
                'couponCode' => $order->coupon_code,
                'discountAmount' => (float) $order->discount_amount,
                'total' => (float) $order->total,
                'vatAmount' => $vatAmount,
                'paymentFee' => (float) $order->payment_fee,
                'amountPaid' => $amountPaid,
                'deliveryFee' => (float) ($order->payment_delivery_fee ?? $order->delivery_fee),
                'fulfillmentType' => $order->fulfillment_type,
                'pickupLocation' => $order->pickup_location,
                'deliveryZone' => $order->delivery_zone,
                'paidAt' => $order->paid_at?->toIso8601String(),
                'createdAt' => $order->created_at?->toIso8601String(),
                'receiptUrl' => route('storefront.order-receipt', ['store' => $store->slug, 'order' => $order->order_number]),
                'items' => $order->items->map(fn (OrderItem $item) => [
                    'name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'lineTotal' => (float) $item->line_total,
                ])->values(),
            ],
        ];

        return $request->expectsJson()
            ? response()->json($data)
            : Inertia::render('Storefront/OrderConfirmation', $data);
    }

    public function receipt(Request $request, Store $store, string $orderNumber)
    {
        abort_unless($this->isStoreAccessible($store, false, $request->user()), 404);

        $order = Order::with('items')
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return ReceiptRenderer::renderHtml($order, $store->name);
    }

    private function isStoreAccessible(Store $store, bool $editorPreview = false, ?User $viewer = null): bool
    {
        if ($store->relationLoaded('user') ? $store->user?->is_suspended : $store->user()->where('is_suspended', true)->exists()) {
            return false;
        }

        if ($store->is_demo) {
            return $editorPreview || (bool) $viewer?->isAdmin();
        }

        return ($store->is_active && $store->status === 'active' && $store->locked_at === null && $store->suspended_at === null) || $editorPreview;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Services\CouponService;
use App\Services\NotificationDispatcher;
use App\Services\PaystackService;
use App\Support\StorefrontLayout;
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
        $editorPreview = $request->boolean('shop_editor_preview')
            && $request->user()?->id === $store->user_id;
        abort_unless($this->isStoreAccessible($store, $editorPreview), 404);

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
            'title' => $store->name . ' — Campus Store',
            'description' => trim((string) $store->tagline) !== ''
                ? $store->tagline
                : (trim((string) $store->bio) !== ''
                    ? $store->bio
                    : 'Discover ' . $store->name . ' on Campus Store, the Campus Marketplace for Covenant University.'),
            'imageUrl' => $ogImageUrl,
            'url' => route('storefront.show', ['store' => $store->slug]),
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'Store',
                'name' => $store->name,
                'url' => route('storefront.show', ['store' => $store->slug]),
                'image' => $ogImageUrl,
                'description' => $store->tagline ?: $store->bio,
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

        return Inertia::render('Storefront/Show', [
            'editorPreview' => $editorPreview,
            'socialMeta' => $socialMeta,
            'storefrontChrome' => StorefrontLayout::footerFor($store),
            'layout' => StorefrontLayout::forStore($store),
            'ratingSummary' => [
                'average' => round((float) ($ratingStats?->avg_rating ?? 0), 1),
                'count' => (int) ($ratingStats?->review_count ?? 0),
            ],
            'reviews' => $publishedReviews->map(fn (Review $review) => [
                'id' => (int) $review->id,
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'authorName' => $review->user?->name ?? 'Verified buyer',
                'productName' => $review->product?->name,
                'sellerReply' => $review->seller_reply,
                'sellerRepliedAt' => $review->seller_replied_at?->toIso8601String(),
                'createdAt' => $review->created_at?->toIso8601String(),
            ])->values(),
            'store' => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'tagline' => $store->tagline,
                'bio' => $store->bio,
                'category' => $store->category,
                'businessType' => $store->business_type,
                'subcategories' => $store->subcategories ?? [],
                'verified' => $store->isVerified(),
                'billingTier' => $store->billing_tier,
                'productsCount' => $products->count(),
                'whatsappNumber' => $store->whatsapp_number,
                'coverImageUrl' => $store->cover_image_url ?? $products->first()?->imageUrl(),
                'logoUrl' => $store->logo_url,
                'accentColor' => $store->accent_color,
                'backgroundColor' => $store->background_color,
                'surfaceColor' => $store->surface_color,
                'textColor' => $store->text_color,
                'mutedTextColor' => $store->muted_text_color,
                'borderColor' => $store->border_color,
                'bannerStyle' => $store->banner_style,
                'layoutStyle' => $store->layout_style,
                'announcementBanner' => $store->announcement_banner,
                'instagramHandle' => $store->instagram_handle,
                'telegramHandle' => $store->telegram_handle,
                'snapchatHandle' => $store->snapchat_handle,
                'campusZone' => $store->campus_zone,
                'pickupLocation' => $store->pickup_location,
                'deliveryZones' => $store->delivery_zones ?? [],
                'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
                'offersPickup' => $store->offers_pickup,
                'offersDelivery' => $store->offers_delivery,
                'prepOrDeliveryTime' => $store->prep_or_delivery_time,
                'operatingHours' => $store->operating_hours ?? [],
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
                'subcategory' => $product->subcategory,
                'promoTag' => $product->promo_tag,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'galleryUrls' => $product->galleryUrls(),
                'isService' => (bool) $product->is_service,
                'serviceDurationMinutes' => $product->service_duration_minutes,
                'requiresBookingSlot' => (bool) $product->requires_booking_slot,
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
        abort_unless($this->isStoreAccessible($store), 404);

        $product = $store->products()
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->orderBy('id'), 'images'])
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->where('slug', $productSlug)
            ->firstOrFail();

        $moreLikeThis = Product::query()
            ->with('store')
            ->where('id', '!=', $product->id)
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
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
        $socialMeta = [
            'type' => 'product',
            'title' => $product->name . ' — ' . $store->name . ' | Campus Store',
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
                'offers' => [
                    '@type' => 'Offer',
                    'priceCurrency' => 'NGN',
                    'price' => number_format((float) $product->price, 2, '.', ''),
                    'availability' => $product->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                    'url' => route('storefront.products.show', ['store' => $store->slug, 'productSlug' => $product->slug]),
                ],
            ],
        ];

        $storeData = [
            'logoUrl' => $store->logo_url,
            'storefrontChrome' => StorefrontLayout::footerFor($store),
            'name' => $store->name,
            'slug' => $store->slug,
            'category' => $store->category,
            'verified' => $store->isVerified(),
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
                ->map(fn (array $contact, string $key) => ['key' => $key, 'label' => $contact['label']])
                ->values(),
        ];
        $productData = [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'subcategory' => $product->subcategory,
            'promoTag' => $product->promo_tag,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'imageUrl' => $product->imageUrl(),
            'galleryUrls' => $product->galleryUrls(),
            'isService' => (bool) $product->is_service,
            'serviceDurationMinutes' => $product->service_duration_minutes,
            'requiresBookingSlot' => (bool) $product->requires_booking_slot,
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
            ->where(fn ($query) => $query->where('product_id', $product->id)->orWhereNull('product_id'))
            ->published()
            ->latest()
            ->take(10)
            ->get()
            ->map(fn (Review $review) => [
                'id' => (int) $review->id,
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'authorName' => $review->user?->name ?? 'Verified buyer',
                'sellerReply' => $review->seller_reply,
                'createdAt' => $review->created_at?->toIso8601String(),
            ])->values();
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
            'moreLikeThis' => $relatedProducts,
        ])->withViewData('socialMeta', $socialMeta);
    }

    public function checkout(Request $request, Store $store, PaystackService $paystack)
    {
        abort_unless($this->isStoreAccessible($store), 404);

        $storeData = [
            'logoUrl' => $store->logo_url,
            'storefrontChrome' => StorefrontLayout::footerFor($store),
            'name' => $store->name,
            'slug' => $store->slug,
            'category' => $store->category,
            'verified' => $store->isVerified(),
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
                ->map(fn (array $contact, string $key) => ['key' => $key, 'label' => $contact['label']])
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
        abort_unless($this->isStoreAccessible($store), 404);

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

                    $lineTotal = round((float) $product->price * $qty, 2);
                    $subtotal += $lineTotal;

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'product_variant_id' => null,
                        'product_name' => $product->name,
                        'variant_name' => null,
                        'unit_price' => $product->price,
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
                            'variant_quantities' => "Not enough stock for {$product->name} ({$variant->name}) — only {$variant->stock} left.",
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
            $reference = $isPaystackCheckout ? 'CS-PAY-' . strtoupper(Str::random(24)) : null;
            $order = Order::create([
                'store_id' => $store->id,
                'user_id' => $request->user()?->id,
                'order_number' => 'CS-' . strtoupper(Str::random(10)),
                'buyer_name' => $validated['buyer_name'],
                'buyer_phone' => $validated['buyer_phone'],
                'buyer_email' => $validated['buyer_email'] ?? $request->user()?->email,
                'status' => $isPaystackCheckout ? 'awaiting_payment' : 'pending',
                'payment_method' => $validated['payment_method'],
                'payment_status' => $isPaystackCheckout ? 'pending' : 'contact_pending',
                'payment_reference' => $reference,
                'checkout_expires_at' => $isPaystackCheckout
                    ? now()->addMinutes(max(5, (int) config('paystack.checkout_expiry_minutes', 60)))
                    : null,
                'stock_reserved' => $isPaystackCheckout,
                'fulfillment_type' => $validated['fulfillment_type'],
                'pickup_location' => $validated['fulfillment_type'] === 'campus_pickup' ? $store->pickup_location : null,
                'delivery_zone' => $deliveryZone['name'] ?? null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'coupon_code' => $appliedCoupon?->code,
                'discount_amount' => $discountAmount,
                'total' => $total,
                'payment_total' => $isPaystackCheckout ? $paystack->customerTotal($total, $store) : null,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($preparedItems as $item) {
                OrderItem::create(array_merge($item, ['order_id' => $order->id]));
            }

            return $order->load(['items', 'store']);
        });

        $notifications->notifyOrderPlaced($order);
        foreach ($lowStockAlerts as [$lowProduct, $lowVariant]) {
            if ($lowProduct) {
                $notifications->notifyLowStock($lowProduct, $lowVariant);
            }
        }

        if ($isPaystackCheckout) {
            try {
                $payment = $paystack->initialize($order, $store, (string) $order->buyer_email);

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

                    $locked->update(['status' => 'payment_failed', 'payment_status' => 'failed', 'stock_reserved' => false]);
                });

                return response()->json(['message' => 'Paystack could not start this payment. Your stock has been released; please try again.'], 503);
            }
        }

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
        abort_unless($this->isStoreAccessible($store), 404);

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
        abort_unless($this->isStoreAccessible($store), 404);
        abort_unless($product->store_id === $store->id && $product->is_active && $product->is_service, 404);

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
        abort_unless($store->is_active && $store->status === 'active', 404);

        $order = Order::with('items')
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $vatAmount = $order->payment_total !== null
            ? max(0.0, round((float) $order->payment_total - (float) $order->total, 2))
            : 0.0;
        $amountPaid = round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2);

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
        abort_unless($store->is_active && $store->status === 'active', 404);

        $order = Order::with('items')
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $vatAmount = $order->payment_total !== null
            ? max(0.0, round((float) $order->payment_total - (float) $order->total, 2))
            : 0.0;
        $deliveryFee = (float) ($order->payment_delivery_fee ?? $order->delivery_fee);
        $paymentFee = (float) $order->payment_fee;
        $amountPaid = round((float) ($order->payment_total ?? $order->total) + $paymentFee, 2);
        $date = ($order->paid_at ?? $order->created_at)?->timezone('Africa/Lagos')->format('M j, Y · g:i A') ?? '';
        $fulfillment = $order->fulfillment_type === 'hostel_delivery'
            ? 'Delivery · ' . ($order->delivery_zone ?: 'Campus')
            : 'Pickup · ' . ($order->pickup_location ?: 'Campus');

        $formatNaira = static fn (float $value): string => '₦' . number_format($value, 2);

        $itemRows = $order->items->map(fn (OrderItem $item) => sprintf(
            '<tr><td>%d &times; %s</td><td class="amt">%s</td></tr>',
            (int) $item->quantity,
            e($item->product_name),
            e($formatNaira((float) $item->line_total)),
        ))->implode('');

        $discountRow = (float) $order->discount_amount > 0
            ? '<tr><td>Discount' . ($order->coupon_code ? ' (' . e($order->coupon_code) . ')' : '') . '</td><td class="amt">−' . e($formatNaira((float) $order->discount_amount)) . '</td></tr>'
            : '';
        $deliveryRow = $deliveryFee > 0
            ? '<tr><td>Delivery fee</td><td class="amt">' . e($formatNaira($deliveryFee)) . '</td></tr>'
            : '';
        $vatRow = $vatAmount > 0
            ? '<tr><td>VAT</td><td class="amt">' . e($formatNaira($vatAmount)) . '</td></tr>'
            : '';
        $feeRow = $paymentFee > 0
            ? '<tr><td>Payment processing fee</td><td class="amt">' . e($formatNaira($paymentFee)) . '</td></tr>'
            : '';
        $referenceRow = filled($order->payment_reference)
            ? '<div class="meta-row"><span>Payment reference</span><strong>' . e($order->payment_reference) . '</strong></div>'
            : '';

        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Receipt ' . e($order->order_number) . ' — ' . e($store->name) . '</title>'
            . '<style>'
            . 'body{margin:0;padding:32px 16px;background:#f8fafc;color:#0f172a;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;}'
            . '.receipt{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;}'
            . '.kicker{font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#047857;}'
            . 'h1{margin:6px 0 4px;font-size:24px;letter-spacing:-.02em;}'
            . '.sub{margin:0 0 20px;color:#64748b;font-size:13px;}'
            . '.meta{display:grid;gap:8px;padding:14px 0;border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;margin-bottom:16px;font-size:13px;}'
            . '.meta-row{display:flex;justify-content:space-between;gap:12px;}'
            . '.meta-row span{color:#64748b;}'
            . 'table{width:100%;border-collapse:collapse;font-size:14px;}'
            . 'td{padding:8px 0;border-bottom:1px solid #f1f5f9;}'
            . 'td.amt{text-align:right;font-weight:600;white-space:nowrap;}'
            . 'tr.total td{padding-top:14px;border-bottom:0;border-top:2px solid #0f172a;font-size:16px;font-weight:800;}'
            . '.foot{margin-top:22px;font-size:12px;color:#64748b;text-align:center;}'
            . '@media print{body{background:#fff;padding:0;}.receipt{border:0;padding:0;}}'
            . '</style></head><body><main class="receipt">'
            . '<div class="kicker">Campus Store Receipt</div>'
            . '<h1>' . e($store->name) . '</h1>'
            . '<p class="sub">Order ' . e($order->order_number) . ($date !== '' ? ' · ' . e($date) : '') . '</p>'
            . '<div class="meta">'
            . '<div class="meta-row"><span>Customer</span><strong>' . e($order->buyer_name) . '</strong></div>'
            . '<div class="meta-row"><span>Phone</span><strong>' . e($order->buyer_phone) . '</strong></div>'
            . '<div class="meta-row"><span>Payment status</span><strong>' . e(ucfirst(str_replace('_', ' ', (string) $order->payment_status))) . '</strong></div>'
            . $referenceRow
            . '<div class="meta-row"><span>Fulfillment</span><strong>' . e($fulfillment) . '</strong></div>'
            . '</div>'
            . '<table><tbody>'
            . $itemRows
            . $discountRow
            . $deliveryRow
            . $vatRow
            . $feeRow
            . '<tr class="total"><td>Total paid</td><td class="amt">' . e($formatNaira($amountPaid)) . '</td></tr>'
            . '</tbody></table>'
            . '<p class="foot">Thank you for shopping on Campus Store · Covenant University</p>'
            . '</main></body></html>';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="receipt-' . $order->order_number . '.html"',
        ]);
    }

    private function isStoreAccessible(Store $store, bool $editorPreview = false): bool
    {
        if ($store->relationLoaded('user') ? $store->user?->is_suspended : $store->user()->where('is_suspended', true)->exists()) {
            return false;
        }

        return ($store->is_active && $store->status === 'active' && $store->suspended_at === null) || $editorPreview;
    }
}

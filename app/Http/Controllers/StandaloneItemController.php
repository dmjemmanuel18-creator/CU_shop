<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Services\PaystackService;
use App\Support\ReceiptRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

class StandaloneItemController extends Controller
{
    public function createBooking(
        Request $request,
        string $productSlug,
        NotificationDispatcher $notifications,
    ): JsonResponse|RedirectResponse {
        $product = $this->findActiveProduct($productSlug);
        $seller = $product->resolveSeller();
        abort_unless($seller !== null && $product->is_service, 404);

        if ($request->user() && (int) $seller->id === (int) $request->user()->id) {
            throw ValidationException::withMessages([
                'scheduled_date' => 'You cannot book your own service listing.',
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
            'store_id' => $product->store_id,
            'seller_user_id' => $seller->id,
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

    public function show(Request $request, string $productSlug, PaystackService $paystack): JsonResponse|InertiaResponse
    {
        $product = $this->findActiveProduct($productSlug);
        $seller = $product->resolveSeller();
        abort_unless($seller !== null, 404);

        $product->recordView($request);

        $currentUser = $request->user();
        $excludedStoreIds = $currentUser ? $currentUser->ownedOrManagedStoreIds() : [];

        $moreLikeThis = Product::query()
            ->with(['store.user', 'user'])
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
            ->availableAsStandalone()
            ->where(function ($q): void {
                $q->whereHas('user', fn ($u) => $u->where('is_suspended', false))
                    ->orWhereHas('store.user', fn ($u) => $u->where('is_suspended', false));
            })
            ->latest()
            ->take(4)
            ->get();

        $sellerData = $this->sellerStorePayload($seller, $paystack, $product);
        $productData = [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'specifications' => $product->specifications ?? [],
            'usefulInfo' => $product->useful_info,
            'subcategory' => $product->category ?: ($product->subcategory ?: ($product->store?->category ?? Store::CATEGORIES[0])),
            'promoTag' => null,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'imageUrl' => $product->imageUrl(),
            'galleryUrls' => $product->galleryUrls(),
            'isService' => (bool) $product->is_service,
            'serviceDurationMinutes' => $product->service_duration_minutes !== null ? (int) $product->service_duration_minutes : null,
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

        $ratingStats = Review::where('product_id', $product->id)
            ->published()
            ->selectRaw('COUNT(*) as review_count, COALESCE(AVG(rating), 0) as avg_rating')
            ->first();

        $currentUser = $request->user();
        $hasReviewedProduct = $currentUser
            ? Review::where('product_id', $product->id)
                ->where('user_id', $currentUser->id)
                ->exists()
            : false;
        $canReviewProduct = $currentUser !== null
            && $currentUser->hasVerifiedEmail()
            && ! $currentUser->is_suspended
            && $currentUser->id !== $seller->id
            && ! $hasReviewedProduct;

        $related = $moreLikeThis->map(function (Product $rel) {
            $relSeller = $rel->resolveSeller();
            $relCategory = $rel->category ?: ($rel->store?->category ?? Store::CATEGORIES[0]);

            return [
                'id' => (int) $rel->id,
                'name' => $rel->name,
                'slug' => $rel->slug,
                'description' => $rel->description,
                'subcategory' => $relCategory,
                'price' => (float) $rel->price,
                'stock' => (int) $rel->stock,
                'imageUrl' => $rel->imageUrl(),
                'promoTag' => null,
                'store' => [
                    'name' => $relSeller?->name ?? 'Direct seller',
                    'slug' => 'seller-' . ($relSeller?->id ?? $rel->user_id),
                    'category' => $relCategory,
                    'verified' => (bool) $relSeller?->isDirectVerified(),
                    'billingTier' => 'basic',
                    'isStandalone' => true,
                ],
            ];
        })->values();

        if ($request->expectsJson()) {
            return response()->json(['store' => $sellerData, 'product' => $productData]);
        }

        return Inertia::render('Storefront/Product', [
            'store' => $sellerData,
            'product' => $productData,
            'reviews' => $productReviews,
            'ratingSummary' => [
                'average' => round((float) ($ratingStats?->avg_rating ?? 0), 1),
                'count' => (int) ($ratingStats?->review_count ?? 0),
            ],
            'canReviewProduct' => $canReviewProduct,
            'hasReviewedProduct' => $hasReviewedProduct,
            'moreLikeThis' => $related,
        ]);
    }

    public function checkout(Request $request, string $productSlug, PaystackService $paystack): JsonResponse|InertiaResponse
    {
        $product = $this->findActiveProduct($productSlug);
        $seller = $product->resolveSeller();
        abort_unless($seller !== null, 404);
        $sellerData = $this->sellerStorePayload($seller, $paystack, $product);

        if ($request->expectsJson()) {
            return response()->json(['store' => $sellerData]);
        }

        return Inertia::render('Storefront/Checkout', [
            'store' => $sellerData,
        ]);
    }

    public function placeOrder(
        Request $request,
        string $productSlug,
        PaystackService $paystack,
        NotificationDispatcher $notifications,
    ): JsonResponse {
        $primaryProduct = $this->findActiveProduct($productSlug);
        $seller = $primaryProduct->resolveSeller();
        abort_unless($seller !== null, 404);

        if ($request->user() && (int) $seller->id === (int) $request->user()->id) {
            throw ValidationException::withMessages([
                'quantities' => 'You cannot purchase your own listing.',
            ]);
        }

        $contacts = $seller->contactMethods();
        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['required_if:payment_method,paystack', 'nullable', 'email', 'max:255'],
            'fulfillment_type' => ['required', Rule::in(['campus_pickup'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['required', Rule::in(['contact', 'paystack'])],
            'contact_method' => ['required_if:payment_method,contact', 'nullable', Rule::in(array_keys($contacts))],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:99'],
            'variant_quantities' => ['nullable', 'array'],
            'variant_quantities.*' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        if ($validated['payment_method'] === 'paystack' && ! $paystack->canCheckoutStandaloneSeller($seller)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online checkout is not available for this seller. Choose contact checkout instead.',
            ]);
        }

        $requestedQuantities = collect($validated['quantities'] ?? [])
            ->mapWithKeys(fn ($quantity, $productId) => [(int) $productId => (int) $quantity])
            ->filter(fn (int $quantity) => $quantity > 0);
        $requestedVariantQuantities = collect($validated['variant_quantities'] ?? [])
            ->mapWithKeys(fn ($quantity, $variantId) => [(int) $variantId => (int) $quantity])
            ->filter(fn (int $quantity) => $quantity > 0);

        if ($requestedQuantities->isEmpty() && $requestedVariantQuantities->isEmpty()) {
            throw ValidationException::withMessages([
                'quantities' => 'Select at least one item before placing an order.',
            ]);
        }

        $isPaystack = $validated['payment_method'] === 'paystack';
        $lowStockTargets = [];

        $order = DB::transaction(function () use (
            $request,
            $seller,
            $validated,
            $requestedQuantities,
            $requestedVariantQuantities,
            $paystack,
            $isPaystack,
            &$lowStockTargets,
        ): Order {
            $subtotal = 0.0;
            $preparedItems = [];

            if ($requestedQuantities->isNotEmpty()) {
                $products = Product::query()
                    ->availableAsStandaloneForSeller($seller->id)
                    ->where('is_active', true)
                    ->where('moderation_status', '!=', 'hidden')
                    ->whereIn('id', $requestedQuantities->keys())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $requestedQuantities->count()) {
                    throw ValidationException::withMessages([
                        'quantities' => 'One or more items are no longer available from this seller.',
                    ]);
                }

                foreach ($requestedQuantities as $productId => $qty) {
                    $itemProduct = $products->get($productId);
                    if (! $itemProduct || $itemProduct->stock < $qty) {
                        throw ValidationException::withMessages([
                            'quantities' => $itemProduct
                                ? "Not enough stock for {$itemProduct->name} ({$itemProduct->stock} available)."
                                : 'One or more items are out of stock.',
                        ]);
                    }

                    $itemProduct->decrement('stock', $qty);
                    $lowStockTargets[] = [$itemProduct->fresh(), null];

                    $unitPrice = (float) $itemProduct->price;
                    $lineTotal = round($unitPrice * $qty, 2);
                    $subtotal += $lineTotal;
                    $preparedItems[] = [
                        'product_id' => $itemProduct->id,
                        'product_variant_id' => null,
                        'product_name' => $itemProduct->name,
                        'variant_name' => null,
                        'unit_price' => $unitPrice,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                    ];
                }
            }

            if ($requestedVariantQuantities->isNotEmpty()) {
                $variants = ProductVariant::query()
                    ->with('product')
                    ->where('is_active', true)
                    ->whereHas('product', fn ($q) => $q
                        ->availableAsStandaloneForSeller($seller->id)
                        ->where('is_active', true)
                        ->where('moderation_status', '!=', 'hidden'))
                    ->whereIn('id', $requestedVariantQuantities->keys())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($variants->count() !== $requestedVariantQuantities->count()) {
                    throw ValidationException::withMessages([
                        'variant_quantities' => 'One or more product options are no longer available.',
                    ]);
                }

                foreach ($requestedVariantQuantities as $variantId => $qty) {
                    $variant = $variants->get($variantId);
                    if (! $variant || $variant->stock < $qty) {
                        throw ValidationException::withMessages([
                            'variant_quantities' => $variant
                                ? "Not enough stock for {$variant->product->name} ({$variant->name})."
                                : 'One or more product options are out of stock.',
                        ]);
                    }

                    $variant->decrement('stock', $qty);
                    $variant->product->syncStockFromVariants();
                    $lowStockTargets[] = [$variant->product->fresh(), $variant->fresh()];

                    $unitPrice = $variant->effectivePrice();
                    $lineTotal = round($unitPrice * $qty, 2);
                    $subtotal += $lineTotal;
                    $preparedItems[] = [
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'product_name' => $variant->product->name,
                        'variant_name' => $variant->name,
                        'unit_price' => $unitPrice,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                    ];
                }
            }

            $subtotal = round($subtotal, 2);
            $pickupLocation = $seller->effectivePickupLocation();
            $isFreePaystack = $isPaystack && $subtotal <= 0.0;

            $order = Order::create([
                'store_id' => null,
                'seller_user_id' => $seller->id,
                'user_id' => $request->user()?->id,
                'order_number' => 'CS-' . strtoupper(Str::random(10)),
                'buyer_name' => $validated['buyer_name'],
                'buyer_phone' => $validated['buyer_phone'],
                'buyer_email' => $validated['buyer_email'] ?? $request->user()?->email,
                'status' => $isFreePaystack ? 'confirmed' : ($isPaystack ? 'awaiting_payment' : 'pending'),
                'payment_method' => $validated['payment_method'],
                'payment_status' => $isFreePaystack ? 'paid' : ($isPaystack ? 'pending' : 'contact_pending'),
                'payment_reference' => ($isPaystack && ! $isFreePaystack) ? 'CS-PAY-' . strtoupper(Str::random(24)) : null,
                'checkout_expires_at' => ($isPaystack && ! $isFreePaystack) ? now()->addMinutes(max(5, (int) config('paystack.checkout_expiry_minutes', 60))) : null,
                'paid_at' => $isFreePaystack ? now() : null,
                'stock_reserved' => $isPaystack && ! $isFreePaystack,
                'fulfillment_type' => 'campus_pickup',
                'pickup_location' => $pickupLocation,
                'delivery_zone' => null,
                'subtotal' => $subtotal,
                'delivery_fee' => 0,
                'discount_amount' => 0,
                'coupon_code' => null,
                'total' => $subtotal,
                'payment_total' => $isPaystack ? ($isFreePaystack ? 0.0 : $paystack->customerTotal($subtotal, $seller, $request->user())) : null,
                'commission_rate' => $isPaystack ? $paystack->checkoutCommissionPercentage($seller) : null,
                'seller_commission_waived' => $isPaystack && ! $isFreePaystack && $seller->effectiveDirectTier() === 'free' && $seller->hasActiveCommissionFreeWeek(),
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($preparedItems as $item) {
                OrderItem::create(array_merge($item, ['order_id' => $order->id]));
            }

            return $order->load(['items', 'seller', 'user']);
        });

        if ($isPaystack && $order->payment_status === 'paid') {
            $notifications->notifyOrderPlaced($order);
            $notifications->notifyPaymentConfirmed($order->fresh(['seller', 'user', 'items.product']) ?? $order);
            foreach ($lowStockTargets as [$lowProduct, $lowVariant]) {
                if ($lowProduct) {
                    $notifications->notifyLowStock($lowProduct, $lowVariant);
                }
            }

            return response()->json([
                'order_number' => $order->order_number,
                'payment_method' => 'paystack',
                'confirmation_url' => route('items.order-confirmation', [
                    'productSlug' => $primaryProduct->slug,
                    'orderNumber' => $order->order_number,
                ]),
            ], 201);
        }

        if ($isPaystack) {
            try {
                $payment = $paystack->initialize(
                    $order,
                    $seller,
                    (string) ($validated['buyer_email'] ?: $request->user()?->email)
                );
            } catch (Throwable $exception) {
                report($exception);

                DB::transaction(function () use ($order): void {
                    $lockedOrder = Order::with('items')->lockForUpdate()->find($order->id);
                    if (! $lockedOrder || $lockedOrder->payment_status !== 'pending' || ! $lockedOrder->stock_reserved) {
                        return;
                    }

                    foreach ($lockedOrder->items as $item) {
                        if ($item->product_variant_id) {
                            $variant = ProductVariant::with('product')->lockForUpdate()->find($item->product_variant_id);
                            if ($variant) {
                                $variant->increment('stock', $item->quantity);
                                $variant->product->syncStockFromVariants();
                            }
                        } elseif ($item->product_id) {
                            Product::whereKey($item->product_id)->increment('stock', $item->quantity);
                        }
                    }

                    $lockedOrder->update([
                        'status' => 'cancelled',
                        'payment_status' => 'failed',
                        'stock_reserved' => false,
                    ]);
                });

                return response()->json([
                    'message' => 'Could not connect to Paystack right now. Please try again or contact the seller directly.',
                ], 502);
            }

            foreach ($lowStockTargets as [$lowProduct, $lowVariant]) {
                if ($lowProduct) {
                    $notifications->notifyLowStock($lowProduct, $lowVariant);
                }
            }

            return response()->json([
                'order_number' => $order->order_number,
                'payment_method' => 'paystack',
                'authorization_url' => $payment['authorization_url'],
            ], 201);
        }

        $notifications->notifyOrderPlaced($order);
        foreach ($lowStockTargets as [$lowProduct, $lowVariant]) {
            if ($lowProduct) {
                $notifications->notifyLowStock($lowProduct, $lowVariant);
            }
        }

        $contactMethod = (string) ($validated['contact_method'] ?? 'whatsapp');
        $summary = $order->contactSummaryText();

        return response()->json([
            'order_number' => $order->order_number,
            'payment_method' => 'contact',
            'contact_method' => $contactMethod,
            'contact_label' => $contacts[$contactMethod]['label'] ?? 'WhatsApp',
            'contact_url' => $seller->contactUrl($contactMethod, $summary),
            'order_summary' => $summary,
        ], 201);
    }

    public function confirmation(Request $request, string $productSlug, string $orderNumber, PaystackService $paystack): JsonResponse|InertiaResponse
    {
        $product = Product::with(['user', 'store.user'])->where('slug', $productSlug)->firstOrFail();
        $order = Order::with(['items', 'seller'])
            ->whereNull('store_id')
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $seller = $order->seller ?? $product->resolveSeller();
        abort_unless($seller !== null, 404);

        $vatAmount = $order->payment_total !== null
            ? max(0.0, round((float) $order->payment_total - (float) $order->total, 2))
            : 0.0;

        $storePayload = $this->sellerStorePayload($seller, $paystack, $product);
        $orderSummary = $order->contactSummaryText();
        $storePayload['contacts'] = collect($seller->contactMethods())
            ->map(fn (array $contact, string $key) => [
                'key' => $key,
                'label' => $contact['label'],
                'url' => $seller->contactUrl($key, $orderSummary),
            ])
            ->filter(fn (array $contact) => filled($contact['url']))
            ->values();

        $payload = [
            'store' => $storePayload,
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
                'vatAmount' => $vatAmount,
                'paymentFee' => (float) $order->payment_fee,
                'amountPaid' => round((float) ($order->payment_total ?? $order->total), 2),
                'deliveryFee' => (float) $order->delivery_fee,
                'fulfillmentType' => $order->fulfillment_type,
                'pickupLocation' => $order->pickup_location,
                'deliveryZone' => $order->delivery_zone,
                'paidAt' => $order->paid_at?->toIso8601String(),
                'createdAt' => $order->created_at?->toIso8601String(),
                'receiptUrl' => route('items.order-receipt', [
                    'productSlug' => $product->slug,
                    'orderNumber' => $order->order_number,
                ]),
                'items' => $order->items->map(fn (OrderItem $item) => [
                    'name' => $item->product_name,
                    'quantity' => (int) $item->quantity,
                    'lineTotal' => (float) $item->line_total,
                ])->values(),
            ],
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Storefront/OrderConfirmation', $payload);
    }

    public function receipt(string $productSlug, string $orderNumber): Response
    {
        $product = Product::with(['user', 'store.user'])->where('slug', $productSlug)->firstOrFail();
        $order = Order::with(['items', 'seller'])
            ->whereNull('store_id')
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $sellerName = ($order->seller ?? $product->resolveSeller())?->name ?? 'Direct seller';

        return ReceiptRenderer::renderHtml($order, $sellerName);
    }

    public function storeReview(Request $request, string $productSlug): RedirectResponse
    {
        $product = $this->findActiveProduct($productSlug);
        $seller = $product->resolveSeller();
        $user = $request->user();

        if ($seller && $user->id === $seller->id) {
            return back()->withErrors(['rating' => 'You cannot review your own listing.']);
        }

        if (Review::where('product_id', $product->id)->where('user_id', $user->id)->exists()) {
            return back()->withErrors(['rating' => 'You have already reviewed this product.']);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:1000'],
        ]);

        $verifiedOrderId = Order::query()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('status', 'completed')->orWhere('payment_status', 'paid'))
            ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
            ->latest()
            ->value('id');

        $review = Review::create([
            'order_id' => $verifiedOrderId,
            'store_id' => $product->store_id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'title' => filled($validated['title'] ?? null) ? trim((string) $validated['title']) : null,
            'body' => filled($validated['body'] ?? null) ? trim((string) $validated['body']) : null,
            'status' => 'published',
        ]);

        app(NotificationDispatcher::class)->notifyReviewSubmitted($review);

        return back()->with('status', 'Thanks! Your product review has been published.');
    }

    private function findActiveProduct(string $slug): Product
    {
        $product = Product::with([
            'user',
            'store.user',
            'variants' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
            'images',
        ])
            ->availableAsStandalone()
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->where('slug', $slug)
            ->firstOrFail();

        $seller = $product->resolveSeller();
        abort_unless($seller && ! $seller->is_suspended, 404);

        return $product;
    }

    /**
     * @return array<string, mixed>
     */
    private function sellerStorePayload(User $seller, PaystackService $paystack, ?Product $checkoutProduct = null): array
    {
        return [
            'isStandalone' => true,
            'sellerProfileSlug' => ($seller->hasActiveDirectPlusPlan() || $seller->isAdmin()) ? $seller->ensureSellerSlug() : null,
            'productSlug' => $checkoutProduct?->slug,
            'logoUrl' => null,
            'storefrontChrome' => [
                'logoUrl' => null,
                'shopName' => 'Direct Campus Seller',
                'shopSlug' => 'explore',
                'copyrightText' => '',
                'links' => [],
            ],
            'name' => $seller->name . ' · Direct seller',
            'slug' => 'seller-' . $seller->id,
            'category' => $checkoutProduct?->category ?: ($checkoutProduct?->store?->category ?? Store::CATEGORIES[0]),
            'verified' => $seller->isDirectVerified(),
            'isOwnStore' => auth()->check() && (int) auth()->id() === (int) $seller->id,
            'billingTier' => 'basic',
            'accentColor' => '#059669',
            'backgroundColor' => '#F8FAFC',
            'surfaceColor' => '#FFFFFF',
            'textColor' => '#0F172A',
            'mutedTextColor' => '#64748B',
            'borderColor' => '#E2E8F0',
            'onlineCheckoutEnabled' => $paystack->canCheckoutStandaloneSeller($seller),
            'onlineCheckoutAvailable' => $paystack->canCheckoutStandaloneSeller($seller),
            'onlineCheckoutMessage' => $paystack->standaloneCheckoutUnavailableReason($seller),
            'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($seller),
            'offersPickup' => (bool) ($seller->offers_pickup ?? true),
            'offersDelivery' => false,
            'pickupLocation' => $seller->effectivePickupLocation(),
            'deliveryZones' => [],
            'freeDeliveryThreshold' => null,
            'contacts' => collect($seller->contactMethods())
                ->map(fn (array $contact, string $key) => [
                    'key' => $key,
                    'label' => $contact['label'],
                    'url' => $seller->contactUrl(
                        $key,
                        $checkoutProduct
                            ? "Hi! I'm interested in {$checkoutProduct->name} on Campus Store."
                            : "Hi! I found your listing on Campus Store.",
                    ),
                ])
                ->values(),
        ];
    }
}


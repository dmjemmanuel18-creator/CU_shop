<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Support\StorefrontLayout;
use App\Services\PaystackService;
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
        abort_unless(($store->is_active && $store->status === 'active') || $editorPreview, 404);

        $products = $store->products()
            ->where('is_active', true)
            ->orderByDesc('stock')
            ->latest()
            ->get();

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
            'title' => $store->name . ' — Campus Store',
            'description' => trim((string) $store->tagline) !== ''
                ? $store->tagline
                : (trim((string) $store->bio) !== ''
                    ? $store->bio
                    : 'Discover ' . $store->name . ' on Campus Store, the Campus Marketplace for Covenant University.'),
            'imageUrl' => $ogImageUrl,
            'url' => route('storefront.show', ['store' => $store->slug]),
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
            ])->values(),
        ])->withViewData('socialMeta', $socialMeta);
    }

    public function product(Request $request, Store $store, string $productSlug, PaystackService $paystack)
    {
        abort_unless($store->is_active && $store->status === 'active', 404);

        $product = $store->products()
            ->where('is_active', true)
            ->where('slug', $productSlug)
            ->firstOrFail();

        $moreLikeThis = Product::query()
            ->with('store')
            ->where('id', '!=', $product->id)
            ->where('is_active', true)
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
            'title' => $product->name . ' — ' . $store->name . ' | Campus Store',
            'description' => trim((string) $product->description) !== ''
                ? $product->description
                : $product->name . ' is available from ' . $store->name . ' on Campus Store.',
            'imageUrl' => $absoluteImageUrl,
            'url' => route('storefront.products.show', ['store' => $store->slug, 'productSlug' => $product->slug]),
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
        ];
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
            'moreLikeThis' => $relatedProducts,
        ])->withViewData('socialMeta', $socialMeta);
    }

    public function placeOrder(Request $request, Store $store, PaystackService $paystack): JsonResponse
    {
        abort_unless($store->is_active && $store->status === 'active', 404);

        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['required_if:payment_method,paystack', 'nullable', 'email', 'max:255'],
            'fulfillment_type' => ['required', Rule::in(['campus_pickup', 'hostel_delivery'])],
            'delivery_zone' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['required', Rule::in(['contact', 'paystack'])],
            'contact_method' => ['required_if:payment_method,contact', 'nullable', Rule::in(array_keys($store->contactMethods()))],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:99'],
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

        $selected = collect($validated['quantities'])
            ->map(fn ($qty) => (int) $qty)
            ->filter(fn (int $qty) => $qty > 0);

        if ($selected->isEmpty()) {
            throw ValidationException::withMessages([
                'quantities' => 'Please select at least one product quantity to place an order.',
            ]);
        }

        $isPaystackCheckout = $validated['payment_method'] === 'paystack';
        $order = DB::transaction(function () use ($request, $store, $validated, $selected, $deliveryZone, $deliveryFee, $isPaystackCheckout, $paystack): Order {
            $products = Product::where('store_id', $store->id)
                ->where('is_active', true)
                ->whereIn('id', $selected->keys()->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $selected->count()) {
                throw ValidationException::withMessages([
                    'quantities' => 'One or more selected products are no longer available.',
                ]);
            }

            $subtotal = 0;
            $preparedItems = [];

            foreach ($selected as $productId => $qty) {
                /** @var Product $product */
                $product = $products[$productId];

                if ($product->stock < $qty) {
                    throw ValidationException::withMessages([
                        'quantities' => "Not enough stock for {$product->name} (only {$product->stock} left).",
                    ]);
                }

                $product->decrement('stock', $qty);

                $lineTotal = round((float) $product->price * $qty, 2);
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $product->price,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = round($subtotal, 2);
            $total = round($subtotal + $deliveryFee, 2);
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
                'total' => $total,
                'payment_total' => $isPaystackCheckout ? $paystack->customerTotal($total, $store) : null,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($preparedItems as $item) {
                OrderItem::create(array_merge($item, ['order_id' => $order->id]));
            }

            return $order->load(['items', 'store']);
        });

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

    public function confirmation(Request $request, Store $store, string $orderNumber)
    {
        abort_unless($store->is_active && $store->status === 'active', 404);

        $order = Order::with('items')
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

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
                'total' => (float) $order->total,
                'paymentFee' => (float) $order->payment_fee,
                'amountPaid' => round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2),
                'deliveryFee' => (float) ($order->payment_delivery_fee ?? $order->delivery_fee),
                'fulfillmentType' => $order->fulfillment_type,
                'pickupLocation' => $order->pickup_location,
                'deliveryZone' => $order->delivery_zone,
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
}

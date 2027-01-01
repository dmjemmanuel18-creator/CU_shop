<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\CouponService;
use App\Services\NotificationDispatcher;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CartApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'items' => $this->serializeCart($request->user()->id),
        ]);
    }

    public function upsertItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $user = $request->user();
        $userId = $user->id;
        $product = Product::with('store')->findOrFail($validated['product_id']);
        $variantId = $validated['variant_id'] ?? null;

        if ($validated['quantity'] <= 0) {
            CartItem::where('user_id', $userId)
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variantId)
                ->delete();

            return response()->json(['items' => $this->serializeCart($userId)]);
        }

        if (($product->store && $product->store->isManagedBy($user))
            || ($product->user_id !== null && (int) $product->user_id === (int) $userId)) {
            throw ValidationException::withMessages([
                'product_id' => 'You cannot purchase your own listing or buy from your own shop.',
            ]);
        }

        $maxStock = $product->stock;
        if ($variantId) {
            $variant = ProductVariant::where('product_id', $product->id)->whereKey($variantId)->firstOrFail();
            $maxStock = $variant->stock;
        }

        $qty = min($maxStock, $validated['quantity']);
        if ($qty <= 0) {
            return response()->json(['items' => $this->serializeCart($userId)]);
        }

        $existing = CartItem::where('user_id', $userId)
            ->where('product_id', $product->id)
            ->where('product_variant_id', $variantId)
            ->first();

        if ($existing) {
            $existing->update([
                'quantity' => $qty,
                'store_id' => $product->store_id,
                'seller_user_id' => $product->store_id ? null : $product->user_id,
            ]);
        } else {
            CartItem::create([
                'user_id' => $userId,
                'store_id' => $product->store_id,
                'seller_user_id' => $product->store_id ? null : $product->user_id,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'quantity' => $qty,
            ]);
        }

        return response()->json(['items' => $this->serializeCart($userId)]);
    }

    public function merge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.variantId' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $userId = $request->user()->id;
        $entries = $validated['items'];
        $productIds = array_values(array_unique(array_map(fn ($entry) => (int) $entry['id'], $entries)));
        $variantIds = array_values(array_unique(array_filter(array_map(
            fn ($entry) => isset($entry['variantId']) ? (int) $entry['variantId'] : null,
            $entries,
        ))));

        $isAdmin = $request->user()->isAdmin();
        $excludedStoreIds = $request->user()->ownedOrManagedStoreIds();
        $productsById = Product::where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->whereIn('id', $productIds)
            ->where(function ($sub) use ($userId) {
                $sub->whereNull('user_id')->orWhere('user_id', '!=', $userId);
            })
            ->when($excludedStoreIds !== [], fn ($q) => $q->where(function ($sub) use ($excludedStoreIds) {
                $sub->whereNull('store_id')->orWhereNotIn('store_id', $excludedStoreIds);
            }))
            ->when(! $isAdmin, fn ($q) => $q->where(function ($sub) {
                $sub->whereNull('store_id')
                    ->orWhereHas('store', fn ($store) => $store->where('is_demo', false));
            }))
            ->get()
            ->keyBy('id');

        $variantsById = $variantIds !== []
            ? ProductVariant::where('is_active', true)
                ->whereIn('id', $variantIds)
                ->get()
                ->keyBy('id')
            : collect();

        $existingByKey = CartItem::where('user_id', $userId)
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy(fn (CartItem $item) => $item->product_id . ':' . ($item->product_variant_id ?? '0'));

        foreach ($entries as $entry) {
            $product = $productsById->get((int) $entry['id']);
            if (! $product) {
                continue;
            }

            $variantId = isset($entry['variantId']) ? (int) $entry['variantId'] : null;
            $maxStock = $product->stock;
            if ($variantId !== null) {
                $variant = $variantsById->get($variantId);
                if (! $variant || (int) $variant->product_id !== (int) $product->id) {
                    continue;
                }
                $maxStock = $variant->stock;
            }

            if ($maxStock <= 0) {
                continue;
            }

            $key = $product->id . ':' . ($variantId ?? '0');
            $existing = $existingByKey->get($key);

            $targetQty = min($maxStock, max($existing?->quantity ?? 0, (int) $entry['quantity']));
            if ($existing) {
                $existing->update([
                    'quantity' => $targetQty,
                    'store_id' => $product->store_id,
                    'seller_user_id' => $product->store_id ? null : $product->user_id,
                ]);
            } else {
                $created = CartItem::create([
                    'user_id' => $userId,
                    'store_id' => $product->store_id,
                    'seller_user_id' => $product->store_id ? null : $product->user_id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'quantity' => $targetQty,
                ]);
                $existingByKey->put($key, $created);
            }
        }

        return response()->json(['items' => $this->serializeCart($userId)]);
    }

    public function clear(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $storeSlug = trim((string) $request->query('store_slug', ''));

        if ($storeSlug !== '') {
            if (preg_match('/^seller-(\d+)$/', $storeSlug, $matches)) {
                $sellerId = (int) $matches[1];
                $standaloneStoreIds = Store::where('user_id', $sellerId)
                    ->where('is_demo', false)
                    ->whereNull('suspended_at')
                    ->where(fn ($s) => $s->whereNotNull('locked_at')->orWhere('status', 'draft'))
                    ->pluck('id');
                CartItem::where('user_id', $userId)
                    ->where(function ($q) use ($sellerId, $standaloneStoreIds): void {
                        $q->where(fn ($d) => $d->whereNull('store_id')->where('seller_user_id', $sellerId));
                        if ($standaloneStoreIds->isNotEmpty()) {
                            $q->orWhereIn('store_id', $standaloneStoreIds);
                        }
                    })
                    ->delete();
            } else {
                $store = Store::where('slug', $storeSlug)->first();
                if ($store) {
                    CartItem::where('user_id', $userId)->where('store_id', $store->id)->delete();
                }
            }
        } else {
            CartItem::where('user_id', $userId)->delete();
        }

        return response()->json(['items' => $this->serializeCart($userId)]);
    }

    public function checkoutMulti(
        Request $request,
        PaystackService $paystack,
        CouponService $coupons,
        NotificationDispatcher $notifications,
    ): JsonResponse {
        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.store_slug' => ['required', 'string'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'shops' => ['required', 'array', 'min:1'],
            'shops.*.fulfillment_type' => ['required', Rule::in(['campus_pickup', 'hostel_delivery'])],
            'shops.*.delivery_zone' => ['nullable', 'string', 'max:120'],
            'shops.*.payment_method' => ['required', Rule::in(['contact', 'paystack'])],
            'shops.*.contact_method' => ['nullable', 'string', 'max:30'],
            'shops.*.coupon_code' => ['nullable', 'string', 'max:40'],
            'shops.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $groupedItems = collect($validated['items'])->groupBy('store_slug');
        $groupId = 'CS-GRP-' . strtoupper(Str::random(12));
        $createdOrders = [];
        $lowStockAlerts = [];

        DB::transaction(function () use (
            $request,
            $validated,
            $groupedItems,
            $groupId,
            $paystack,
            $coupons,
            &$createdOrders,
            &$lowStockAlerts
        ): void {
            foreach ($groupedItems as $storeSlug => $storeItems) {
                $shopCfg = $validated['shops'][$storeSlug] ?? null;

                if (preg_match('/^seller-(\d+)$/', (string) $storeSlug, $matches)) {
                    $seller = User::query()
                        ->where('is_suspended', false)
                        ->findOrFail((int) $matches[1]);

                    if ((int) $seller->id === (int) $request->user()->id) {
                        throw ValidationException::withMessages(['shops' => 'You cannot purchase your own direct listings.']);
                    }

                    if (! is_array($shopCfg)) {
                        throw ValidationException::withMessages(['shops' => "Missing checkout options for {$seller->name}."]);
                    }

                    $fulfillment = $shopCfg['fulfillment_type'];
                    if ($fulfillment !== 'campus_pickup') {
                        throw ValidationException::withMessages(['shops' => "{$seller->name} only supports campus pickup for direct listings."]);
                    }

                    $paymentMethod = $shopCfg['payment_method'];
                    if ($paymentMethod === 'paystack') {
                        if (! $paystack->canCheckoutStandaloneSeller($seller)) {
                            throw ValidationException::withMessages(['shops' => "Online checkout is unavailable for {$seller->name}."]);
                        }
                        if (blank($validated['buyer_email'] ?? $request->user()?->email)) {
                            throw ValidationException::withMessages(['buyer_email' => 'An email address is required for Paystack checkout.']);
                        }
                    } else {
                        $contacts = $seller->contactMethods();
                        $chosenContact = $shopCfg['contact_method'] ?? array_key_first($contacts);
                        if (! $chosenContact || ! isset($contacts[$chosenContact])) {
                            throw ValidationException::withMessages(['shops' => "Choose a valid contact method for {$seller->name}."]);
                        }
                    }

                    $subtotal = 0.0;
                    $preparedItems = [];

                    foreach ($storeItems as $entry) {
                        $qty = (int) $entry['quantity'];
                        if (! empty($entry['variant_id'])) {
                            $variant = ProductVariant::with('product')
                                ->where('is_active', true)
                                ->whereHas('product', fn ($q) => $q->availableAsStandaloneForSeller($seller->id)->where('is_active', true)->where('moderation_status', '!=', 'hidden'))
                                ->lockForUpdate()
                                ->findOrFail($entry['variant_id']);
                            if ($variant->stock < $qty) {
                                throw ValidationException::withMessages(['items' => "Not enough stock for {$variant->product->name} ({$variant->name})."]);
                            }
                            $variant->decrement('stock', $qty);
                            $variant->product->syncStockFromVariants();
                            $lowStockAlerts[] = [$variant->product->fresh(), $variant->fresh()];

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
                        } else {
                            $product = Product::query()
                                ->availableAsStandaloneForSeller($seller->id)
                                ->where('is_active', true)
                                ->where('moderation_status', '!=', 'hidden')
                                ->lockForUpdate()
                                ->findOrFail($entry['product_id']);
                            if ($product->stock < $qty) {
                                throw ValidationException::withMessages(['items' => "Not enough stock for {$product->name}."]);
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

                    $subtotal = round($subtotal, 2);
                    $isPaystack = $paymentMethod === 'paystack';
                    $isFreePaystack = $isPaystack && $subtotal <= 0.0;
                    $order = Order::create([
                        'store_id' => null,
                        'seller_user_id' => $seller->id,
                        'user_id' => $request->user()?->id,
                        'order_number' => 'CS-' . strtoupper(Str::random(10)),
                        'checkout_group_id' => $groupId,
                        'buyer_name' => $validated['buyer_name'],
                        'buyer_phone' => $validated['buyer_phone'],
                        'buyer_email' => $validated['buyer_email'] ?? $request->user()?->email,
                        'status' => $isFreePaystack ? 'confirmed' : ($isPaystack ? 'awaiting_payment' : 'pending'),
                        'payment_method' => $paymentMethod,
                        'payment_status' => $isFreePaystack ? 'paid' : ($isPaystack ? 'pending' : 'contact_pending'),
                        'payment_reference' => ($isPaystack && ! $isFreePaystack) ? 'CS-PAY-' . strtoupper(Str::random(24)) : null,
                        'checkout_expires_at' => ($isPaystack && ! $isFreePaystack) ? now()->addMinutes(max(5, (int) config('paystack.checkout_expiry_minutes', 60))) : null,
                        'paid_at' => $isFreePaystack ? now() : null,
                        'stock_reserved' => $isPaystack && ! $isFreePaystack,
                        'fulfillment_type' => 'campus_pickup',
                        'pickup_location' => $seller->effectivePickupLocation(),
                        'delivery_zone' => null,
                        'subtotal' => $subtotal,
                        'delivery_fee' => 0,
                        'coupon_code' => null,
                        'discount_amount' => 0,
                        'total' => $subtotal,
                        'payment_total' => $isPaystack ? ($isFreePaystack ? 0.0 : $paystack->customerTotal($subtotal, $seller, $request->user())) : null,
                        'commission_rate' => $isPaystack ? $paystack->checkoutCommissionPercentage($seller) : null,
                        'seller_commission_waived' => $isPaystack && ! $isFreePaystack && $seller->effectiveDirectTier() === 'free' && $seller->hasActiveCommissionFreeWeek(),
                        'notes' => $shopCfg['notes'] ?? null,
                    ]);

                    foreach ($preparedItems as $item) {
                        OrderItem::create(array_merge($item, ['order_id' => $order->id]));
                    }

                    if ($request->user()) {
                        $checkedOutProductIds = array_values(array_unique(array_column($preparedItems, 'product_id')));
                        CartItem::where('user_id', $request->user()->id)
                            ->where(function ($q) use ($seller, $checkedOutProductIds): void {
                                $q->where(fn ($d) => $d->whereNull('store_id')->where('seller_user_id', $seller->id));
                                if ($checkedOutProductIds !== []) {
                                    $q->orWhereIn('product_id', $checkedOutProductIds);
                                }
                            })
                            ->delete();
                    }

                    $createdOrders[] = $order->load(['items', 'store', 'seller']);
                    continue;
                }

                $store = Store::query()->active()->where('slug', $storeSlug)->firstOrFail();
                if ($store->isManagedBy($request->user())) {
                    throw ValidationException::withMessages(['shops' => "You cannot purchase from your own shop ({$store->name})."]);
                }
                if (! is_array($shopCfg)) {
                    throw ValidationException::withMessages(['shops' => "Missing checkout options for {$store->name}."]);
                }

                $fulfillment = $shopCfg['fulfillment_type'];
                if ($fulfillment === 'campus_pickup' && ! $store->offers_pickup) {
                    throw ValidationException::withMessages(['shops' => "{$store->name} does not offer campus pickup."]);
                }
                if ($fulfillment === 'hostel_delivery' && ! $store->offers_delivery) {
                    throw ValidationException::withMessages(['shops' => "{$store->name} does not offer hostel delivery."]);
                }

                $deliveryZone = null;
                $deliveryFee = 0.0;
                if ($fulfillment === 'hostel_delivery') {
                    $deliveryZone = collect($store->delivery_zones ?? [])->firstWhere('name', $shopCfg['delivery_zone'] ?? null);
                    if (! $deliveryZone) {
                        throw ValidationException::withMessages(['shops' => "Choose a valid delivery area for {$store->name}."]);
                    }
                    $deliveryFee = (float) $deliveryZone['fee'];
                }

                $paymentMethod = $shopCfg['payment_method'];
                if ($paymentMethod === 'paystack') {
                    if (! $paystack->canCheckoutStore($store)) {
                        throw ValidationException::withMessages(['shops' => "Online checkout is unavailable for {$store->name}."]);
                    }
                    if (blank($validated['buyer_email'] ?? $request->user()?->email)) {
                        throw ValidationException::withMessages(['buyer_email' => 'An email address is required for Paystack checkout.']);
                    }
                } else {
                    $contacts = $store->contactMethods();
                    $chosenContact = $shopCfg['contact_method'] ?? array_key_first($contacts);
                    if (! $chosenContact || ! isset($contacts[$chosenContact])) {
                        throw ValidationException::withMessages(['shops' => "Choose a valid contact method for {$store->name}."]);
                    }
                }

                $subtotal = 0.0;
                $preparedItems = [];

                foreach ($storeItems as $entry) {
                    $qty = (int) $entry['quantity'];
                    if (! empty($entry['variant_id'])) {
                        $variant = ProductVariant::with('product')
                            ->where('is_active', true)
                            ->whereHas('product', fn ($q) => $q->where('store_id', $store->id)->where('is_active', true)->where('moderation_status', '!=', 'hidden'))
                            ->lockForUpdate()
                            ->findOrFail($entry['variant_id']);
                        if ($variant->stock < $qty) {
                            throw ValidationException::withMessages(['items' => "Not enough stock for {$variant->product->name} ({$variant->name})."]);
                        }
                        $variant->decrement('stock', $qty);
                        $variant->product->syncStockFromVariants();
                        $lowStockAlerts[] = [$variant->product->fresh(), $variant->fresh()];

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
                    } else {
                        $product = Product::where('store_id', $store->id)
                            ->where('is_active', true)
                            ->where('moderation_status', '!=', 'hidden')
                            ->lockForUpdate()
                            ->findOrFail($entry['product_id']);
                        if ($product->stock < $qty) {
                            throw ValidationException::withMessages(['items' => "Not enough stock for {$product->name}."]);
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

                $subtotal = round($subtotal, 2);
                if ($fulfillment === 'hostel_delivery' && $store->free_delivery_threshold !== null && $subtotal >= (float) $store->free_delivery_threshold) {
                    $deliveryFee = 0.0;
                }

                $appliedCoupon = null;
                $discountAmount = 0.0;
                if (filled($shopCfg['coupon_code'] ?? null)) {
                    $resolved = $coupons->validateForStore($store, (string) $shopCfg['coupon_code'], $subtotal, true);
                    $appliedCoupon = $resolved['coupon'];
                    $discountAmount = $resolved['discount'];
                    $appliedCoupon->increment('used_count');
                }

                $total = max(0.0, round($subtotal - $discountAmount + $deliveryFee, 2));
                $isPaystack = $paymentMethod === 'paystack';
                $isFreePaystack = $isPaystack && $total <= 0.0;
                $order = Order::create([
                    'store_id' => $store->id,
                    'user_id' => $request->user()?->id,
                    'order_number' => 'CS-' . strtoupper(Str::random(10)),
                    'checkout_group_id' => $groupId,
                    'buyer_name' => $validated['buyer_name'],
                    'buyer_phone' => $validated['buyer_phone'],
                    'buyer_email' => $validated['buyer_email'] ?? $request->user()?->email,
                    'status' => $isFreePaystack ? 'confirmed' : ($isPaystack ? 'awaiting_payment' : 'pending'),
                    'payment_method' => $paymentMethod,
                    'payment_status' => $isFreePaystack ? 'paid' : ($isPaystack ? 'pending' : 'contact_pending'),
                    'payment_reference' => ($isPaystack && ! $isFreePaystack) ? 'CS-PAY-' . strtoupper(Str::random(24)) : null,
                    'checkout_expires_at' => ($isPaystack && ! $isFreePaystack) ? now()->addMinutes(max(5, (int) config('paystack.checkout_expiry_minutes', 60))) : null,
                    'paid_at' => $isFreePaystack ? now() : null,
                    'stock_reserved' => $isPaystack && ! $isFreePaystack,
                    'fulfillment_type' => $fulfillment,
                    'pickup_location' => $fulfillment === 'campus_pickup' ? $store->pickup_location : null,
                    'delivery_zone' => $deliveryZone['name'] ?? null,
                    'subtotal' => $subtotal,
                    'delivery_fee' => $deliveryFee,
                    'coupon_code' => $appliedCoupon?->code,
                    'discount_amount' => $discountAmount,
                    'total' => $total,
                    'payment_total' => $isPaystack ? ($isFreePaystack ? 0.0 : $paystack->customerTotal($total, $store, $request->user())) : null,
                    'commission_rate' => $isPaystack ? $paystack->checkoutCommissionPercentage($store) : null,
                    'seller_commission_waived' => false,
                    'notes' => $shopCfg['notes'] ?? null,
                ]);

                foreach ($preparedItems as $item) {
                    OrderItem::create(array_merge($item, ['order_id' => $order->id]));
                }

                if ($request->user()) {
                    CartItem::where('user_id', $request->user()->id)->where('store_id', $store->id)->delete();
                }

                $createdOrders[] = $order->load(['items', 'store']);
            }
        });

        foreach ($createdOrders as $order) {
            // Defer seller notifications for unpaid Paystack orders until payment is confirmed.
            if ($order->payment_method !== 'paystack' || $order->payment_status === 'paid') {
                $notifications->notifyOrderPlaced($order);
            }
            if ($order->payment_method === 'paystack' && $order->payment_status === 'paid') {
                $notifications->notifyPaymentConfirmed($order->fresh(['store.user', 'seller', 'user']) ?? $order);
            }
        }
        foreach ($lowStockAlerts as [$lowProduct, $lowVariant]) {
            if ($lowProduct) {
                $notifications->notifyLowStock($lowProduct, $lowVariant);
            }
        }

        return response()->json([
            'group_id' => $groupId,
            'group_url' => route('checkout-groups.show', ['groupId' => $groupId]),
            'orders' => collect($createdOrders)->map(fn (Order $o) => [
                'orderNumber' => $o->order_number,
                'storeSlug' => $o->store?->slug ?? ('seller-' . $o->seller_user_id),
                'paymentMethod' => $o->payment_method,
            ])->values(),
        ], 201);
    }

    public function showGroup(Request $request, string $groupId): Response
    {
        $orders = Order::with(['store', 'seller', 'items.product'])
            ->where('checkout_group_id', $groupId)
            ->orderBy('id')
            ->get();

        abort_if($orders->isEmpty(), 404);

        $user = $request->user();
        $firstOrder = $orders->first();
        abort_unless(
            $user && ($user->isAdmin() || ($firstOrder->user_id !== null && (int) $firstOrder->user_id === (int) $user->id)),
            403,
        );

        return Inertia::render('Orders/CheckoutGroup', [
            'groupId' => $groupId,
            'orders' => $orders->map(function (Order $order) {
                $store = $order->store;
                $seller = $order->seller;
                $contacts = $store?->contactMethods() ?? ($seller?->contactMethods() ?? []);
                $firstContact = array_key_first($contacts);
                $firstProductSlug = $order->items->first()?->product?->slug;

                $summary = $order->contactSummaryText();
                $contactLinks = collect($contacts)
                    ->map(fn (array $contact, string $key) => [
                        'key' => $key,
                        'label' => $contact['label'],
                        'url' => $store
                            ? $store->contactUrl($key, $summary)
                            : $seller?->contactUrl($key, $summary),
                    ])
                    ->filter(fn (array $contact) => filled($contact['url']))
                    ->values()
                    ->all();

                return [
                    'orderNumber' => $order->order_number,
                    'storeName' => $store?->name ?? ($seller ? $seller->name . ' · Direct seller' : 'Direct seller'),
                    'storeSlug' => $store?->slug ?? ('seller-' . $order->seller_user_id),
                    'status' => $order->status,
                    'paymentMethod' => $order->payment_method,
                    'paymentStatus' => $order->payment_status,
                    'subtotal' => (float) $order->subtotal,
                    'discountAmount' => (float) $order->discount_amount,
                    'deliveryFee' => (float) $order->delivery_fee,
                    'total' => (float) $order->total,
                    'amountPaid' => round((float) ($order->payment_total ?? $order->total), 2),
                    'contactUrl' => $contactLinks[0]['url'] ?? null,
                    'contactLabel' => $contactLinks[0]['label'] ?? 'Seller',
                    'contacts' => $contactLinks,
                    'confirmationUrl' => $store
                        ? route('storefront.order-confirmation', ['store' => $store->slug, 'order' => $order->order_number])
                        : ($firstProductSlug
                            ? route('items.order-confirmation', ['productSlug' => $firstProductSlug, 'orderNumber' => $order->order_number])
                            : null),
                    'items' => $order->items->map(fn (OrderItem $item) => [
                        'name' => $item->product_name,
                        'variantName' => $item->variant_name,
                        'quantity' => (int) $item->quantity,
                        'lineTotal' => (float) $item->line_total,
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    public function startGroupOrderPayment(Request $request, string $groupId, string $orderNumber, PaystackService $paystack): JsonResponse
    {
        $order = Order::with(['store', 'seller'])
            ->where('checkout_group_id', $groupId)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $user = $request->user();
        abort_unless(
            $user && ($user->isAdmin() || ($order->user_id !== null && (int) $order->user_id === (int) $user->id)),
            403,
        );

        if (
            $order->payment_method !== 'paystack'
            || $order->payment_status !== 'pending'
            || in_array($order->status, ['expired', 'cancelled', 'payment_failed', 'refunded', 'refund_pending'], true)
        ) {
            return response()->json(['message' => 'This order is not awaiting Paystack payment.'], 422);
        }

        if ($order->checkout_expires_at && $order->checkout_expires_at->isPast()) {
            return response()->json(['message' => 'This checkout has expired. Please place a new order.'], 422);
        }

        if ((float) ($order->payment_total ?? $order->total) <= 0.0) {
            return response()->json(['message' => 'This order has no balance due.'], 422);
        }

        $target = $order->store ?? $order->seller;
        if (! $target) {
            return response()->json(['message' => 'Seller payout details are unavailable for this order.'], 422);
        }

        try {
            $payment = $paystack->initialize($order, $target, (string) ($order->buyer_email ?: $order->user?->email));

            return response()->json([
                'authorization_url' => $payment['authorization_url'] ?? null,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not initialize Paystack for this order.'], 503);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function serializeCart(int $userId): array
    {
        $rows = CartItem::with(['product.store.user', 'product.user', 'variant'])
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();

        $serialized = [];
        foreach ($rows as $row) {
            $product = $row->product;
            $store = $product?->store;
            $resolvedSeller = $product?->resolveSeller();
            $isStandaloneStore = $store && ! $store->is_demo && $store->suspended_at === null
                && ($store->locked_at !== null || $store->status === 'draft');
            $isStandaloneListing = $product && ($product->store_id === null || $isStandaloneStore);

            $validStoreProduct = $product && $product->is_active && $product->moderation_status !== 'hidden'
                && $store && $store->is_active && $store->status === 'active'
                && $store->locked_at === null && $store->suspended_at === null;
            $validStandaloneProduct = $product && $product->is_active && $product->moderation_status !== 'hidden'
                && $isStandaloneListing && $resolvedSeller && ! $resolvedSeller->is_suspended;

            if (! $validStoreProduct && ! $validStandaloneProduct) {
                $row->delete();
                continue;
            }

            $variant = $row->variant;
            $stock = $variant ? (int) $variant->stock : (int) $product->stock;
            $price = $variant && $variant->price !== null ? (float) $variant->price : (float) $product->price;

            $serialized[] = [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'price' => $price,
                'stock' => $stock,
                'imageUrl' => $product->imageUrl(),
                'quantity' => min($stock, max(1, (int) $row->quantity)),
                'variantId' => $variant?->id ? (int) $variant->id : null,
                'variantName' => $variant?->name,
                'store' => (! $isStandaloneListing && $store) ? [
                    'name' => $store->name,
                    'slug' => $store->slug,
                    'category' => $store->category,
                    'verified' => $store->isVerified(),
                    'billingTier' => $store->billing_tier,
                    'isStandalone' => false,
                ] : [
                    'name' => ($resolvedSeller?->name ?? 'Direct seller') . ' · Direct seller',
                    'slug' => 'seller-' . ($resolvedSeller?->id ?? $product->user_id),
                    'category' => $product->category ?: ($store?->category ?? Store::CATEGORIES[0]),
                    'verified' => (bool) $resolvedSeller?->isDirectVerified(),
                    'billingTier' => 'basic',
                    'isStandalone' => true,
                ],
            ];
        }

        return $serialized;
    }
}

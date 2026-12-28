<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Services\PayoutReconciliationService;
use App\Services\PaystackService;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DirectAdminController extends Controller
{
    public function home(
        Request $request,
        PaystackService $paystack,
        PayoutReconciliationService $reconciliation,
    ): Response|RedirectResponse|JsonResponse {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();
        $productsBase = Product::query()->availableAsStandaloneForSeller($user->id);
        $totalProducts = (clone $productsBase)->count();
        $activeProducts = (clone $productsBase)->where('is_active', true)->count();

        $lowStockProducts = (clone $productsBase)
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->orderBy('stock')
            ->take(6)
            ->get(['id', 'name', 'slug', 'stock', 'low_stock_threshold', 'price'])
            ->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'stock' => (int) $product->stock,
                'lowStockThreshold' => (int) $product->low_stock_threshold,
                'price' => (float) $product->price,
            ])->values();

        $ordersBase = $user->standaloneOrders();
        $totalOrders = (clone $ordersBase)->count();
        $pendingOrders = (clone $ordersBase)->whereIn('status', ['pending', 'awaiting_payment', 'preparing', 'ready_for_pickup'])->count();
        $paidOrders = (clone $ordersBase)->where('payment_status', 'paid')->count();
        $onlineSales = round((float) (clone $ordersBase)->where('payment_method', 'paystack')->where('payment_status', 'paid')->sum('total'), 2);

        $recentOrders = $user->standaloneOrders()
            ->withCount('items')
            ->latest()
            ->take(6)
            ->get()
            ->map(fn (Order $order) => [
                'id' => (int) $order->id,
                'orderNumber' => $order->order_number,
                'buyerName' => $order->buyer_name,
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'paymentMethod' => $order->payment_method,
                'total' => (float) $order->total,
                'itemsCount' => (int) $order->items_count,
                'createdAt' => $order->created_at?->toIso8601String(),
            ])->values();

        $payoutSummary = $reconciliation->forStandaloneSeller($user);

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'home',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'stats' => [
                'products' => $totalProducts,
                'activeProducts' => $activeProducts,
                'orders' => $totalOrders,
                'pendingOrders' => $pendingOrders,
                'paidOrders' => $paidOrders,
                'onlineSales' => $onlineSales,
                'estimatedNetPayout' => (float) ($payoutSummary['summary']['estimatedNetSellerPayout'] ?? 0),
            ],
            'setup' => [
                'hasProducts' => $totalProducts > 0,
                'isVerified' => $user->isDirectVerified(),
                'hasContactOrPayout' => filled($user->whatsapp_number ?: $user->phone)
                    || filled($user->telegram_handle)
                    || filled($user->instagram_handle)
                    || filled($user->snapchat_handle)
                    || filled($user->tiktok_handle)
                    || filled($user->effectivePaystackSubaccountCode()),
            ],
            'recentOrders' => $recentOrders,
            'lowStockProducts' => $lowStockProducts,
        ]);
    }

    public function products(Request $request, PaystackService $paystack): Response|RedirectResponse|JsonResponse
    {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $productStatus = trim((string) $request->query('product_status', 'all'));

        $productQuery = Product::query()
            ->availableAsStandaloneForSeller($user->id)
            ->with(['store', 'variants', 'images'])
            ->latest();

        if ($productStatus === 'active') {
            $productQuery->where('is_active', true);
        } elseif ($productStatus === 'inactive') {
            $productQuery->where('is_active', false);
        } else {
            $productStatus = 'all';
        }

        if ($search !== '') {
            $productQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $products = $productQuery
            ->paginate(15, ['*'], 'products_page')
            ->withQueryString()
            ->through(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'specifications' => $product->specifications ?? [],
                'usefulInfo' => $product->useful_info,
                'category' => $product->category ?: ($product->store?->category ?? Store::CATEGORIES[0]),
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'lowStockThreshold' => (int) $product->low_stock_threshold,
                'imageUrl' => $product->imageUrl(),
                'images' => $product->images->map(fn (ProductImage $img) => [
                    'id' => (int) $img->id,
                    'url' => $img->url(),
                    'isPrimary' => (bool) $img->is_primary,
                ])->values(),
                'active' => (bool) $product->is_active,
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
                    'lowStockThreshold' => (int) $variant->low_stock_threshold,
                    'active' => (bool) $variant->is_active,
                ])->values(),
            ]);

        $allBase = Product::query()->availableAsStandaloneForSeller($user->id);
        $productStats = [
            'total' => (clone $allBase)->count(),
            'active' => (clone $allBase)->where('is_active', true)->count(),
            'outOfStock' => (clone $allBase)->where('stock', '<=', 0)->count(),
        ];

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'products',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'products' => $products,
            'productStats' => $productStats,
            'canUsePreorder' => $user->hasActiveDirectPlusPlan() || $user->isAdmin(),
            'search' => $search,
            'productStatusFilter' => $productStatus,
            'categories' => Store::CATEGORIES,
        ]);
    }

    public function qrCodes(Request $request, PaystackService $paystack): Response|RedirectResponse|JsonResponse
    {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $productStatus = trim((string) $request->query('product_status', 'all'));

        $baseQuery = Product::query()->availableAsStandaloneForSeller($user->id);
        $totalProducts = (clone $baseQuery)->count();
        $activeProducts = (clone $baseQuery)->where('is_active', true)->count();

        $query = Product::query()
            ->availableAsStandaloneForSeller($user->id)
            ->latest();

        if ($productStatus === 'active') {
            $query->where('is_active', true);
        } elseif ($productStatus === 'inactive') {
            $query->where('is_active', false);
        } else {
            $productStatus = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $query
            ->paginate(12, ['*'], 'products_page')
            ->withQueryString()
            ->through(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'category' => $product->category ?: Store::CATEGORIES[0],
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'active' => (bool) $product->is_active,
            ]);

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'qr-codes',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'products' => $products,
            'productStats' => [
                'total' => $totalProducts,
                'active' => $activeProducts,
                'outOfStock' => (clone $baseQuery)->where('stock', '<=', 0)->count(),
            ],
            'search' => $search,
            'productStatusFilter' => $productStatus,
        ]);
    }

    public function orders(Request $request, PaystackService $paystack, PayoutReconciliationService $reconciliation): Response|RedirectResponse|JsonResponse
    {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();
        $commissionRate = $paystack->noShopCommissionPercentage($user);
        $search = trim((string) $request->query('q', ''));
        $orderStatus = trim((string) $request->query('order_status', 'all'));

        $orderQuery = $user->standaloneOrders()
            ->with('items')
            ->latest();

        if (in_array($orderStatus, ['pending', 'awaiting_payment', 'preparing', 'ready_for_pickup', 'completed', 'cancelled'], true)) {
            $orderQuery->where('status', $orderStatus);
        } else {
            $orderStatus = 'all';
        }

        if ($search !== '') {
            $orderQuery->where(function ($q) use ($search): void {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('buyer_name', 'like', "%{$search}%")
                    ->orWhere('buyer_phone', 'like', "%{$search}%");
            });
        }

        $orders = $orderQuery
            ->paginate(15, ['*'], 'orders_page')
            ->withQueryString()
            ->through(fn (Order $order) => [
                'id' => (int) $order->id,
                'orderNumber' => $order->order_number,
                'buyerName' => $order->buyer_name,
                'buyerPhone' => $order->buyer_phone,
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'paymentMethod' => $order->payment_method,
                'total' => (float) $order->total,
                'amountPaid' => round((float) ($order->payment_total ?? $order->total) + (float) $order->payment_fee, 2),
                'payoutBreakdown' => $order->payment_method === 'paystack'
                    ? $reconciliation->orderBreakdown($order, $commissionRate)
                    : null,
                'fulfillmentType' => $order->fulfillment_type,
                'pickupLocation' => $order->pickup_location,
                'hasPickupCode' => $order->fulfillment_type === 'campus_pickup' && filled($order->pickup_code),
                'pickupVerifiedAt' => $order->pickup_verified_at?->toIso8601String(),
                'createdAt' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->product_name,
                    'variantName' => $item->variant_name,
                    'quantity' => (int) $item->quantity,
                    'lineTotal' => (float) $item->line_total,
                ])->values(),
            ]);

        $ordersBase = $user->standaloneOrders();
        $orderStats = [
            'total' => (clone $ordersBase)->count(),
            'pending' => (clone $ordersBase)->whereIn('status', ['pending', 'awaiting_payment', 'preparing', 'ready_for_pickup'])->count(),
            'completed' => (clone $ordersBase)->where('status', 'completed')->count(),
        ];

        $bookings = ServiceBooking::with('product:id,name,service_duration_minutes')
            ->whereNull('store_id')
            ->where('seller_user_id', $user->id)
            ->latest()
            ->take(30)
            ->get()
            ->map(fn (ServiceBooking $b) => [
                'id' => (int) $b->id,
                'productName' => $b->product?->name ?? 'Service',
                'durationMinutes' => $b->product?->service_duration_minutes !== null ? (int) $b->product->service_duration_minutes : null,
                'buyerName' => $b->buyer_name,
                'buyerPhone' => $b->buyer_phone,
                'buyerEmail' => $b->buyer_email,
                'scheduledDate' => $b->scheduled_date?->toDateString(),
                'timeSlot' => $b->time_slot,
                'locationNote' => $b->location_note,
                'customRequirements' => $b->custom_requirements,
                'status' => $b->status,
                'sellerNote' => $b->seller_note,
            ])->values();

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'orders',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'orders' => $orders,
            'bookings' => $bookings,
            'orderStats' => $orderStats,
            'search' => $search,
            'orderStatusFilter' => $orderStatus,
        ]);
    }

    public function payouts(
        Request $request,
        PaystackService $paystack,
        PayoutReconciliationService $reconciliation,
    ): Response|RedirectResponse|JsonResponse {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'payouts',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'payoutSummary' => $reconciliation->forStandaloneSeller($user),
        ]);
    }

    public function verification(Request $request, PaystackService $paystack): Response|RedirectResponse|JsonResponse
    {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();
        $latestVerification = StoreVerificationRequest::query()
            ->whereNull('store_id')
            ->where('user_id', $user->id)
            ->latest()
            ->first();

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'verification',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'verification' => array_merge([
                'status' => $user->isDirectVerificationExpired() && $user->direct_verification_status === 'verified'
                    ? 'expired'
                    : ($user->direct_verification_status ?: 'unverified'),
                'verified' => $user->isDirectVerified(),
                'eligible' => $user->hasActiveDirectPlusPlan() || $user->isAdmin(),
                'note' => $user->direct_verification_note,
                'verifiedAt' => $user->direct_verified_at?->toIso8601String(),
                'expiresAt' => $user->direct_verification_expires_at?->toIso8601String(),
                'isExpired' => $user->direct_verification_status === 'expired' || $user->isDirectVerificationExpired(),
                'defaultMatric' => $user->student_id ?? '',
                'studentEmailDomains' => config('campus.student_email_domains', ['stu.cu.edu.ng']),
                'documentTypes' => StoreVerificationRequest::DOCUMENT_TYPES,
                'latestRequest' => $latestVerification ? [
                    'id' => (int) $latestVerification->id,
                    'method' => $latestVerification->method,
                    'status' => $latestVerification->status,
                    'studentEmail' => $latestVerification->student_email,
                    'documentType' => $latestVerification->document_type,
                    'reviewNote' => $latestVerification->review_note,
                    'createdAt' => $latestVerification->created_at?->toIso8601String(),
                ] : null,
            ], UploadLimits::verificationProps()),
        ]);
    }

    public function settings(Request $request, PaystackService $paystack): Response|RedirectResponse|JsonResponse
    {
        if ($guard = $this->guardDirectPlus($request)) {
            return $guard;
        }

        $user = $request->user();
        $paystackBanks = [];
        if ($paystack->isConfigured()) {
            try {
                $paystackBanks = $paystack->banks();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return Inertia::render('DirectAdmin/Workspace', [
            'section' => 'settings',
            'directWorkspace' => $this->workspaceProps($user, $paystack),
            'campusZones' => Store::CAMPUS_ZONES,
            'paystackConfigured' => $paystack->isConfigured(),
            'paystackBanks' => $paystackBanks,
            'sellerSettings' => [
                'phone' => $user->phone,
                'whatsappNumber' => $user->whatsapp_number,
                'acceptsWhatsappOrders' => (bool) ($user->accepts_whatsapp_orders ?? true),
                'telegramHandle' => $user->telegram_handle,
                'instagramHandle' => $user->instagram_handle,
                'snapchatHandle' => $user->snapchat_handle,
                'tiktokHandle' => $user->tiktok_handle,
                'acceptsOnlinePayment' => (bool) ($user->accepts_online_payment ?? true),
                'campusZone' => $user->campus_zone,
                'offersPickup' => (bool) ($user->offers_pickup ?? true),
                'pickupLocation' => $user->pickup_location,
                'subaccountConnected' => filled($user->effectivePaystackSubaccountCode()),
                'bankName' => $user->bank_name,
                'payoutAccountName' => $user->account_name,
                'payoutAccountLastFour' => $user->account_number ? substr((string) $user->account_number, -4) : null,
            ],
        ]);
    }

    private function guardDirectPlus(Request $request): RedirectResponse|JsonResponse|null
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->isAdmin()) {
            if (
                $user->hasTwoFactorEnabled()
                && (int) $request->session()->get('admin_2fa_verified_user_id') !== (int) $user->id
            ) {
                return $request->expectsJson()
                    ? response()->json(['message' => 'Two-factor authentication is required.'], 403)
                    : redirect()->route('admin.2fa.show');
            }

            return null;
        }

        if ($user->role !== 'vendor' && $user->role !== 'customer') {
            abort(403);
        }

        if ($user->role === 'vendor' && $user->hasActiveDirectPlusPlan()) {
            return null;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'An active Direct Plus subscription is required to access Direct Plus Seller Admin.',
            ], 403);
        }

        return redirect()->route('seller-plan.show', ['mode' => 'direct', 'from' => 'sell'])
            ->with('status', 'Upgrade to Direct Plus (₦' . number_format((int) config('paystack.direct_plus_plan_price', 3000)) . '/mo) to unlock the dedicated Direct Plus Seller Admin workspace.');
    }

    /**
     * @return array<string, mixed>
     */
    private function workspaceProps(User $user, PaystackService $paystack): array
    {
        $inGrace = $user->isInDirectGracePeriod();
        $grace = $inGrace && $user->direct_subscription_grace_ends_at ? [
            'endsAt' => $user->direct_subscription_grace_ends_at->toIso8601String(),
            'daysRemaining' => max(1, (int) ceil(now()->diffInSeconds($user->direct_subscription_grace_ends_at, false) / 86400)),
        ] : null;

        $productsCount = Product::query()->availableAsStandaloneForSeller($user->id)->count();
        $ordersCount = $user->standaloneOrders()->count();

        return [
            'sellerName' => $user->name,
            'sellerEmail' => $user->email,
            'commissionPercentage' => $paystack->noShopCommissionPercentage($user),
            'freeCommissionPercentage' => $paystack->directCommissionPercentageForTier('free'),
            'freeListingLimit' => max(1, (int) config('paystack.direct_free_product_limit', 10)),
            'plusPrice' => (int) config('paystack.direct_plus_plan_price', 3000),
            'productsCount' => $productsCount,
            'ordersCount' => $ordersCount,
            'verified' => $user->isDirectVerified(),
            'verificationStatus' => $user->direct_verification_status ?: 'unverified',
            'hasShopAccess' => $user->hasActiveShopPlan() && $user->stores()->where('is_demo', false)->whereNull('locked_at')->exists(),
            'hasLockedStore' => $user->stores()->where('is_demo', false)->whereNotNull('locked_at')->exists(),
            'nextPaymentAt' => $user->direct_paystack_subscription_next_payment_at?->toIso8601String(),
            'grace' => $grace,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesProducts;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\NotificationDispatcher;
use App\Services\PayoutReconciliationService;
use App\Services\PaystackService;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StandaloneSellingController extends Controller
{
    use ManagesProducts;

    public function index(
        Request $request,
        PaystackService $paystack,
        PayoutReconciliationService $reconciliation,
    ): Response|RedirectResponse {
        $user = $request->user();
        if ($user->role !== 'vendor') {
            return redirect()->route('selling-options.show');
        }

        $paystackBanks = [];
        if ($paystack->isConfigured()) {
            try {
                $paystackBanks = $paystack->banks();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $search = trim((string) $request->query('q', ''));
        $productStatus = trim((string) $request->query('product_status', 'all'));
        $orderStatus = trim((string) $request->query('order_status', 'all'));

        $totalProductsCount = Product::query()
            ->availableAsStandaloneForSeller($user->id)
            ->count();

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
            ->paginate(12, ['*'], 'products_page')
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

        $orderQuery = $user->standaloneOrders()
            ->with('items')
            ->latest();

        if (in_array($orderStatus, ['pending', 'confirmed', 'ready', 'completed', 'cancelled'], true)) {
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
            ->paginate(12, ['*'], 'orders_page')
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
                'amountPaid' => round((float) ($order->payment_total ?? $order->total), 2),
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

        $limit = $user->directListingLimit();
        $directTier = $user->effectiveDirectTier();
        $directInGrace = $user->isInDirectGracePeriod();
        $directGrace = $directInGrace && $user->direct_subscription_grace_ends_at ? [
            'endsAt' => $user->direct_subscription_grace_ends_at->toIso8601String(),
            'daysRemaining' => max(1, (int) ceil(now()->diffInSeconds($user->direct_subscription_grace_ends_at, false) / 86400)),
        ] : null;
        $lockedStores = $user->stores()
            ->where('is_demo', false)
            ->whereNotNull('locked_at')
            ->get(['id', 'name', 'slug', 'archived_pro_design'])
            ->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'hasArchivedProDesign' => is_array($store->archived_pro_design) && $store->archived_pro_design !== [],
            ])->values();

        $latestVerification = StoreVerificationRequest::query()
            ->whereNull('store_id')
            ->where('user_id', $user->id)
            ->latest()
            ->first();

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

        return Inertia::render('Selling/Index', [
            'products' => $products,
            'orders' => $orders,
            'bookings' => $bookings,
            'totalProductsCount' => $totalProductsCount,
            'search' => $search,
            'productStatusFilter' => $productStatus,
            'orderStatusFilter' => $orderStatus,
            'listingLimit' => $limit,
            'canUsePreorder' => $user->hasActiveDirectPlusPlan() || $user->isAdmin(),
            'canUseQrCodes' => $user->hasActiveDirectPlusPlan() || $user->isAdmin(),
            'commissionPercentage' => $paystack->noShopCommissionPercentage($user),
            'directPlan' => [
                'tier' => $directTier,
                'freeListingLimit' => max(1, (int) config('paystack.direct_free_product_limit', 10)),
                'freeCommissionPercentage' => $paystack->directCommissionPercentageForTier('free'),
                'plusCommissionPercentage' => $paystack->directCommissionPercentageForTier('plus'),
                'plusPrice' => (int) config('paystack.direct_plus_plan_price', 3000),
                'plusAvailable' => $paystack->isDirectPlusCheckoutAvailable(),
                'verificationStatus' => $user->isDirectVerificationExpired() && $user->direct_verification_status === 'verified'
                    ? 'expired'
                    : ($user->direct_verification_status ?: 'unverified'),
                'verified' => $user->isDirectVerified(),
                'grace' => $directGrace,
            ],
            'verification' => array_merge([
                'status' => $user->isDirectVerificationExpired() && $user->direct_verification_status === 'verified'
                    ? 'expired'
                    : ($user->direct_verification_status ?: 'unverified'),
                'verified' => $user->isDirectVerified(),
                'eligible' => $user->hasActiveDirectPlusPlan(),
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
            'categories' => Store::CATEGORIES,
            'campusZones' => Store::CAMPUS_ZONES,
            'hasShopAccess' => $user->hasActiveShopPlan() && $user->stores()->where('is_demo', false)->whereNull('locked_at')->exists(),
            'lockedStores' => $lockedStores,
            'paystackConfigured' => $paystack->isConfigured(),
            'paystackBanks' => $paystackBanks,
            'payoutSummary' => $reconciliation->forStandaloneSeller($user),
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

    public function qrCodes(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->role !== 'vendor') {
            return redirect()->route('selling-options.show');
        }

        $canUseQrCodes = $user->hasActiveDirectPlusPlan() || $user->hasActiveProPlan() || $user->isAdmin();
        $search = trim((string) $request->query('q', ''));
        $productStatus = trim((string) $request->query('product_status', 'all'));

        $baseQuery = Product::query()->availableAsStandaloneForSeller($user->id);
        $totalProducts = (clone $baseQuery)->count();
        $activeProducts = (clone $baseQuery)->where('is_active', true)->count();

        if (! $canUseQrCodes) {
            return Inertia::render('Selling/QrCodes', [
                'canUseQrCodes' => false,
                'products' => new LengthAwarePaginator([], 0, 12, 1, ['path' => $request->url()]),
                'search' => $search,
                'productStatusFilter' => $productStatus,
                'stats' => [
                    'total' => $totalProducts,
                    'active' => $activeProducts,
                ],
                'isPlusTier' => false,
            ]);
        }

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

        return Inertia::render('Selling/QrCodes', [
            'canUseQrCodes' => true,
            'products' => $products,
            'search' => $search,
            'productStatusFilter' => $productStatus,
            'stats' => [
                'total' => $totalProducts,
                'active' => $activeProducts,
            ],
            'isPlusTier' => $user->hasActiveDirectPlusPlan(),
        ]);
    }

    public function updateSettings(Request $request, PaystackService $paystack): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->role === 'vendor', 403);

        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'accepts_whatsapp_orders' => ['nullable', 'boolean'],
            'telegram_handle' => ['nullable', 'string', 'max:60'],
            'instagram_handle' => ['nullable', 'string', 'max:60'],
            'snapchat_handle' => ['nullable', 'string', 'max:60'],
            'tiktok_handle' => ['nullable', 'string', 'max:60'],
            'accepts_online_payment' => ['nullable', 'boolean'],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'offers_pickup' => ['nullable', 'boolean'],
            'pickup_location' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'bank_code' => ['nullable', 'string', 'max:40'],
            'account_number' => ['nullable', 'digits:10'],
        ]);

        $bankCode = trim((string) ($validated['bank_code'] ?? ''));
        $accountNumber = trim((string) ($validated['account_number'] ?? ''));

        $payoutUpdates = [];
        if ($bankCode !== '' || $accountNumber !== '') {
            if ($bankCode === '' || $accountNumber === '') {
                throw ValidationException::withMessages([
                    'account_number' => 'Select a payout bank and enter your 10-digit account number.',
                ]);
            }

            if (! $paystack->isConfigured()) {
                throw ValidationException::withMessages([
                    'bank_code' => 'Paystack is not configured on the server yet.',
                ]);
            }

            try {
                $banks = collect($paystack->banks())->keyBy('code');
                if (! $banks->has($bankCode)) {
                    throw ValidationException::withMessages([
                        'bank_code' => 'Select a supported Nigerian bank from the list.',
                    ]);
                }

                $resolved = $paystack->resolveAccount($accountNumber, $bankCode);
                $accountName = trim((string) ($resolved['account_name'] ?? ''));
                if ($accountName === '') {
                    throw ValidationException::withMessages([
                        'account_number' => 'Paystack could not verify that account number.',
                    ]);
                }

                $subaccount = filled($user->paystack_subaccount_code)
                    ? $paystack->updateSubaccountForUser($user, (string) $user->paystack_subaccount_code, $bankCode, $accountNumber)
                    : $paystack->createSubaccountForUser($user, $bankCode, $accountNumber);

                $subaccountCode = $subaccount['subaccount_code'] ?? $user->paystack_subaccount_code;
                if (blank($subaccountCode)) {
                    throw new \RuntimeException('Missing Paystack subaccount code.');
                }

                $payoutUpdates = [
                    'bank_code' => $bankCode,
                    'bank_name' => (string) ($banks[$bankCode]['name'] ?? $user->bank_name ?? 'Bank'),
                    'account_number' => $accountNumber,
                    'account_name' => $accountName,
                    'paystack_subaccount_code' => $subaccountCode,
                ];
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                report($exception);

                throw ValidationException::withMessages([
                    'account_number' => 'Paystack could not verify those payout details right now. Check the bank and account number.',
                ]);
            }
        }

        $user->update(array_merge([
            'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
            'accepts_whatsapp_orders' => $request->boolean('accepts_whatsapp_orders', true),
            'telegram_handle' => filled($validated['telegram_handle'] ?? null) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null,
            'instagram_handle' => filled($validated['instagram_handle'] ?? null) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null,
            'snapchat_handle' => filled($validated['snapchat_handle'] ?? null) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null,
            'tiktok_handle' => filled($validated['tiktok_handle'] ?? null) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null,
            'accepts_online_payment' => $request->boolean('accepts_online_payment', true),
            'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
            'offers_pickup' => $request->boolean('offers_pickup', true),
            'pickup_location' => ($validated['pickup_location'] ?? null) ?: (($validated['campus_zone'] ?? null) ?: null),
        ], $payoutUpdates));

        return $this->redirectAfterMutation($request, 'Direct seller contact & payout settings updated.');
    }

    public function submitVerification(
        Request $request,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->role === 'vendor', 403);

        if (! $user->isAdmin() && ! $user->hasActiveDirectPlusPlan()) {
            throw ValidationException::withMessages([
                'verification' => 'Upgrade to Direct Plus before verifying your seller identity.',
            ]);
        }

        UploadLimits::guardIncomingVerificationUpload($request);

        $maxKb = UploadLimits::effectiveMaxKilobytes();
        $validated = $request->validate([
            'method' => ['required', Rule::in(['student_email', 'document'])],
            'student_email' => ['nullable', 'email', 'max:255'],
            'document_type' => ['nullable', Rule::in(array_keys(StoreVerificationRequest::DOCUMENT_TYPES))],
            'matric_number' => ['nullable', 'string', 'max:60'],
            'document' => ['nullable', 'file', 'mimes:jpg,jpeg,jfif,png,webp,pdf', "max:{$maxKb}"],
            'selfie' => ['nullable', 'file', 'mimes:jpg,jpeg,jfif,png,webp', "max:{$maxKb}"],
        ], UploadLimits::verificationMessages());

        if ($validated['method'] === 'student_email') {
            $studentEmail = strtolower(trim((string) ($validated['student_email'] ?? '')));
            $domains = config('campus.student_email_domains', ['stu.cu.edu.ng']);
            $emailDomain = Str::after($studentEmail, '@');

            if ($studentEmail === '' || ! str_contains($studentEmail, '@') || ! in_array($emailDomain, $domains, true)) {
                $allowedList = implode(', ', array_map(fn (string $d) => '@' . $d, $domains));
                throw ValidationException::withMessages([
                    'student_email' => "Enter a valid Covenant University student email ({$allowedList}).",
                ]);
            }

            $rawToken = Str::random(64);
            $ttlHours = max(1, (int) config('campus.verification_token_ttl_hours', 24));

            StoreVerificationRequest::whereNull('store_id')
                ->where('user_id', $user->id)
                ->where('status', 'pending')
                ->update(['status' => 'superseded']);

            $verification = StoreVerificationRequest::create([
                'store_id' => null,
                'user_id' => $user->id,
                'method' => 'student_email',
                'student_email' => $studentEmail,
                'verification_token_hash' => hash('sha256', $rawToken),
                'token_expires_at' => now()->addHours($ttlHours),
                'status' => 'pending',
            ]);

            $confirmUrl = route('seller-verification.confirm', [
                'verificationRequest' => $verification->id,
                'token' => $rawToken,
            ]);

            $notifications->sendDirectSellerVerificationEmail($user, $studentEmail, $confirmUrl);
            $notifications->notifyVerificationSubmitted($user, null, 'student_email');

            $user->forceFill([
                'direct_verification_status' => 'pending',
                'direct_verification_note' => "Verification link sent to {$studentEmail}.",
            ])->save();

            return $this->redirectAfterMutation($request, "Verification link sent to {$studentEmail}. Open the link in your inbox to activate your Verified Direct Seller badge.");
        }

        if (! $request->hasFile('document')) {
            throw ValidationException::withMessages([
                'document' => 'Upload a valid student ID, course form, admission letter, or school fees receipt.',
            ]);
        }

        $documentType = $validated['document_type'] ?: 'student_id';
        $documentPath = $request->file('document')->store('verifications/direct/' . $user->id, 'local');
        $selfiePath = $request->hasFile('selfie')
            ? $request->file('selfie')->store('verifications/direct/' . $user->id, 'local')
            : null;

        try {
            StoreVerificationRequest::whereNull('store_id')
                ->where('user_id', $user->id)
                ->where('status', 'pending')
                ->update(['status' => 'superseded']);

            StoreVerificationRequest::create([
                'store_id' => null,
                'user_id' => $user->id,
                'method' => 'document',
                'document_type' => $documentType,
                'document_path' => $documentPath,
                'selfie_path' => $selfiePath,
                'matric_number' => filled($validated['matric_number'] ?? null) ? trim((string) $validated['matric_number']) : null,
                'status' => 'pending',
            ]);

            if (filled($validated['matric_number'] ?? null) && blank($user->student_id)) {
                $user->student_id = trim((string) $validated['matric_number']);
            }
            $user->direct_verification_status = 'pending';
            $user->direct_verification_note = 'Student document submitted for platform admin verification.';
            $user->save();
        } catch (Throwable $exception) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete(array_filter([$documentPath, $selfiePath]));
            throw $exception;
        }

        $notifications->notifyVerificationSubmitted($user, null, 'document');

        return $this->redirectAfterMutation($request, 'Your student document has been sent to the platform admin for Direct Seller verification.');
    }

    public function storeProduct(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->role === 'vendor', 403);
        UploadLimits::guardIncomingPostSize($request, 'image', 4 * 1024 * 1024);

        $validated = $this->validateStandaloneProduct($request);
        $limit = $user->directListingLimit();

        $uploadedPaths = [];
        try {
            $product = DB::transaction(function () use ($request, $user, $validated, $limit, &$uploadedPaths): Product {
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                if ($limit !== null && Product::query()->availableAsStandaloneForSeller($user->id)->count() >= $limit) {
                    throw ValidationException::withMessages([
                        'listing_limit' => "Direct Free sellers can list up to {$limit} items. Upgrade to Direct Plus for unlimited listings, or open a Basic or Pro shop.",
                    ]);
                }

                $imagePath = $request->hasFile('image')
                    ? app(ImageUploadService::class)->store($request->file('image'), 'products', 1400)
                    : null;
                if ($imagePath) {
                    $uploadedPaths[] = $imagePath;
                }

            $specifications = $this->normalizeSpecifications($validated['specifications'] ?? null);

            $product = Product::create([
                'store_id' => null,
                'user_id' => $user->id,
                'name' => $validated['name'],
                'slug' => $this->uniqueStandaloneSlug($validated['name']),
                'category' => $validated['category'],
                'description' => $validated['description'] ?? null,
                'specifications' => $specifications !== [] ? $specifications : null,
                'useful_info' => filled($validated['useful_info'] ?? null) ? trim((string) $validated['useful_info']) : null,
                'price' => $validated['price'],
                'stock' => $validated['stock'],
                'low_stock_threshold' => (int) ($validated['low_stock_threshold'] ?? 5),
                'image_path' => $imagePath,
                'is_active' => $request->boolean('is_active', true),
                'is_service' => $request->boolean('is_service', false),
                'service_duration_minutes' => $request->boolean('is_service') ? ($validated['service_duration_minutes'] ?? 60) : null,
                'requires_booking_slot' => $request->boolean('is_service') && $request->boolean('requires_booking_slot', true),
                'is_preorder' => ($user->hasActiveDirectPlusPlan() || $user->isAdmin()) && $request->boolean('is_preorder', false),
                'preorder_date' => ($user->hasActiveDirectPlusPlan() || $user->isAdmin()) && $request->boolean('is_preorder', false)
                    ? ($validated['preorder_date'] ?? null)
                    : null,
            ]);

            $this->syncImages($request, $product, [], null, $imagePath, $uploadedPaths);
            $this->syncVariants($product, $validated['variants'] ?? null);

            return $product->load(['variants', 'images']);
        });
        } catch (\Throwable $exception) {
            $uploader = app(ImageUploadService::class);
            foreach ($uploadedPaths as $path) {
                $uploader->delete($path);
            }
            throw $exception;
        }

        if (! $request->expectsJson()) {
            return $this->redirectAfterMutation($request, 'Your standalone item is live on Campus Store.');
        }

        return response()->json(['product' => $product], 201);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $this->authorizeStandaloneProduct($request, $product);
        UploadLimits::guardIncomingPostSize($request, 'image', 4 * 1024 * 1024);
        $validated = $this->validateStandaloneProduct($request);

        $previousImagePath = $product->image_path;
        $uploadedPaths = [];
        $syncSpecs = array_key_exists('specifications', $validated)
            || $request->exists('specifications')
            || $request->boolean('sync_specifications');
        $syncVariants = array_key_exists('variants', $validated)
            || $request->boolean('sync_variants');

        try {
            $updatedProduct = DB::transaction(function () use (
                $request,
                $product,
                $validated,
                $syncSpecs,
                $syncVariants,
                &$uploadedPaths,
            ): Product {
                $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

                $imagePath = $lockedProduct->image_path;
                $newPrimaryImagePath = null;
                if ($request->hasFile('image')) {
                    $newPrimaryImagePath = app(ImageUploadService::class)->store($request->file('image'), 'products', 1400);
                    $uploadedPaths[] = $newPrimaryImagePath;
                    $imagePath = $newPrimaryImagePath;
                }

                $specifications = $syncSpecs
                    ? $this->normalizeSpecifications($validated['specifications'] ?? [])
                    : $lockedProduct->specifications;

                $isHiddenByAdmin = $lockedProduct->moderation_status === 'hidden';
                $threshold = (int) ($validated['low_stock_threshold'] ?? $lockedProduct->low_stock_threshold ?? 5);
                $lockedProduct->update([
                    'name' => $validated['name'],
                    'category' => $validated['category'],
                    'description' => $validated['description'] ?? null,
                    'specifications' => is_array($specifications) && $specifications !== [] ? $specifications : null,
                    'useful_info' => $request->exists('useful_info')
                        ? (filled($validated['useful_info'] ?? null) ? trim((string) $validated['useful_info']) : null)
                        : $lockedProduct->useful_info,
                    'price' => $validated['price'],
                    'stock' => $validated['stock'],
                    'low_stock_threshold' => $threshold,
                    'low_stock_alerted_at' => (int) $validated['stock'] > $threshold ? null : $lockedProduct->low_stock_alerted_at,
                    'image_path' => $imagePath,
                    'is_active' => $isHiddenByAdmin ? false : $request->boolean('is_active'),
                    'is_service' => $request->boolean('is_service', false),
                    'service_duration_minutes' => $request->boolean('is_service') ? ($validated['service_duration_minutes'] ?? $lockedProduct->service_duration_minutes ?? 60) : null,
                    'requires_booking_slot' => $request->boolean('is_service') && $request->boolean('requires_booking_slot', true),
                    'is_preorder' => ($request->user()->hasActiveDirectPlusPlan() || $request->user()->isAdmin()) ? $request->boolean('is_preorder', false) : $lockedProduct->is_preorder,
                    'preorder_date' => ($request->user()->hasActiveDirectPlusPlan() || $request->user()->isAdmin())
                        ? ($request->boolean('is_preorder', false) ? ($validated['preorder_date'] ?? null) : null)
                        : $lockedProduct->preorder_date,
                ]);

                $this->syncImages(
                    $request,
                    $lockedProduct,
                    $validated['remove_image_ids'] ?? [],
                    $validated['primary_image_id'] ?? null,
                    $newPrimaryImagePath,
                    $uploadedPaths,
                );
                if ($syncVariants) {
                    $this->syncVariants($lockedProduct, $validated['variants'] ?? []);
                }

                return $lockedProduct->fresh();
            });
        } catch (\Throwable $exception) {
            $uploader = app(ImageUploadService::class);
            foreach ($uploadedPaths as $path) {
                $uploader->delete($path);
            }
            throw $exception;
        }

        if (
            $previousImagePath
            && $previousImagePath !== $updatedProduct->image_path
            && ! $updatedProduct->images()->where('path', $previousImagePath)->exists()
        ) {
            app(ImageUploadService::class)->delete($previousImagePath);
        }

        if (! $request->expectsJson()) {
            return $this->redirectAfterMutation($request, 'Item updated.');
        }

        return response()->json(['product' => $updatedProduct->load(['variants', 'images'])]);
    }

    public function toggleProduct(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $this->authorizeStandaloneProduct($request, $product);

        if (! $product->is_active && $product->moderation_status === 'hidden') {
            throw ValidationException::withMessages([
                'product' => 'This listing was hidden by a platform moderator and cannot be reactivated until reviewed.',
            ]);
        }

        $product->update(['is_active' => ! $product->is_active]);

        if (! $request->expectsJson()) {
            return $this->redirectAfterMutation($request, $product->is_active ? 'Item is now active.' : 'Item has been paused.');
        }

        return response()->json(['active' => (bool) $product->is_active]);
    }

    public function destroyProduct(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $this->authorizeStandaloneProduct($request, $product);

        $outcome = DB::transaction(function () use ($product): array {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($locked->orderItems()->exists() || $locked->bookings()->exists()) {
                $reason = $locked->orderItems()->exists() ? 'order history' : 'service booking history';
                $locked->update(['is_active' => false]);

                return ['archived' => true, 'reason' => $reason, 'files' => []];
            }

            $files = array_values(array_filter(array_merge(
                [$locked->image_path],
                $locked->images()->pluck('path')->all(),
            )));
            $locked->delete();

            return ['archived' => false, 'reason' => null, 'files' => $files];
        });

        if ($outcome['archived']) {
            $msg = "This item has {$outcome['reason']}, so it was archived instead of deleted.";
            if (! $request->expectsJson()) {
                return $this->redirectAfterMutation($request, $msg);
            }

            return response()->json(['message' => $msg, 'archived' => true]);
        }

        $uploader = app(ImageUploadService::class);
        foreach ($outcome['files'] as $path) {
            $uploader->delete($path);
        }

        if (! $request->expectsJson()) {
            return $this->redirectAfterMutation($request, 'Item deleted.');
        }

        return response()->json(['message' => 'Item deleted.']);
    }

    public function updateOrderStatus(
        Request $request,
        Order $order,
        NotificationDispatcher $notifications,
    ): RedirectResponse|JsonResponse {
        abort_unless($request->user()->isAdmin() || ($order->store_id === null && $order->seller_user_id === $request->user()->id), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'ready_for_pickup', 'completed', 'cancelled'])],
            'pickup_code' => ['nullable', 'string', 'max:12'],
        ]);

        if (! in_array($order->payment_status, ['contact_pending', 'paid'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Only confirmed orders can be updated for fulfillment.',
            ]);
        }

        if ($validated['status'] === 'cancelled' && $order->payment_status === 'paid') {
            throw ValidationException::withMessages([
                'status' => 'Paid orders cannot be cancelled here. Approve a refund request or contact support.',
            ]);
        }

        $updates = ['status' => $validated['status']];
        $enteredCode = trim((string) ($validated['pickup_code'] ?? ''));
        if (
            $validated['status'] === 'completed'
            && $enteredCode !== ''
            && $order->fulfillment_type === 'campus_pickup'
            && filled($order->pickup_code)
        ) {
            $normalizedCode = preg_replace('/\D+/', '', $enteredCode) ?? '';
            if (! hash_equals((string) $order->pickup_code, $normalizedCode)) {
                throw ValidationException::withMessages([
                    'pickup_code' => 'Pickup confirmation code does not match this order. Leave blank to complete without code.',
                ]);
            }
            $updates['pickup_verified_at'] = now();
        }

        $order->update($updates);
        $notifications->notifyOrderStatusChanged($order);

        if (! $request->expectsJson()) {
            return $this->redirectAfterMutation($request, "Order #{$order->order_number} updated.");
        }

        return response()->json(['status' => $order->status]);
    }

    public function updateBookingStatus(
        Request $request,
        ServiceBooking $booking,
        NotificationDispatcher $notifications,
    ): RedirectResponse|JsonResponse {
        abort_unless($request->user()->isAdmin() || ($booking->store_id === null && (int) $booking->seller_user_id === (int) $request->user()->id), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['requested', 'confirmed', 'completed', 'cancelled'])],
            'seller_note' => ['nullable', 'string', 'max:500'],
        ]);

        $booking->update([
            'status' => $validated['status'],
            'seller_note' => array_key_exists('seller_note', $validated) ? $validated['seller_note'] : $booking->seller_note,
        ]);

        $notifications->notifyBookingStatus($booking);

        if (! $request->expectsJson()) {
            return $this->redirectAfterMutation($request, "Booking updated to {$booking->status}.");
        }

        return response()->json(['booking' => $booking]);
    }

    private function authorizeStandaloneProduct(Request $request, Product $product): void
    {
        $user = $request->user();
        $isDirectOwner = $product->store_id === null && (int) $product->user_id === (int) $user?->id;
        $store = $product->store_id !== null ? ($product->relationLoaded('store') ? $product->store : $product->store()->first()) : null;
        $isStandaloneStoreOwner = $store !== null
            && ! $store->is_demo
            && $store->suspended_at === null
            && ($store->locked_at !== null || $store->status === 'draft')
            && (int) $store->user_id === (int) $user?->id;

        abort_unless(
            $user?->isAdmin() || ($user?->role === 'vendor' && ($isDirectOwner || $isStandaloneStoreOwner)),
            403
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validateStandaloneProduct(Request $request): array
    {
        $canPreorder = $request->user()->hasActiveDirectPlusPlan() || $request->user()->isAdmin();
        if (! $canPreorder && $request->boolean('is_preorder')) {
            throw ValidationException::withMessages([
                'is_preorder' => 'Upgrade to Direct Plus to list items for pre-order with release dates.',
            ]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', Rule::in(Store::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:1000'],
            'specifications' => ['nullable', 'array', 'max:25'],
            'specifications.*.label' => ['nullable', 'string', 'max:60'],
            'specifications.*.value' => ['nullable', 'string', 'max:180'],
            'useful_info' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => ['integer'],
            'primary_image_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
            'is_service' => ['nullable', 'boolean'],
            'service_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'requires_booking_slot' => ['nullable', 'boolean'],
            'is_preorder' => ['nullable', 'boolean'],
            'preorder_date' => ['nullable', 'date'],
            'variants' => ['nullable', 'array', 'max:40'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.size' => ['nullable', 'string', 'max:60'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:9999999.99'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function uniqueStandaloneSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $counter = 2;

        while (Product::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function redirectAfterMutation(Request $request, string $status): RedirectResponse
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer !== '' && str_contains($referer, '/direct-admin')) {
            return back()->with('status', $status);
        }

        return redirect()->route('sell.index')->with('status', $status);
    }
}


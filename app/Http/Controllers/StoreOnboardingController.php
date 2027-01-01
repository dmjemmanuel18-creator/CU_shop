<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Product;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Services\ImageUploadService;
use App\Services\PaystackService;
use App\Services\SellerSubscriptionLifecycleService;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class StoreOnboardingController extends Controller
{
    public function create(Request $request, PaystackService $paystack)
    {
        $user = $request->user();
        if (! $user->isAdmin() && in_array($user->role, ['vendor', 'customer'], true) && ! $user->hasActiveShopPlan()) {
            return redirect()->route('seller-plan.show', ['from' => 'signup']);
        }
        $draft = $user->stores()->where('status', 'draft')->latest()->first();
        $canStartSetup = $request->session()->get('shop_setup_available') === true
            && (! $user->stores()->exists() || $request->boolean('new'));
        $canAddAnotherStore = $request->boolean('new') && $user->role === 'vendor';

        $canFinishDraft = $draft !== null && $user->hasActiveShopPlan();
        abort_unless(
            $user->isAdmin()
            || $canFinishDraft
            || ($user->role === 'vendor' && ($canStartSetup || $canAddAnotherStore)),
            403,
        );

        $paystackBanks = [];
        if ($paystack->isConfigured()) {
            try {
                $paystackBanks = $paystack->banks();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return Inertia::render('Stores/Create', [
            'storeCategories' => Store::CATEGORIES,
            'businessTypes' => Store::BUSINESS_TYPES,
            'proPlan' => $this->hasActivePro($user),
            'layoutStyles' => Store::LAYOUT_STYLES,
            'campusZones' => Store::CAMPUS_ZONES,
            'prepTimes' => Store::PREP_TIMES,
            'bannerStyles' => Store::BANNER_STYLES,
            'paystackAvailable' => $paystack->isConfigured(),
            'paystackBanks' => $paystackBanks,
            'platformCommissionPercentage' => $paystack->commissionPercentageForTier($this->hasActivePro($user) ? 'paid' : 'basic'),
            'draftStore' => $draft ? [
                'name' => $draft->name,
                'slug' => $draft->slug,
                'tagline' => $draft->tagline,
                'bio' => $draft->bio,
                'category' => $draft->category,
                'businessType' => $draft->business_type,
                'subcategories' => $draft->subcategories ?? [],
                'accentColor' => $draft->accent_color,
                'bannerStyle' => $draft->banner_style,
                'layoutStyle' => $draft->layout_style,
                'announcementBanner' => $draft->announcement_banner,
                'logoUrl' => $draft->logo_url,
                'coverImageUrl' => $draft->cover_image_url,
                'landingCardImageUrl' => $draft->landing_card_image_url,
                'whatsappNumber' => $draft->whatsapp_number,
                'telegramHandle' => $draft->telegram_handle,
                'snapchatHandle' => $draft->snapchat_handle,
                'instagramHandle' => $draft->instagram_handle,
                'tiktokHandle' => $draft->tiktok_handle,
                'campusZone' => $this->campusHall($draft->campus_zone),
                'pickupLocation' => $this->campusHall($draft->pickup_location),
                'deliveryZones' => $draft->delivery_zones ?? [],
                'offersPickup' => $draft->offers_pickup,
                'offersDelivery' => $draft->offers_delivery,
                'prepOrDeliveryTime' => $draft->prep_or_delivery_time,
                'operatingHours' => $draft->operating_hours ?? [],
                'returnPolicy' => $draft->return_policy,
                'orderInstructions' => $draft->order_instructions,
                'matricNumber' => $draft->matric_number,
                'hallOfResidence' => $draft->hall_of_residence,
                'acceptsOnlinePayment' => $draft->accepts_online_payment,
                'bankCode' => $draft->bank_code,
                'bankName' => $draft->bank_name,
                'payoutAccountName' => $draft->account_name,
                'payoutAccountLastFour' => $draft->account_number ? substr($draft->account_number, -4) : null,
            ] : null,
            'prefillDefaults' => $draft === null ? [
                'whatsappNumber' => $user->whatsapp_number ?: $user->phone,
                'telegramHandle' => $user->telegram_handle,
                'snapchatHandle' => $user->snapchat_handle,
                'instagramHandle' => $user->instagram_handle,
                'tiktokHandle' => $user->tiktok_handle,
                'campusZone' => $this->campusHall($user->campus_zone),
                'pickupLocation' => $this->campusHall($user->pickup_location),
                'offersPickup' => (bool) $user->offers_pickup,
                'matricNumber' => $user->student_id,
                'acceptsOnlinePayment' => (bool) $user->accepts_online_payment,
                'bankCode' => $user->bank_code,
                'bankName' => $user->bank_name,
                'payoutAccountName' => $user->account_name,
                'payoutAccountLastFour' => $user->account_number ? substr($user->account_number, -4) : null,
            ] : null,
        ]);
    }

    public function checkSlug(Request $request): JsonResponse
    {
        $slug = Str::slug((string) $request->query('slug', ''));
        $isValid = $slug !== ''
            && strlen($slug) >= 3
            && strlen($slug) <= 60
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1
            && ! in_array($slug, Store::RESERVED_SLUGS, true);

        $ownDraft = $request->user()->stores()
            ->where('status', 'draft')
            ->where('slug', $slug)
            ->exists();

        $available = $isValid && ($ownDraft || ! Store::where('slug', $slug)->exists());

        return response()->json([
            'slug' => $slug,
            'valid' => $isValid,
            'available' => $available,
            'message' => ! $isValid
                ? 'Use 3 - 60 letters, numbers, and hyphens.'
                : ($available ? 'This shop URL is available.' : 'That shop URL is already taken.'),
        ]);
    }

    public function store(Request $request, PaystackService $paystack): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || in_array($user->role, ['vendor', 'customer'], true), 403);
        if (! $user->isAdmin() && ! $user->hasActiveShopPlan()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'An active Basic or Pro seller plan is required before creating a shop.'], 403)
                : redirect()->route('seller-plan.show');
        }

        $requestedStatus = $request->input('status', 'active');
        $statusWasProvided = $request->exists('status');
        $draft = $statusWasProvided
            ? $request->user()->stores()->where('status', 'draft')->latest()->first()
            : null;

        $rawHours = $request->input('operating_hours');
        if (is_array($rawHours)) {
            $normalizedHours = [];
            foreach ($rawHours as $day => $entry) {
                if (! is_array($entry)) {
                    $normalizedHours[$day] = $entry;
                    continue;
                }
                foreach (['start', 'end'] as $timeKey) {
                    if (isset($entry[$timeKey]) && is_string($entry[$timeKey]) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $entry[$timeKey]) === 1) {
                        $entry[$timeKey] = substr($entry[$timeKey], 0, 5);
                    }
                }
                $normalizedHours[$day] = $entry;
            }
            $request->merge(['operating_hours' => $normalizedHours]);
        }

        $request->merge([
            'slug' => Str::slug((string) $request->input('slug')),
        ]);

        UploadLimits::guardIncomingPostSize($request, 'logo', 5 * 1024 * 1024);

        $slugRule = Rule::unique('stores', 'slug');
        if ($draft) {
            $slugRule->ignore($draft->id);
        }

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['draft', 'active'])],
            'agreement' => $requestedStatus === 'active'
                ? ['required', 'accepted']
                : ['nullable', 'boolean'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'min:3',
                'max:60',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(Store::RESERVED_SLUGS),
                $slugRule,
            ],
            'tagline' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'category' => ['required', 'string', Rule::in(Store::CATEGORIES)],
            'business_type' => ['sometimes', 'string', Rule::in(array_keys(Store::BUSINESS_TYPES))],
            'subcategories' => ['nullable', 'array', 'max:5'],
            'subcategories.*' => ['required', 'string', 'max:60'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:2048'],
            'logo_url' => ['nullable', 'url', 'max:2048'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
            'landing_card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'landing_card_image_url' => ['nullable', 'url', 'max:2048'],
            'accent_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'banner_style' => ['sometimes', Rule::in(array_keys(Store::BANNER_STYLES))],
            'layout_style' => ['sometimes', Rule::in(array_keys(Store::LAYOUT_STYLES))],
            'announcement_banner' => ['nullable', 'string', 'max:140'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:50'],
            'snapchat_handle' => ['nullable', 'string', 'max:50'],
            'instagram_handle' => ['nullable', 'string', 'max:50'],
            'tiktok_handle' => ['nullable', 'string', 'max:50'],
            'campus_zone' => ['nullable', Rule::in(Store::CAMPUS_ZONES)],
            'pickup_location' => ['nullable', Rule::in(Store::CAMPUS_ZONES)],
            'delivery_zones' => ['nullable', 'array', 'max:30'],
            'delivery_zones.*.name' => ['required', 'string', 'max:120'],
            'delivery_zones.*.fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'offers_pickup' => ['sometimes', 'boolean'],
            'offers_delivery' => ['sometimes', 'boolean'],
            'prep_or_delivery_time' => ['nullable', Rule::in(Store::PREP_TIMES)],
            'operating_hours' => ['nullable', 'array'],
            'operating_hours.*.open' => ['required', 'boolean'],
            'operating_hours.*.start' => ['nullable', 'date_format:H:i'],
            'operating_hours.*.end' => ['nullable', 'date_format:H:i'],
            'accepts_whatsapp_orders' => ['sometimes', 'boolean'],
            'accepts_online_payment' => ['sometimes', 'boolean'],
            'bank_code' => ['nullable', 'string', 'max:20'],
            'account_number' => ['nullable', 'digits:10'],
            'return_policy' => ['nullable', 'string', 'max:3000'],
            'order_instructions' => ['nullable', 'string', 'max:1000'],
            'matric_number' => ['nullable', 'string', 'max:50'],
            'hall_of_residence' => ['nullable', 'string', 'max:100'],
        ], [
            'slug.not_in' => 'That shop URL is reserved. Please choose another slug.',
            'slug.regex' => 'Shop URLs may only contain lowercase letters, numbers, and hyphens.',
            'agreement.accepted' => 'Please confirm you are an authorized campus vendor before launching.',
        ], [
            'matric_number' => 'Matric/Reg No.',
        ]);

        $offersDelivery = $request->boolean('offers_delivery', true);
        $hasContactMethod = collect([
            $validated['whatsapp_number'] ?? null,
            $validated['telegram_handle'] ?? null,
            $validated['snapchat_handle'] ?? null,
            $validated['instagram_handle'] ?? null,
            $validated['tiktok_handle'] ?? null,
        ])->contains(fn ($value) => filled($value));
        if (! $hasContactMethod) {
            throw ValidationException::withMessages([
                'contact_method' => 'Add at least one contact method: WhatsApp, Telegram, Snapchat, Instagram, or TikTok.',
            ]);
        }

        if ($statusWasProvided && $request->boolean('offers_pickup', true) && empty($validated['pickup_location'])) {
            throw ValidationException::withMessages([
                'pickup_location' => 'Add a pickup location or turn off campus pickup.',
            ]);
        }

        if ($statusWasProvided && $offersDelivery && empty($validated['delivery_zones'])) {
            throw ValidationException::withMessages([
                'delivery_zones' => 'Add at least one delivery zone or turn off campus delivery.',
            ]);
        }

        $status = $validated['status'] ?? 'active';
        $acceptsOnlinePayment = $request->boolean('accepts_online_payment');
        $bankCode = $validated['bank_code'] ?? $draft?->bank_code ?? $user->bank_code;
        $accountNumber = filled($validated['account_number'] ?? null)
            ? $validated['account_number']
            : ($draft?->account_number ?: $user->account_number);
        $bankName = $draft?->bank_name ?: $user->bank_name;
        $accountName = $draft?->account_name ?: $user->account_name;
        $subaccountCode = $draft?->paystack_subaccount_code ?: $user->paystack_subaccount_code;

        if ($status === 'active' && $acceptsOnlinePayment) {
            if (! $paystack->isConfigured()) {
                throw ValidationException::withMessages([
                    'accepts_online_payment' => 'Online checkout is unavailable until Paystack is configured by Campus Store.',
                ]);
            }

            if (! filled($bankCode) || ! filled($accountNumber)) {
                throw ValidationException::withMessages([
                    'account_number' => 'Choose a bank and enter the 10-digit account number for Paystack payouts.',
                ]);
            }

            try {
                $bank = collect($paystack->banks())->firstWhere('code', (string) $bankCode);
                if (! $bank) {
                    throw ValidationException::withMessages([
                        'bank_code' => 'Choose a valid Nigerian bank from the list.',
                    ]);
                }

                $resolvedAccount = $paystack->resolveAccount($accountNumber, (string) $bankCode);
                $accountName = trim((string) ($resolvedAccount['account_name'] ?? ''));
                if ($accountName === '') {
                    throw ValidationException::withMessages([
                        'account_number' => 'Paystack could not verify this bank account. Check the bank and account number.',
                    ]);
                }

                $bankName = $bank['name'];
                $paystackStore = $draft ?? new Store;
                $paystackStore->name = $validated['name'];
                $paystackStore->setRelation('user', $request->user());

                $subaccount = $subaccountCode
                    ? $paystack->updateSubaccount($paystackStore, $subaccountCode, (string) $bankCode, $accountNumber)
                    : $paystack->createSubaccount($paystackStore, (string) $bankCode, $accountNumber);
                $subaccountCode = $subaccount['subaccount_code'] ?? $subaccountCode;

                if (! filled($subaccountCode)) {
                    throw new \RuntimeException('Paystack did not return a payout subaccount code.');
                }
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                report($exception);
                throw ValidationException::withMessages([
                    'accepts_online_payment' => 'Paystack could not connect this payout account. Check the details and try again.',
                ]);
            }
        }

        $proPlan = $this->hasActivePro($request->user());
        $storeData = [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'tagline' => $validated['tagline'] ?? null,
            'bio' => $validated['bio'] ?? null,
            'category' => $validated['category'],
            'business_type' => $validated['business_type'] ?? $draft?->business_type ?? 'products',
            'subcategories' => $validated['subcategories'] ?? [],
            'accent_color' => $validated['accent_color'] ?? $draft?->accent_color ?? '#059669',
            'banner_style' => $proPlan ? ($validated['banner_style'] ?? $draft?->banner_style ?? 'emerald') : 'emerald',
            'layout_style' => $proPlan ? ($validated['layout_style'] ?? $draft?->layout_style ?? 'grid') : 'grid',
            'announcement_banner' => $proPlan ? ($validated['announcement_banner'] ?? null) : null,
            'whatsapp_number' => $validated['whatsapp_number'] ?? null,
            'telegram_handle' => $validated['telegram_handle'] ?? null,
            'snapchat_handle' => $validated['snapchat_handle'] ?? null,
            'instagram_handle' => $validated['instagram_handle'] ?? null,
            'tiktok_handle' => $validated['tiktok_handle'] ?? null,
            'campus_zone' => $validated['campus_zone'] ?? null,
            'pickup_location' => $validated['pickup_location'] ?? null,
            'delivery_zones' => $validated['delivery_zones'] ?? [],
            'offers_pickup' => $request->boolean('offers_pickup', true),
            'offers_delivery' => $offersDelivery,
            'prep_or_delivery_time' => $validated['prep_or_delivery_time'] ?? null,
            'operating_hours' => $validated['operating_hours'] ?? [],
            'accepts_whatsapp_orders' => $request->boolean('accepts_whatsapp_orders', true)
                && filled($validated['whatsapp_number'] ?? null),
            'accepts_online_payment' => $acceptsOnlinePayment,
            'bank_code' => $bankCode,
            'bank_name' => $bankName,
            'account_number' => $accountNumber,
            'account_name' => $accountName,
            'paystack_subaccount_code' => $subaccountCode,
            'return_policy' => $validated['return_policy'] ?? null,
            'order_instructions' => $validated['order_instructions'] ?? null,
            'matric_number' => $validated['matric_number'] ?? null,
            'hall_of_residence' => $validated['hall_of_residence'] ?? null,
            'status' => $status,
            'billing_tier' => $this->hasActivePro($request->user()) ? 'paid' : 'basic',
            'is_active' => $status === 'active',
            'verification_status' => $draft?->verification_status ?? 'pending',
            'logo_path' => $validated['logo_url'] ?? $draft?->logo_path,
            'cover_image_path' => $proPlan ? ($validated['cover_image_url'] ?? $draft?->cover_image_path) : null,
            'landing_card_image_path' => $proPlan ? ($validated['landing_card_image_url'] ?? $draft?->landing_card_image_path) : null,
        ];

        $images = app(ImageUploadService::class);
        $oldBrandPaths = [];
        $uploadedBrandPaths = [];

        try {
            if ($proPlan && $request->hasFile('cover_image')) {
                if ($draft?->cover_image_path) {
                    $oldBrandPaths[] = $draft->cover_image_path;
                }
                $path = $images->store($request->file('cover_image'), 'stores/covers', 1600);
                $uploadedBrandPaths[] = $path;
                $storeData['cover_image_path'] = $path;
            }

            if ($proPlan && $request->hasFile('landing_card_image')) {
                if ($draft?->landing_card_image_path) {
                    $oldBrandPaths[] = $draft->landing_card_image_path;
                }
                $path = $images->store($request->file('landing_card_image'), 'stores/landing-cards', 1200);
                $uploadedBrandPaths[] = $path;
                $storeData['landing_card_image_path'] = $path;
            }

            if ($request->hasFile('logo')) {
                if ($draft?->logo_path) {
                    $oldBrandPaths[] = $draft->logo_path;
                }
                $path = $images->store($request->file('logo'), 'stores/logos', 512);
                $uploadedBrandPaths[] = $path;
                $storeData['logo_path'] = $path;
            }

            if ($draft) {
                $draft->fill($storeData)->save();
                $store = $draft->fresh();
            } else {
                $store = $request->user()->stores()->create($storeData);
            }
        } catch (Throwable $exception) {
            foreach ($uploadedBrandPaths as $path) {
                $images->delete($path);
            }
            throw $exception;
        }

        foreach ($oldBrandPaths as $oldPath) {
            $images->delete($oldPath);
        }

        app(SellerSubscriptionLifecycleService::class)->syncSharedDetailsFromUserToStore($user, $store);
        $store = $store->fresh();

        if ($status === 'draft') {
            $request->session()->put('shop_setup_available', true);

            if (! $request->expectsJson()) {
                return redirect()->route('stores.create')
                    ->with('status', 'Your shop setup is saved as a draft. You can continue whenever you are ready.');
            }

            return response()->json(['store' => $store], $draft ? 200 : 201);
        }

        if ($user->role === 'customer') {
            $user->forceFill(['role' => 'vendor'])->save();
        }

        $request->session()->forget('shop_setup_available');

        $importedCount = $this->attachDirectListingsToStore($user, $store);

        if (! $request->expectsJson()) {
            $message = $importedCount > 0
                ? "Your shop is live! {$importedCount} existing " . ($importedCount === 1 ? 'listing was' : 'listings were') . ' automatically added to your storefront.'
                : 'Your shop is live. Add your first product to complete the storefront.';

            return redirect()->route('seller-admin.home', ['store' => $store->slug])
                ->with('status', $message);
        }

        return response()->json(['store' => $store, 'importedListingsCount' => $importedCount], $draft ? 200 : 201);
    }

    private function attachDirectListingsToStore($user, Store $store): int
    {
        $directProducts = Product::query()
            ->where('user_id', $user->id)
            ->whereNull('store_id')
            ->get();

        if ($directProducts->isEmpty()) {
            return 0;
        }

        foreach ($directProducts as $directProduct) {
            $slug = $directProduct->slug;
            if ($store->products()->where('slug', $slug)->exists()) {
                $slug = substr($slug, 0, 110) . '-' . Str::lower(Str::random(4));
            }
            $directProduct->update([
                'store_id' => $store->id,
                'slug' => $slug,
            ]);
            CartItem::where('product_id', $directProduct->id)->update([
                'store_id' => $store->id,
                'seller_user_id' => null,
            ]);
            ServiceBooking::where('product_id', $directProduct->id)
                ->whereNull('store_id')
                ->update(['store_id' => $store->id]);
        }

        return $directProducts->count();
    }

    public function updateImages(Request $request, Store $store): JsonResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);
        UploadLimits::guardIncomingPostSize($request, 'logo', 5 * 1024 * 1024);
        $proPlan = $this->hasActivePro($request->user());

        $validated = $request->validate([
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
            'landing_card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'landing_card_image_url' => ['nullable', 'url', 'max:2048'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:2048'],
            'logo_url' => ['nullable', 'url', 'max:2048'],
        ]);

        $images = app(ImageUploadService::class);
        $oldBrandPaths = [];

        if ($proPlan && $request->hasFile('cover_image')) {
            if ($store->cover_image_path) {
                $oldBrandPaths[] = $store->cover_image_path;
            }
            $store->cover_image_path = $images->store($request->file('cover_image'), 'stores/covers', 1600);
        } elseif ($proPlan && isset($validated['cover_image_url'])) {
            if ($store->cover_image_path && $store->cover_image_path !== $validated['cover_image_url']) {
                $oldBrandPaths[] = $store->cover_image_path;
            }
            $store->cover_image_path = $validated['cover_image_url'];
        }

        if ($proPlan && $request->hasFile('landing_card_image')) {
            if ($store->landing_card_image_path) {
                $oldBrandPaths[] = $store->landing_card_image_path;
            }
            $store->landing_card_image_path = $images->store($request->file('landing_card_image'), 'stores/landing-cards', 1200);
        } elseif ($proPlan && isset($validated['landing_card_image_url'])) {
            if ($store->landing_card_image_path && $store->landing_card_image_path !== $validated['landing_card_image_url']) {
                $oldBrandPaths[] = $store->landing_card_image_path;
            }
            $store->landing_card_image_path = $validated['landing_card_image_url'];
        }

        if ($request->hasFile('logo')) {
            if ($store->logo_path) {
                $oldBrandPaths[] = $store->logo_path;
            }
            $store->logo_path = $images->store($request->file('logo'), 'stores/logos', 512);
        } elseif (isset($validated['logo_url'])) {
            if ($store->logo_path && $store->logo_path !== $validated['logo_url']) {
                $oldBrandPaths[] = $store->logo_path;
            }
            $store->logo_path = $validated['logo_url'];
        }
        if (! $proPlan) {
            if ($store->cover_image_path) {
                $oldBrandPaths[] = $store->cover_image_path;
            }
            if ($store->landing_card_image_path) {
                $oldBrandPaths[] = $store->landing_card_image_path;
            }
            $store->cover_image_path = null;
            $store->landing_card_image_path = null;
        }

        $store->save();

        foreach ($oldBrandPaths as $oldPath) {
            $images->delete($oldPath);
        }

        return response()->json([
            'store' => $store->fresh(),
        ]);
    }

    private function hasActivePro(\App\Models\User $user): bool
    {
        return $user->hasActiveProPlan();
    }

    private function campusHall(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        foreach (Store::CAMPUS_ZONES as $hall) {
            if (str_contains(mb_strtolower($value), mb_strtolower($hall))) {
                return $hall;
            }
        }

        return null;
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\StoreDesignRevision;
use App\Models\StoreMediaAsset;
use App\Models\StorePage;
use App\Models\StoreVerificationRequest;
use App\Services\AuditLogger;
use App\Services\ImageUploadService;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
use App\Services\SellerSubscriptionLifecycleService;
use App\Support\SellerAdminContext;
use App\Support\StorefrontLayout;
use App\Support\StoreThemeCatalog;
use App\Support\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use Inertia\Inertia;

class StoreSettingsController extends Controller
{
    public function design(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        if (! app(PlanBenefitService::class)->hasStorefrontEditor($store)) {
            return Inertia::render('Dashboard/FreeDesign', array_merge(
                SellerAdminContext::pageProps($request, $store),
                [
                    'colorPresets' => StoreThemeCatalog::colorPresetsList(),
                    'googleFonts' => StoreThemeCatalog::googleFontsList(),
                    'fontPairings' => StoreThemeCatalog::FONT_PAIRINGS,
                    'design' => [
                        'accentColor' => $store->accent_color ?: '#059669',
                        'colorPreset' => $store->color_preset,
                        'headingFont' => $store->heading_font ?: 'Manrope',
                        'bodyFont' => $store->body_font ?: 'DM Sans',
                        'backgroundColor' => $store->background_color ?: '#F8FAFC',
                        'surfaceColor' => $store->surface_color ?: '#FFFFFF',
                        'textColor' => $store->text_color ?: '#0F172A',
                        'mutedTextColor' => $store->muted_text_color ?: '#64748B',
                        'borderColor' => $store->border_color ?: '#E2E8F0',
                        'logoUrl' => $store->logo_url,
                    ],
                ],
            ));
        }

        $homePage = StorefrontLayout::ensureHomePage($store);
        $store->refresh();
        $pages = $store->pages()->get();
        $requestedSlug = trim((string) $request->query('page', ''));
        $activePage = ($requestedSlug !== '' ? $pages->firstWhere('slug', $requestedSlug) : null) ?? $homePage;
        $draftTheme = StorefrontLayout::themeConfigForStore($store, true);

        return Inertia::render('Dashboard/Design', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'builderVersion' => 2,
                'pages' => $pages->map(fn (StorePage $p) => StoreBuilderController::formatPageForBuilder($p))->values(),
                'activePage' => StoreBuilderController::formatPageForBuilder($activePage),
                'draftTheme' => $draftTheme,
                'hasUnpublishedChanges' => StoreBuilderController::storeHasUnpublishedChanges($store, $activePage),
                'subcategories' => $store->subcategories ?? [],
                'draftSavedAt' => $store->builder_draft_saved_at?->toIso8601String(),
                'publishedAt' => $store->builder_published_at?->toIso8601String(),
                'revisions' => $store->designRevisions()->take(25)->get()
                    ->map(fn (StoreDesignRevision $rev) => StoreBuilderController::formatRevisionForBuilder($rev))
                    ->values(),
                'mediaAssets' => $store->mediaAssets()->get()
                    ->map(fn (StoreMediaAsset $asset) => $asset->toBuilderPayload())
                    ->values(),
                'mediaQuota' => StoreBuilderController::mediaQuotaForStore($store),
                'mediaFolders' => StoreMediaAsset::FOLDERS,
                'colorPresets' => StoreThemeCatalog::colorPresetsList(),
                'googleFonts' => StoreThemeCatalog::googleFontsList(),
                'fontPairings' => StoreThemeCatalog::FONT_PAIRINGS,
                'bannerStyles' => Store::BANNER_STYLES,
                'layoutStyles' => Store::LAYOUT_STYLES,
                'layout' => StorefrontLayout::forStore($store),
                'socialProfiles' => collect($store->contactMethods())
                    ->map(fn (array $contact, string $key) => [
                        'id' => 'profile-' . $key,
                        'type' => 'social',
                        'label' => $contact['label'],
                        'url' => $store->contactUrl($key),
                    ])->values(),
                'sampleProducts' => $store->products()->where('is_active', true)->latest()->take(3)->get()
                    ->map(fn ($product) => [
                        'name' => $product->name,
                        'price' => (float) $product->price,
                        'imageUrl' => $product->imageUrl(),
                    ])->values(),
                'design' => [
                    'tagline' => $store->tagline,
                    'bio' => $store->bio,
                    'colorPreset' => $store->color_preset,
                    'accentColor' => $store->accent_color,
                    'backgroundColor' => $store->background_color,
                    'surfaceColor' => $store->surface_color,
                    'textColor' => $store->text_color,
                    'mutedTextColor' => $store->muted_text_color,
                    'borderColor' => $store->border_color,
                    'headingFont' => $store->heading_font ?: 'Manrope',
                    'bodyFont' => $store->body_font ?: 'DM Sans',
                    'bannerStyle' => $store->banner_style,
                    'layoutStyle' => $store->layout_style,
                    'announcementBanner' => $store->announcement_banner,
                    'logoUrl' => $store->logo_url,
                    'coverImageUrl' => $store->cover_image_url,
                    'landingCardImageUrl' => $store->landing_card_image_url,
                ],
            ],
        ));
    }

    public function updateDesign(Request $request, Store $store): RedirectResponse
    {
        $this->authorizeStore($request, $store);
        UploadLimits::guardIncomingPostSize($request, 'logo', 5 * 1024 * 1024);

        if (! app(PlanBenefitService::class)->hasStorefrontEditor($store)) {
            $validated = $request->validate([
                'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'color_preset' => ['nullable', 'string', Rule::in(array_keys(StoreThemeCatalog::COLOR_PRESETS))],
                'heading_font' => ['nullable', 'string', Rule::in(StoreThemeCatalog::allowedFontNames())],
                'body_font' => ['nullable', 'string', Rule::in(StoreThemeCatalog::allowedFontNames())],
                'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:2048'],
            ]);
            $previousLogo = $store->logo_path;
            $images = app(ImageUploadService::class);
            $newLogo = $request->hasFile('logo')
                ? $images->store($request->file('logo'), 'stores/logos', 512)
                : null;

            $presetKey = filled($validated['color_preset'] ?? null) ? $validated['color_preset'] : null;
            $presetPalette = $presetKey !== null ? StoreThemeCatalog::COLOR_PRESETS[$presetKey] : null;

            try {
                $store->accent_color = strtoupper($validated['accent_color']);
                $store->color_preset = $presetKey;
                if ($presetPalette !== null) {
                    $store->background_color = $presetPalette['background_color'];
                    $store->surface_color = $presetPalette['surface_color'];
                    $store->text_color = $presetPalette['text_color'];
                    $store->muted_text_color = $presetPalette['muted_text_color'];
                    $store->border_color = $presetPalette['border_color'];
                } else {
                    $store->background_color = '#F8FAFC';
                    $store->surface_color = '#FFFFFF';
                    $store->text_color = '#0F172A';
                    $store->muted_text_color = '#64748B';
                    $store->border_color = '#E2E8F0';
                }
                if (array_key_exists('heading_font', $validated)) {
                    $store->heading_font = $validated['heading_font'] ?: 'Manrope';
                }
                if (array_key_exists('body_font', $validated)) {
                    $store->body_font = $validated['body_font'] ?: 'DM Sans';
                }
                if ($newLogo) {
                    $store->logo_path = $newLogo;
                }
                $store->save();
            } catch (\Throwable $exception) {
                if ($newLogo) {
                    $images->delete($newLogo);
                }
                throw $exception;
            }

            if ($newLogo && $previousLogo) {
                $this->deleteStoredImage($previousLogo);
            }

            return redirect()->route('seller-admin.design', ['store' => $store->slug])
                ->with('status', 'Store appearance saved.');
        }

        $validated = $request->validate([
            'tagline' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'background_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'surface_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'text_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'muted_text_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'border_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'banner_style' => ['required', Rule::in(array_keys(Store::BANNER_STYLES))],
            'layout_style' => ['required', Rule::in(array_keys(Store::LAYOUT_STYLES))],
            'announcement_banner' => ['nullable', 'string', 'max:140'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:2048'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'landing_card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'layout_config' => ['nullable', 'string', 'max:120000'],
            'section_images' => ['sometimes', 'array', 'max:12'],
            'section_images.*' => ['image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'sticker_images' => ['sometimes', 'array', 'max:30'],
            'sticker_images.*' => ['image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:2048'],
        ]);

        $layoutConfig = null;
        if (filled($validated['layout_config'] ?? null)) {
            try {
                $decodedLayout = json_decode($validated['layout_config'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages(['layout_config' => 'The shop layout could not be read. Please review it and try again.']);
            }

            $stickerImageIds = array_keys($request->file('sticker_images', []));
            $layoutConfig = $this->validateLayoutConfig($decodedLayout, $store, $stickerImageIds);
            $customSectionIds = collect($layoutConfig['sections'])
                ->where('type', 'custom')->pluck('id')->all();
            foreach (array_keys($request->file('section_images', [])) as $sectionId) {
                if (! in_array($sectionId, $customSectionIds, true)) {
                    throw ValidationException::withMessages(['section_images' => 'Images can only be uploaded to custom content sections.']);
                }
            }
            $stickerIds = collect($layoutConfig['stickers'])->pluck('id')->all();
            foreach ($stickerImageIds as $stickerId) {
                if (! in_array($stickerId, $stickerIds, true)) {
                    throw ValidationException::withMessages(['sticker_images' => 'Sticker images must belong to a sticker in this shop layout.']);
                }
            }
        }

        $oldSectionImages = $this->sectionImagePaths($store->layout_config ?? []);
        $oldStickerImages = $this->stickerImagePaths($store->layout_config ?? []);
        $newSectionImages = [];
        $newStickerImages = [];
        $uploadedSectionImages = [];
        $uploadedStickerImages = [];

        $store->fill([
            'tagline' => $validated['tagline'] ?? null,
            'bio' => $validated['bio'] ?? null,
            'accent_color' => $validated['accent_color'],
            'background_color' => $validated['background_color'],
            'surface_color' => $validated['surface_color'],
            'text_color' => $validated['text_color'],
            'muted_text_color' => $validated['muted_text_color'],
            'border_color' => $validated['border_color'],
            'banner_style' => $validated['banner_style'],
            'layout_style' => $validated['layout_style'],
            'announcement_banner' => $validated['announcement_banner'] ?? null,
        ]);

        $images = app(ImageUploadService::class);
        $oldBrandImages = [];
        $uploadedBrandImages = [];

        try {
            foreach ([
                'logo' => ['logo_path', 'stores/logos', 512],
                'cover_image' => ['cover_image_path', 'stores/covers', 1600],
                'landing_card_image' => ['landing_card_image_path', 'stores/landing-cards', 1200],
            ] as $input => [$column, $directory, $maxWidth]) {
                if (! $request->hasFile($input)) {
                    continue;
                }

                $newPath = $images->store($request->file($input), $directory, $maxWidth);
                $uploadedBrandImages[] = $newPath;
                if ($store->{$column}) {
                    $oldBrandImages[] = $store->{$column};
                }
                $store->{$column} = $newPath;
            }

            if ($layoutConfig !== null) {
                $files = $request->file('section_images', []);
                foreach ($layoutConfig['sections'] as &$section) {
                    $sectionId = $section['id'];
                    $file = data_get($files, $sectionId);
                    if ($file) {
                        $path = $images->store($file, 'stores/sections/' . $store->id, 1600);
                        $uploadedSectionImages[] = $path;
                        $section['content']['imagePath'] = $path;
                    }

                    $path = $section['content']['imagePath'] ?? null;
                    if (is_string($path) && $path !== '') {
                        $newSectionImages[] = $path;
                    }
                }
                unset($section);

                $stickerFiles = $request->file('sticker_images', []);
                foreach ($layoutConfig['stickers'] as &$sticker) {
                    $file = $stickerFiles[$sticker['id']] ?? null;
                    if ($file) {
                        $path = $images->store($file, 'stores/stickers/' . $store->id, 800);
                        $uploadedStickerImages[] = $path;
                        $sticker['imagePath'] = $path;
                    }

                    $path = $sticker['imagePath'] ?? null;
                    if (is_string($path) && $path !== '') {
                        $newStickerImages[] = $path;
                    }
                }
                unset($sticker);
                $store->layout_config = $layoutConfig;
            }

            $store->save();
        } catch (\Throwable $exception) {
            foreach (array_merge($uploadedBrandImages, $uploadedSectionImages, $uploadedStickerImages) as $path) {
                $images->delete($path);
            }
            throw $exception;
        }

        foreach ($oldBrandImages as $path) {
            $this->deleteStoredImage($path);
        }

        if ($layoutConfig !== null) {
            foreach (array_diff($oldSectionImages, $newSectionImages) as $path) {
                $this->deleteStoredImage($path);
            }
            foreach (array_diff($oldStickerImages, $newStickerImages) as $path) {
                $this->deleteStoredImage($path);
            }
        }

        return redirect()->route('seller-admin.design', ['store' => $store->slug])
            ->with('status', 'Storefront design saved.');
    }

    public function settings(Request $request, PaystackService $paystack)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $payoutNumber = (string) ($store->account_number ?? '');
        $paystackBanks = [];
        if ($paystack->isConfigured()) {
            try {
                $paystackBanks = $paystack->banks();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $latestVerification = $store->verificationRequests()->latest()->first();

        return Inertia::render('Dashboard/Settings', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'campusZones' => Store::CAMPUS_ZONES,
                'storeCategories' => Store::CATEGORIES,
                'businessTypes' => Store::BUSINESS_TYPES,
                'bannerStyles' => Store::BANNER_STYLES,
                'isProPlan' => $store->billing_tier === 'paid' || $request->user()->hasActiveProPlan() || $request->user()->isAdmin(),
                'prepTimes' => Store::PREP_TIMES,
                'documentTypes' => StoreVerificationRequest::DOCUMENT_TYPES,
                'studentEmailDomains' => config('campus.student_email_domains', ['stu.cu.edu.ng']),
                'verification' => array_merge([
                    'billingTier' => $store->billing_tier,
                    'eligible' => app(PlanBenefitService::class)->hasShopVerification($store),
                    'status' => $store->isVerificationExpired() && $store->verification_status === 'verified' ? 'expired' : $store->verification_status,
                    'verified' => $store->isVerified(),
                    'note' => $store->verification_note,
                    'verifiedAt' => $store->verified_at?->toIso8601String(),
                    'expiresAt' => $store->verification_expires_at?->toIso8601String(),
                    'isExpired' => $store->verification_status === 'expired' || $store->isVerificationExpired(),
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
                'settings' => [
                    'name' => $store->name,
                    'tagline' => $store->tagline,
                    'bio' => $store->bio,
                    'category' => $store->category,
                    'businessType' => $store->business_type ?? 'products',
                    'subcategories' => $store->subcategories ?? [],
                    'announcementBanner' => $store->announcement_banner,
                    'bannerStyle' => $store->banner_style ?? 'emerald',
                    'logoUrl' => $store->logo_url,
                    'coverImageUrl' => $store->cover_image_url,
                    'landingCardImageUrl' => $store->landing_card_image_url,
                    'whatsappNumber' => $store->whatsapp_number,
                    'acceptsWhatsappOrders' => (bool) $store->accepts_whatsapp_orders,
                    'telegramHandle' => $store->telegram_handle,
                    'snapchatHandle' => $store->snapchat_handle,
                    'instagramHandle' => $store->instagram_handle,
                    'tiktokHandle' => $store->tiktok_handle,
                    'campusZone' => $store->campus_zone,
                    'offersPickup' => (bool) $store->offers_pickup,
                    'pickupLocation' => $store->pickup_location,
                    'offersDelivery' => (bool) $store->offers_delivery,
                    'deliveryZones' => $store->delivery_zones ?? [],
                    'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
                    'prepOrDeliveryTime' => $store->prep_or_delivery_time,
                    'operatingHours' => $store->operating_hours ?? [],
                    'acceptsOnlinePayment' => (bool) $store->accepts_online_payment,
                    'onlineCheckoutAvailable' => (function () use ($store) {
                        $candidate = clone $store;
                        $candidate->accepts_online_payment = true;
                        return app(PaystackService::class)->canCheckoutStore($candidate);
                    })(),
                    'paystackSubaccountConnected' => filled($store->paystack_subaccount_code),
                    'bankName' => $store->bank_name,
                    'payoutAccountLastFour' => $payoutNumber !== '' ? substr($payoutNumber, -4) : null,
                    'paystackConfigured' => $paystack->isConfigured(),
                    'paystackBanks' => $paystackBanks,
                    'platformCommissionPercentage' => $paystack->commissionPercentageForStore($store),
                    'returnPolicy' => $store->return_policy,
                    'orderInstructions' => $store->order_instructions,
                ],
                'deleteStore' => [
                    'canDelete' => $request->user()->isAdmin()
                        || ((int) $store->user_id === (int) $request->user()->id && ! $store->is_demo),
                    'isOwner' => (int) $store->user_id === (int) $request->user()->id,
                    'isDemo' => (bool) $store->is_demo,
                    'productCount' => (int) $store->products()->count(),
                    'activeOrderCount' => (int) $store->orders()->whereNotIn('status', ['completed', 'cancelled', 'refunded'])->count(),
                    'openRefundCount' => (int) $store->refundRequests()->whereIn('status', ['requested', 'pending'])->count(),
                    'openDisputeCount' => (int) $store->disputes()->whereIn('status', ['open', 'seller_responded'])->count(),
                ],
            ],
        ));
    }

    public function updateSettings(Request $request, Store $store, PaystackService $paystack): RedirectResponse
    {
        $this->authorizeStore($request, $store);
        UploadLimits::guardIncomingPostSize($request, 'logo', 5 * 1024 * 1024);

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

        $isPro = $store->billing_tier === 'paid' || $request->user()->hasActiveProPlan() || $request->user()->isAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tagline' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'category' => ['sometimes', 'required', 'string', Rule::in(Store::CATEGORIES)],
            'business_type' => ['sometimes', 'string', Rule::in(array_keys(Store::BUSINESS_TYPES))],
            'subcategories' => ['nullable', 'array', 'max:5'],
            'subcategories.*' => ['required', 'string', 'max:60'],
            'announcement_banner' => ['nullable', 'string', 'max:140'],
            'banner_style' => ['sometimes', Rule::in(array_keys(Store::BANNER_STYLES))],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'remove_cover_image' => ['sometimes', 'boolean'],
            'landing_card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'remove_landing_card_image' => ['sometimes', 'boolean'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'accepts_whatsapp_orders' => ['sometimes', 'boolean'],
            'telegram_handle' => ['nullable', 'string', 'max:50'],
            'snapchat_handle' => ['nullable', 'string', 'max:50'],
            'instagram_handle' => ['nullable', 'string', 'max:50'],
            'tiktok_handle' => ['nullable', 'string', 'max:50'],
            'campus_zone' => ['nullable', Rule::in(Store::CAMPUS_ZONES)],
            'offers_pickup' => ['required', 'boolean'],
            'pickup_location' => ['nullable', Rule::in(Store::CAMPUS_ZONES)],
            'offers_delivery' => ['required', 'boolean'],
            'delivery_zones' => ['nullable', 'array', 'max:30'],
            'delivery_zones.*.name' => ['required', 'string', 'max:120'],
            'delivery_zones.*.fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'free_delivery_threshold' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'prep_or_delivery_time' => ['nullable', Rule::in(Store::PREP_TIMES)],
            'operating_hours' => ['nullable', 'array'],
            'operating_hours.*.open' => ['required', 'boolean'],
            'operating_hours.*.start' => ['nullable', 'date_format:H:i'],
            'operating_hours.*.end' => ['nullable', 'date_format:H:i'],
            'accepts_online_payment' => ['required', 'boolean'],
            'bank_code' => ['nullable', 'string', 'max:20'],
            'account_number' => ['nullable', 'digits:10'],
            'return_policy' => ['nullable', 'string', 'max:3000'],
            'order_instructions' => ['nullable', 'string', 'max:1000'],
        ]);

        $acceptsWhatsapp = $request->boolean('accepts_whatsapp_orders');
        if ($acceptsWhatsapp && blank($validated['whatsapp_number'] ?? null)) {
            throw ValidationException::withMessages(['whatsapp_number' => 'Add a WhatsApp number or turn off WhatsApp orders.']);
        }

        if (! $acceptsWhatsapp
            && blank($validated['telegram_handle'] ?? null)
            && blank($validated['snapchat_handle'] ?? null)
            && blank($validated['instagram_handle'] ?? null)
            && blank($validated['tiktok_handle'] ?? null)) {
            throw ValidationException::withMessages(['whatsapp_number' => 'Keep at least one buyer contact method on your shop.']);
        }

        if ($request->boolean('offers_pickup') && blank($validated['pickup_location'] ?? null)) {
            throw ValidationException::withMessages(['pickup_location' => 'Choose a pickup hall or turn off campus pickup.']);
        }

        $zones = $validated['delivery_zones'] ?? [];
        if ($request->boolean('offers_delivery') && count($zones) === 0) {
            throw ValidationException::withMessages(['delivery_zones' => 'Add a delivery area or turn off campus delivery.']);
        }

        $bankCode = $validated['bank_code'] ?? null;
        $accountNumber = $validated['account_number'] ?? null;
        $payoutUpdate = null;

        if (filled($bankCode) || filled($accountNumber)) {
            if (blank($bankCode)) {
                throw ValidationException::withMessages(['bank_code' => 'Choose the bank for this payout account.']);
            }
            if (blank($accountNumber)) {
                throw ValidationException::withMessages(['account_number' => 'Enter the 10-digit account number to connect or update Paystack payouts.']);
            }
            if (! $paystack->isConfigured()) {
                throw ValidationException::withMessages(['accepts_online_payment' => 'Paystack is not configured by Campus Store yet.']);
            }

            try {
                $bank = collect($paystack->banks())->firstWhere('code', (string) $bankCode);
                if (! $bank) {
                    throw ValidationException::withMessages(['bank_code' => 'Choose a valid Nigerian bank from the list.']);
                }

                $resolvedAccount = $paystack->resolveAccount((string) $accountNumber, (string) $bankCode);
                $accountName = trim((string) ($resolvedAccount['account_name'] ?? ''));
                if ($accountName === '') {
                    throw ValidationException::withMessages(['account_number' => 'Paystack could not verify this bank account. Check the bank and account number.']);
                }

                $paystackStore = clone $store;
                $paystackStore->name = $validated['name'];
                $paystackStore->setRelation('user', $request->user());
                $subaccount = filled($store->paystack_subaccount_code)
                    ? $paystack->updateSubaccount($paystackStore, (string) $store->paystack_subaccount_code, (string) $bankCode, (string) $accountNumber)
                    : $paystack->createSubaccount($paystackStore, (string) $bankCode, (string) $accountNumber);
                $subaccountCode = $subaccount['subaccount_code'] ?? $store->paystack_subaccount_code;

                if (! filled($subaccountCode)) {
                    throw new \RuntimeException('Paystack did not return a payout subaccount code.');
                }

                $payoutUpdate = [
                    'bank_code' => (string) $bankCode,
                    'bank_name' => (string) $bank['name'],
                    'account_number' => (string) $accountNumber,
                    'account_name' => $accountName,
                    'paystack_subaccount_code' => $subaccountCode,
                ];
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                report($exception);
                throw ValidationException::withMessages([
                    'accepts_online_payment' => 'Paystack could not connect this payout account. Check the bank and account number, then try again.',
                ]);
            }
        }

        if ($request->boolean('accepts_online_payment')) {
            $candidate = clone $store;
            $candidate->accepts_online_payment = true;
            $candidate->paystack_subaccount_code = $payoutUpdate['paystack_subaccount_code'] ?? $store->paystack_subaccount_code;
            if (! $paystack->canCheckoutStore($candidate)) {
                throw ValidationException::withMessages([
                    'accepts_online_payment' => 'Connect a verified Paystack payout account before enabling online checkout.',
                ]);
            }
        }

        $images = app(ImageUploadService::class);
        $oldFilesToDelete = [];
        $uploadedBrandFiles = [];
        $imageUpdates = [];

        try {
            if ($request->boolean('remove_logo')) {
                if ($store->logo_path) {
                    $oldFilesToDelete[] = $store->logo_path;
                }
                $imageUpdates['logo_path'] = null;
            } elseif ($request->hasFile('logo')) {
                if ($store->logo_path) {
                    $oldFilesToDelete[] = $store->logo_path;
                }
                $newPath = $images->store($request->file('logo'), 'stores/logos', 512);
                $uploadedBrandFiles[] = $newPath;
                $imageUpdates['logo_path'] = $newPath;
            }

            if ($isPro) {
                if ($request->boolean('remove_cover_image')) {
                    if ($store->cover_image_path) {
                        $oldFilesToDelete[] = $store->cover_image_path;
                    }
                    $imageUpdates['cover_image_path'] = null;
                } elseif ($request->hasFile('cover_image')) {
                    if ($store->cover_image_path) {
                        $oldFilesToDelete[] = $store->cover_image_path;
                    }
                    $newPath = $images->store($request->file('cover_image'), 'stores/covers', 1600);
                    $uploadedBrandFiles[] = $newPath;
                    $imageUpdates['cover_image_path'] = $newPath;
                }

                if ($request->boolean('remove_landing_card_image')) {
                    if ($store->landing_card_image_path) {
                        $oldFilesToDelete[] = $store->landing_card_image_path;
                    }
                    $imageUpdates['landing_card_image_path'] = null;
                } elseif ($request->hasFile('landing_card_image')) {
                    if ($store->landing_card_image_path) {
                        $oldFilesToDelete[] = $store->landing_card_image_path;
                    }
                    $newPath = $images->store($request->file('landing_card_image'), 'stores/landing-cards', 1200);
                    $uploadedBrandFiles[] = $newPath;
                    $imageUpdates['landing_card_image_path'] = $newPath;
                }
            }
        } catch (\Throwable $exception) {
            foreach ($uploadedBrandFiles as $path) {
                $images->delete($path);
            }
            throw $exception;
        }

        $detailsUpdate = [
            'name' => $validated['name'],
            'tagline' => array_key_exists('tagline', $validated) ? ($validated['tagline'] ?: null) : $store->tagline,
            'bio' => array_key_exists('bio', $validated) ? ($validated['bio'] ?: null) : $store->bio,
            'category' => $validated['category'] ?? $store->category,
            'business_type' => $validated['business_type'] ?? $store->business_type,
            'subcategories' => array_key_exists('subcategories', $validated) ? ($validated['subcategories'] ?? []) : $store->subcategories,
        ];

        if ($isPro) {
            if (array_key_exists('announcement_banner', $validated)) {
                $detailsUpdate['announcement_banner'] = $validated['announcement_banner'] ?: null;
            }
            if (array_key_exists('banner_style', $validated)) {
                $detailsUpdate['banner_style'] = $validated['banner_style'];
            }
        }

        $themeSyncUpdates = [];
        foreach (['draft_theme_config', 'published_theme_config'] as $themeCol) {
            $cfg = $store->{$themeCol};
            if (! is_array($cfg)) {
                continue;
            }
            if (array_key_exists('tagline', $detailsUpdate)) {
                $cfg['tagline'] = (string) ($detailsUpdate['tagline'] ?? '');
            }
            if (array_key_exists('bio', $detailsUpdate)) {
                $cfg['bio'] = (string) ($detailsUpdate['bio'] ?? '');
            }
            if (array_key_exists('announcement_banner', $detailsUpdate)) {
                $cfg['announcementBanner'] = (string) ($detailsUpdate['announcement_banner'] ?? '');
            }
            if (array_key_exists('banner_style', $detailsUpdate)) {
                $cfg['bannerStyle'] = (string) $detailsUpdate['banner_style'];
            }
            if (array_key_exists('logo_path', $imageUpdates)) {
                $cfg['logoPath'] = $imageUpdates['logo_path'];
            }
            if (array_key_exists('cover_image_path', $imageUpdates)) {
                $cfg['coverImagePath'] = $imageUpdates['cover_image_path'];
            }
            if (array_key_exists('landing_card_image_path', $imageUpdates)) {
                $cfg['landingCardImagePath'] = $imageUpdates['landing_card_image_path'];
            }
            $themeSyncUpdates[$themeCol] = $cfg;
        }

        try {
            $store->update(array_merge($detailsUpdate, [
                'whatsapp_number' => $validated['whatsapp_number'] ?? null,
                'accepts_whatsapp_orders' => $acceptsWhatsapp,
                'telegram_handle' => $validated['telegram_handle'] ?? null,
                'snapchat_handle' => $validated['snapchat_handle'] ?? null,
                'instagram_handle' => $validated['instagram_handle'] ?? null,
                'tiktok_handle' => $validated['tiktok_handle'] ?? null,
                'campus_zone' => $validated['campus_zone'] ?? null,
                'offers_pickup' => $request->boolean('offers_pickup'),
                'pickup_location' => $validated['pickup_location'] ?? null,
                'offers_delivery' => $request->boolean('offers_delivery'),
                'delivery_zones' => $zones,
                'free_delivery_threshold' => filled($validated['free_delivery_threshold'] ?? null) ? $validated['free_delivery_threshold'] : null,
                'prep_or_delivery_time' => $validated['prep_or_delivery_time'] ?? null,
                'operating_hours' => $validated['operating_hours'] ?? [],
                'accepts_online_payment' => $request->boolean('accepts_online_payment'),
                'return_policy' => $validated['return_policy'] ?? null,
                'order_instructions' => $validated['order_instructions'] ?? null,
            ], $imageUpdates, $themeSyncUpdates, $payoutUpdate ?? []));
        } catch (\Throwable $exception) {
            foreach ($uploadedBrandFiles as $path) {
                $images->delete($path);
            }
            throw $exception;
        }

        foreach ($oldFilesToDelete as $oldPath) {
            $images->delete($oldPath);
        }

        return redirect()->route('seller-admin.settings', ['store' => $store->slug])
            ->with('status', 'Shop settings saved.');
    }

    public function destroy(
        Request $request,
        Store $store,
        SellerSubscriptionLifecycleService $lifecycle,
        AuditLogger $audit,
    ): RedirectResponse {
        $user = $request->user();
        $isOwner = (int) $store->user_id === (int) $user->id;
        abort_unless($user->isAdmin() || $isOwner, 403);

        if ($store->is_demo && ! $user->isAdmin()) {
            throw ValidationException::withMessages([
                'confirm_slug' => 'Demo shops can only be deleted by a platform administrator.',
            ]);
        }

        $validated = $request->validate([
            'confirm_slug' => ['required', 'string', 'max:120'],
        ], [
            'confirm_slug.required' => 'Type your shop URL handle to confirm deletion.',
        ]);

        if (mb_strtolower(trim($validated['confirm_slug'])) !== mb_strtolower($store->slug)) {
            throw ValidationException::withMessages([
                'confirm_slug' => "Confirmation does not match \"{$store->slug}\".",
            ]);
        }

        $activeOrderCount = $store->orders()
            ->whereNotIn('status', ['completed', 'cancelled', 'refunded'])
            ->count();
        $openRefundCount = $store->refundRequests()
            ->whereIn('status', ['requested', 'pending'])
            ->count();
        $openDisputeCount = $store->disputes()
            ->whereIn('status', ['open', 'seller_responded'])
            ->count();

        if ($activeOrderCount > 0 || $openRefundCount > 0 || $openDisputeCount > 0) {
            $blockers = [];
            if ($activeOrderCount > 0) {
                $blockers[] = "{$activeOrderCount} active " . ($activeOrderCount === 1 ? 'order' : 'orders');
            }
            if ($openRefundCount > 0) {
                $blockers[] = "{$openRefundCount} pending " . ($openRefundCount === 1 ? 'refund request' : 'refund requests');
            }
            if ($openDisputeCount > 0) {
                $blockers[] = "{$openDisputeCount} open " . ($openDisputeCount === 1 ? 'dispute' : 'disputes');
            }

            throw ValidationException::withMessages([
                'confirm_slug' => 'Resolve ' . implode(', ', $blockers) . ' before deleting this shop.',
            ]);
        }

        $owner = $store->user;
        $ownerId = $owner?->id ?? $store->user_id;
        $storeId = (int) $store->id;
        $storeName = $store->name;
        $storeSlug = $store->slug;
        $storeCategory = $store->category;
        $mediaPaths = [];
        $detachedCount = 0;

        DB::transaction(function () use (
            $store,
            $owner,
            $ownerId,
            $storeCategory,
            $lifecycle,
            &$mediaPaths,
            &$detachedCount,
        ): void {
            if ($owner) {
                $lifecycle->syncSharedDetailsFromStoresToUser($owner);
            }

            $mediaPaths = array_values(array_filter(array_merge(
                [$store->logo_path, $store->cover_image_path, $store->landing_card_image_path],
                $store->mediaAssets()->pluck('path')->all(),
            )));

            $products = Product::query()->where('store_id', $store->id)->get();
            $detachedCount = $products->count();

            foreach ($products as $product) {
                $updates = [
                    'store_id' => null,
                    'user_id' => $product->user_id ?: $ownerId,
                ];
                if (blank($product->category) && filled($storeCategory)) {
                    $updates['category'] = $storeCategory;
                }
                if (Product::whereKeyNot($product->id)->where('slug', $product->slug)->exists()) {
                    $updates['slug'] = Str::limit($product->slug, 105, '') . '-' . $product->id;
                }
                $product->forceFill($updates)->save();
            }

            Order::query()
                ->where('store_id', $store->id)
                ->update([
                    'store_id' => null,
                    'seller_user_id' => DB::raw('COALESCE(seller_user_id, ' . (int) $ownerId . ')'),
                ]);

            CartItem::query()
                ->where('store_id', $store->id)
                ->update([
                    'store_id' => null,
                    'seller_user_id' => DB::raw('COALESCE(seller_user_id, ' . (int) $ownerId . ')'),
                ]);

            ServiceBooking::query()
                ->where('store_id', $store->id)
                ->update([
                    'store_id' => null,
                    'seller_user_id' => DB::raw('COALESCE(seller_user_id, ' . (int) $ownerId . ')'),
                ]);

            Review::query()
                ->where('store_id', $store->id)
                ->whereNotNull('product_id')
                ->update(['store_id' => null]);

            $store->delete();
        });

        $images = app(ImageUploadService::class);
        foreach ($mediaPaths as $path) {
            if (is_string($path) && $path !== '') {
                $images->delete($path);
            }
        }

        $audit->log(
            actor: $user,
            action: 'store.deleted_by_seller',
            targetType: 'store',
            targetId: $storeId,
            reason: 'Seller deleted shop while preserving listings as standalone items',
            before: [
                'name' => $storeName,
                'slug' => $storeSlug,
                'owner_id' => $ownerId,
                'detached_products' => $detachedCount,
            ],
            request: $request,
        );

        $listingsNote = $detachedCount > 0
            ? " All {$detachedCount} " . ($detachedCount === 1 ? 'listing was' : 'listings were') . ' kept safe under Direct Selling and will automatically move back if you open a new shop later.'
            : '';

        $nextStore = $user->accessibleStores()->latest()->first();
        if ($nextStore) {
            return redirect()->route('seller-admin.home', ['store' => $nextStore->slug])
                ->with('status', "Shop \"{$storeName}\" has been deleted.{$listingsNote}");
        }

        if ($user->hasActiveShopPlan()) {
            $request->session()->put('shop_setup_available', true);
        }

        return redirect()->route('sell.index')
            ->with('status', "Shop \"{$storeName}\" has been deleted.{$listingsNote}");
    }

    private function authorizeStore(Request $request, Store $store): void
    {
        abort_unless($store->isManagedBy($request->user()), 403);
    }

    private function validateLayoutConfig(mixed $config, Store $store, array $stickerImageIds = []): array
    {
        if (! is_array($config)) {
            throw ValidationException::withMessages(['layout_config' => 'The shop layout must contain a valid section list.']);
        }

        $validator = validator($config, [
            'version' => ['required', 'integer', 'in:' . StorefrontLayout::VERSION],
            'sections' => ['required', 'array', 'min:1', 'max:24'],
            'sections.*.id' => ['required', 'string', 'alpha_dash', 'max:48'],
            'sections.*.type' => ['required', Rule::in(StorefrontLayout::SECTION_TYPES)],
            'sections.*.enabled' => ['required', 'boolean'],
            'sections.*.content' => ['nullable', 'array'],
            'sections.*.content.eyebrow' => ['nullable', 'string', 'max:80'],
            'sections.*.content.heading' => ['nullable', 'string', 'max:140'],
            'sections.*.content.description' => ['nullable', 'string', 'max:600'],
            'sections.*.content.text' => ['nullable', 'string', 'max:600'],
            'sections.*.content.primaryButtonLabel' => ['nullable', 'string', 'max:40'],
            'sections.*.content.secondaryButtonLabel' => ['nullable', 'string', 'max:40'],
            'sections.*.content.buttonLabel' => ['nullable', 'string', 'max:40'],
            'sections.*.content.buttonUrl' => ['nullable', 'string', 'max:500'],
            'sections.*.content.imagePath' => ['nullable', 'string', 'max:255'],
            'sections.*.style' => ['nullable', 'array'],
            'sections.*.style.layout' => ['nullable', Rule::in(['default', 'wide', 'split', 'card'])],
            'sections.*.style.alignment' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'sections.*.style.spacing' => ['nullable', Rule::in(['compact', 'normal', 'spacious'])],
            'sections.*.style.backgroundColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sections.*.style.surfaceColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sections.*.style.textColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sections.*.style.accentColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sections.*.style.borderColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'footer' => ['required', 'array'],
            'footer.copyrightText' => ['nullable', 'string', 'max:180'],
            'footer.links' => ['nullable', 'array', 'max:20'],
            'footer.links.*.id' => ['required', 'string', 'alpha_dash', 'max:48'],
            'footer.links.*.type' => ['required', Rule::in(['social', 'policy', 'custom'])],
            'footer.links.*.label' => ['required', 'string', 'max:40'],
            'footer.links.*.url' => ['required', 'string', 'max:500'],
            'elements' => ['nullable', 'array', 'max:200'],
            'elements.*.target' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9:_-]+$/'],
            'elements.*.content' => ['nullable', 'string', 'max:240'],
            'elements.*.style' => ['required', 'array'],
            'elements.*.style.color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'elements.*.style.backgroundColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'elements.*.style.borderColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'elements.*.style.fontSize' => ['nullable', 'integer', 'min:8', 'max:160'],
            'elements.*.style.borderRadius' => ['nullable', 'integer', 'min:0', 'max:120'],
            'elements.*.style.paddingX' => ['nullable', 'integer', 'min:0', 'max:160'],
            'elements.*.style.paddingY' => ['nullable', 'integer', 'min:0', 'max:160'],
            'elements.*.style.opacity' => ['nullable', 'integer', 'min:10', 'max:100'],
            'elements.*.style.position' => ['nullable', Rule::in(['flow', 'free'])],
            'elements.*.style.x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'elements.*.style.y' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'elements.*.style.zIndex' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'elements.*.style.width' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'elements.*.style.height' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'elements.*.style.minWidth' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'elements.*.style.maxWidth' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'elements.*.style.minHeight' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'elements.*.style.maxHeight' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'elements.*.style.fontFamily' => ['nullable', Rule::in(['inherit', 'Inter, sans-serif', 'Arial, sans-serif', 'Georgia, serif', 'system-ui, sans-serif'])],
            'elements.*.style.fontWeight' => ['nullable', 'integer', Rule::in([300, 400, 500, 600, 700, 800, 900])],
            'elements.*.style.lineHeight' => ['nullable', 'numeric', 'min:0.8', 'max:3.5'],
            'elements.*.style.letterSpacing' => ['nullable', 'numeric', 'min:-5', 'max:30'],
            'elements.*.style.wordSpacing' => ['nullable', 'numeric', 'min:-5', 'max:50'],
            'elements.*.style.textAlign' => ['nullable', Rule::in(['left', 'center', 'right', 'justify'])],
            'elements.*.style.textTransform' => ['nullable', Rule::in(['none', 'uppercase', 'lowercase', 'capitalize'])],
            'elements.*.style.textDecoration' => ['nullable', Rule::in(['none', 'underline', 'line-through'])],
            'elements.*.style.textShadow' => ['nullable', Rule::in(['none', 'soft', 'strong'])],
            'elements.*.style.borderWidth' => ['nullable', 'integer', 'min:0', 'max:20'],
            'elements.*.style.borderStyle' => ['nullable', Rule::in(['none', 'solid', 'dashed', 'dotted', 'double'])],
            'elements.*.style.boxShadow' => ['nullable', Rule::in(['none', 'soft', 'medium', 'strong'])],
            'elements.*.style.marginX' => ['nullable', 'numeric', 'min:0', 'max:160'],
            'elements.*.style.marginY' => ['nullable', 'numeric', 'min:0', 'max:160'],
            'elements.*.style.gap' => ['nullable', 'numeric', 'min:0', 'max:120'],
            'elements.*.style.rotation' => ['nullable', 'numeric', 'min:-180', 'max:180'],
            'elements.*.style.overflow' => ['nullable', Rule::in(['visible', 'hidden', 'auto', 'scroll'])],
            'elements.*.style.objectFit' => ['nullable', Rule::in(['cover', 'contain', 'fill', 'none'])],
            'elements.*.style.display' => ['nullable', Rule::in(['block', 'inline-block', 'flex', 'grid'])],
            'elements.*.style.boxSizing' => ['nullable', Rule::in(['border-box', 'content-box'])],
            'elements.*.style.flexDirection' => ['nullable', Rule::in(['row', 'column', 'row-reverse', 'column-reverse'])],
            'elements.*.style.justifyContent' => ['nullable', Rule::in(['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly'])],
            'elements.*.style.alignItems' => ['nullable', Rule::in(['stretch', 'flex-start', 'center', 'flex-end', 'baseline'])],
            'elements.*.style.verticalAlign' => ['nullable', Rule::in(['baseline', 'top', 'middle', 'bottom'])],
            'elements.*.style.whiteSpace' => ['nullable', Rule::in(['normal', 'nowrap', 'pre-wrap', 'pre'])],
            'elements.*.style.wordBreak' => ['nullable', Rule::in(['normal', 'break-word', 'keep-all'])],
            'elements.*.style.textOverflow' => ['nullable', Rule::in(['clip', 'ellipsis'])],
            'elements.*.style.filter' => ['nullable', Rule::in(['none', 'bright', 'muted', 'grayscale'])],
            'stickers' => ['nullable', 'array', 'max:30'],
            'stickers.*.id' => ['required', 'string', 'alpha_dash', 'max:48'],
            'stickers.*.emoji' => ['nullable', 'string', Rule::in(StorefrontLayout::STICKER_OPTIONS)],
            'stickers.*.imagePath' => ['nullable', 'string', 'max:255'],
            'stickers.*.x' => ['required', 'numeric', 'min:0', 'max:100'],
            'stickers.*.y' => ['required', 'numeric', 'min:0', 'max:100'],
            'stickers.*.size' => ['required', 'integer', 'min:24', 'max:260'],
            'stickers.*.rotation' => ['required', 'numeric', 'min:-180', 'max:180'],
        ]);

        $validator->after(function ($validator) use ($config, $store, $stickerImageIds): void {
            if (! is_array($config) || ! is_array($config['sections'] ?? null)) {
                return;
            }

            $ids = [];
            $types = [];
            $catalogCount = 0;
            $knownImagePaths = $this->sectionImagePaths($store->layout_config ?? []);
            foreach ($config['sections'] as $index => $section) {
                if (! is_array($section)) {
                    continue;
                }
                $id = $section['id'] ?? '';
                $type = $section['type'] ?? '';
                if ($id !== '' && in_array($id, $ids, true)) {
                    $validator->errors()->add("sections.$index.id", 'Section IDs must be unique.');
                }
                $ids[] = $id;
                if ($type !== 'custom' && $type !== '') {
                    if (in_array($type, $types, true)) {
                        $validator->errors()->add("sections.$index.type", 'A built-in section can only be added once.');
                    }
                    $types[] = $type;
                }
                if ($type === 'catalog') {
                    $catalogCount++;
                    if (! ($section['enabled'] ?? false)) {
                        $validator->errors()->add("sections.$index.enabled", 'The product catalog must remain visible.');
                    }
                }
                $imagePath = data_get($section, 'content.imagePath');
                if (filled($imagePath) && ! in_array($imagePath, $knownImagePaths, true)) {
                    $validator->errors()->add("sections.$index.content.imagePath", 'Choose an image already uploaded to this shop or upload a new one.');
                }
                $buttonUrl = data_get($section, 'content.buttonUrl');
                if (filled($buttonUrl) && (! is_string($buttonUrl) || ! $this->isSafeStorefrontUrl($buttonUrl))) {
                    $validator->errors()->add("sections.$index.content.buttonUrl", 'Use a secure https link or a link beginning with /.');
                }
            }

            if ($catalogCount !== 1) {
                $validator->errors()->add('sections', 'Keep exactly one visible product catalog section.');
            }

            $footerLinks = data_get($config, 'footer.links', []);
            foreach (is_array($footerLinks) ? $footerLinks : [] as $index => $link) {
                if (! is_array($link)) {
                    continue;
                }
                $url = $link['url'] ?? null;
                if (! is_string($url) || ! $this->isSafeStorefrontUrl($url)) {
                    $validator->errors()->add("footer.links.$index.url", 'Use a secure https link or a link beginning with /.');
                }
            }

            $elementTargets = [];
            $elements = data_get($config, 'elements', []);
            foreach (is_array($elements) ? $elements : [] as $index => $element) {
                if (! is_array($element)) {
                    continue;
                }
                $target = $element['target'] ?? null;
                if (! is_string($target) || ! StorefrontLayout::isElementTarget($target)) {
                    $validator->errors()->add("elements.$index.target", 'Choose an element from the shop preview.');
                }
                if (is_string($target) && in_array($target, $elementTargets, true)) {
                    $validator->errors()->add("elements.$index.target", 'Each preview element can only have one style profile.');
                }
                if (is_string($target)) {
                    $elementTargets[] = $target;
                }
                if (filled($element['content'] ?? null) && (! is_string($target) || preg_match('/^catalog:sample-(?:category|name|description|price|button)-[1-3]$/D', $target) !== 1)) {
                    $validator->errors()->add("elements.$index.content", 'Only the sample catalog cards can have editable preview text.');
                }
            }

            $stickerIds = [];
            $stickers = data_get($config, 'stickers', []);
            $knownStickerImagePaths = $this->stickerImagePaths($store->layout_config ?? []);
            foreach (is_array($stickers) ? $stickers : [] as $index => $sticker) {
                if (! is_array($sticker)) {
                    continue;
                }
                $id = $sticker['id'] ?? null;
                if (is_string($id) && in_array($id, $stickerIds, true)) {
                    $validator->errors()->add("stickers.$index.id", 'Sticker IDs must be unique.');
                }
                if (is_string($id)) {
                    $stickerIds[] = $id;
                }

                $emoji = $sticker['emoji'] ?? null;
                $imagePath = $sticker['imagePath'] ?? null;
                $hasEmoji = is_string($emoji) && $emoji !== '';
                $hasImage = (is_string($imagePath) && $imagePath !== '') || (is_string($id) && in_array($id, $stickerImageIds, true));
                if ($hasEmoji === $hasImage) {
                    $validator->errors()->add("stickers.$index", 'Choose either a built-in sticker or a custom sticker image.');
                }
                if (is_string($imagePath) && $imagePath !== '' && ! in_array($imagePath, $knownStickerImagePaths, true)) {
                    $validator->errors()->add("stickers.$index.imagePath", 'Choose an image already uploaded to this shop or upload a new sticker image.');
                }
            }
        });

        $validated = $validator->validate();
        $sections = [];
        foreach ($validated['sections'] as $section) {
            $content = array_intersect_key($section['content'] ?? [], array_flip([
                'eyebrow', 'heading', 'description', 'text', 'primaryButtonLabel', 'secondaryButtonLabel',
                'buttonLabel', 'buttonUrl', 'imagePath',
            ]));
            $style = array_intersect_key($section['style'] ?? [], array_flip([
                'layout', 'alignment', 'spacing', 'backgroundColor', 'surfaceColor', 'textColor', 'accentColor', 'borderColor',
            ]));
            $sections[] = [
                'id' => $section['id'],
                'type' => $section['type'],
                'enabled' => (bool) $section['enabled'],
                'content' => $content,
                'style' => $style,
            ];
        }

        $links = array_map(static fn (array $link): array => [
            'id' => $link['id'],
            'type' => $link['type'],
            'label' => trim($link['label']),
            'url' => trim($link['url']),
        ], $validated['footer']['links'] ?? []);

        $elements = array_map(static fn (array $element): array => [
            'target' => $element['target'],
            'content' => $element['content'] ?? null,
            'style' => array_intersect_key($element['style'] ?? [], array_flip([
                'color', 'backgroundColor', 'borderColor', 'fontSize', 'borderRadius', 'paddingX', 'paddingY', 'opacity',
                'position', 'x', 'y', 'zIndex', 'width', 'height', 'minWidth', 'maxWidth', 'minHeight', 'maxHeight',
                'fontFamily', 'fontWeight', 'lineHeight', 'letterSpacing', 'wordSpacing', 'textAlign', 'textTransform',
                'textDecoration', 'textShadow', 'borderWidth', 'borderStyle', 'boxShadow', 'marginX', 'marginY', 'gap',
                'rotation', 'overflow', 'objectFit', 'display', 'boxSizing', 'flexDirection', 'justifyContent', 'alignItems',
                'verticalAlign', 'whiteSpace', 'wordBreak', 'textOverflow', 'filter',
            ])),
        ], $validated['elements'] ?? []);

        $stickers = array_map(static fn (array $sticker): array => [
            'id' => $sticker['id'],
            'emoji' => $sticker['emoji'] ?? null,
            'imagePath' => $sticker['imagePath'] ?? null,
            'x' => (float) $sticker['x'],
            'y' => (float) $sticker['y'],
            'size' => (int) $sticker['size'],
            'rotation' => (float) $sticker['rotation'],
        ], $validated['stickers'] ?? []);

        return [
            'version' => StorefrontLayout::VERSION,
            'sections' => $sections,
            'footer' => [
                'copyrightText' => trim((string) ($validated['footer']['copyrightText'] ?? '')),
                'links' => $links,
            ],
            'elements' => $elements,
            'stickers' => $stickers,
        ];
    }

    private function sectionImagePaths(array $config): array
    {
        return collect($config['sections'] ?? [])
            ->map(fn ($section) => data_get($section, 'content.imagePath'))
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function stickerImagePaths(array $config): array
    {
        return collect($config['stickers'] ?? [])
            ->map(fn ($sticker) => data_get($sticker, 'imagePath'))
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function isSafeStorefrontUrl(string $url): bool
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && filled($parts['host'] ?? null);
    }

    private function deleteStoredImage(?string $path): void
    {
        app(ImageUploadService::class)->delete($path);
    }
}

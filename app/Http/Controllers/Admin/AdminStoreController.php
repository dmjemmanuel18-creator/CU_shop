<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminStoreController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $verification = trim((string) $request->query('verification', 'all'));
        $status = trim((string) $request->query('status', 'all'));

        $query = Store::query()
            ->with([
                'user:id,name,email,is_suspended,email_verified_at',
                'members:id,name,email,is_suspended,email_verified_at',
                'verificationRequests' => fn ($q) => $q->latest(),
            ])
            ->withCount(['products', 'orders'])
            ->latest();

        if (in_array($verification, ['pending', 'verified', 'rejected'], true)) {
            $query->where('verification_status', $verification);
        } else {
            $verification = 'all';
        }

        if ($status === 'suspended') {
            $query->whereNotNull('suspended_at');
        } elseif ($status === 'inactive') {
            $query->where(fn ($q) => $q->where('is_active', false)->orWhere('status', '!=', 'active'));
        } elseif ($status === 'active') {
            $query->active();
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->where(function ($stores) use ($search): void {
                $stores->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('members', fn ($m) => $m->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $stores = $query->paginate(20)->withQueryString()->through(function (Store $store) {
            $latestVerification = $store->verificationRequests->first();
            $linkedAccounts = collect();

            if ($store->user) {
                $linkedAccounts->push([
                    'id' => (int) $store->user->id,
                    'name' => $store->user->name,
                    'email' => $store->user->email,
                    'accessRole' => 'owner',
                    'emailVerified' => $store->user->hasVerifiedEmail(),
                    'isSuspended' => (bool) $store->user->is_suspended,
                ]);
            }

            foreach ($store->members as $member) {
                if ($store->user && (int) $member->id === (int) $store->user->id) {
                    continue;
                }
                $linkedAccounts->push([
                    'id' => (int) $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'accessRole' => (string) ($member->pivot?->role ?: 'manager'),
                    'emailVerified' => $member->hasVerifiedEmail(),
                    'isSuspended' => (bool) $member->is_suspended,
                ]);
            }

            return [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'tagline' => $store->tagline,
                'bio' => $store->bio,
                'category' => $store->category,
                'businessType' => $store->business_type ?: 'products',
                'campusZone' => $store->campus_zone,
                'whatsappNumber' => $store->whatsapp_number,
                'telegramHandle' => $store->telegram_handle,
                'instagramHandle' => $store->instagram_handle,
                'snapchatHandle' => $store->snapchat_handle,
                'tiktokHandle' => $store->tiktok_handle,
                'offersPickup' => (bool) $store->offers_pickup,
                'offersDelivery' => (bool) $store->offers_delivery,
                'pickupLocation' => $store->pickup_location,
                'prepTime' => $store->prep_or_delivery_time,
                'operatingHours' => $store->operating_hours,
                'accentColor' => $store->accent_color ?: '#059669',
                'announcementBanner' => $store->announcement_banner,
                'returnPolicy' => $store->return_policy,
                'orderInstructions' => $store->order_instructions,
                'status' => $store->status,
                'isActive' => (bool) $store->is_active,
                'billingTier' => $store->billing_tier,
                'verificationStatus' => $store->verification_status,
                'verificationNote' => $store->verification_note,
                'isSuspended' => $store->suspended_at !== null,
                'suspensionReason' => $store->suspension_reason,
                'ownerId' => (int) $store->user_id,
                'ownerName' => $store->user?->name ?? 'Unknown',
                'ownerEmail' => $store->user?->email ?? '',
                'linkedAccounts' => $linkedAccounts->values(),
                'productsCount' => (int) $store->products_count,
                'ordersCount' => (int) $store->orders_count,
                'createdAt' => $store->created_at?->toIso8601String(),
                'latestVerification' => $latestVerification ? [
                    'id' => (int) $latestVerification->id,
                    'method' => $latestVerification->method,
                    'status' => $latestVerification->status,
                    'studentEmail' => $latestVerification->student_email,
                    'documentType' => $latestVerification->document_type,
                    'hasDocument' => filled($latestVerification->document_path),
                    'hasSelfie' => filled($latestVerification->selfie_path),
                    'createdAt' => $latestVerification->created_at?->toIso8601String(),
                ] : null,
            ];
        });

        return Inertia::render('Admin/Stores', [
            'badges' => AdminContext::badges(),
            'stores' => $stores,
            'search' => $search,
            'verificationFilter' => $verification,
            'statusFilter' => $status,
            'categories' => Store::CATEGORIES,
            'campusZones' => Store::CAMPUS_ZONES,
            'businessTypes' => Store::BUSINESS_TYPES,
            'userOptions' => User::query()
                ->where('is_suspended', false)
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'email', 'role'])
                ->map(fn (User $u) => [
                    'id' => (int) $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                ])->values(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $ownerMode = $request->input('owner_mode', 'existing');

        $validated = $request->validate([
            'owner_mode' => ['required', Rule::in(['existing', 'create'])],
            'owner_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'owner_name' => ['required_if:owner_mode,create', 'nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_password' => ['required_if:owner_mode,create', 'nullable', 'string', 'min:8', 'max:120'],
            'grant_shop_access' => ['nullable', 'boolean'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', 'string', Rule::in(Store::CATEGORIES)],
            'business_type' => ['nullable', 'string', Rule::in(array_keys(Store::BUSINESS_TYPES))],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:80'],
            'snapchat_handle' => ['nullable', 'string', 'max:80'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'tiktok_handle' => ['nullable', 'string', 'max:80'],
            'offers_pickup' => ['nullable', 'boolean'],
            'offers_delivery' => ['nullable', 'boolean'],
            'pickup_location' => ['nullable', 'string', 'max:120'],
            'prep_or_delivery_time' => ['nullable', 'string', 'max:60'],
            'operating_hours' => ['nullable', 'string', 'max:120'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'announcement_banner' => ['nullable', 'string', 'max:240'],
            'return_policy' => ['nullable', 'string', 'max:1000'],
            'order_instructions' => ['nullable', 'string', 'max:1000'],
            'billing_tier' => ['required', Rule::in(['basic', 'paid'])],
            'status' => ['required', Rule::in(['active', 'draft'])],
            'is_active' => ['nullable', 'boolean'],
            'verification_status' => ['required', Rule::in(['pending', 'verified', 'rejected'])],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $rawSlug = filled($validated['slug'] ?? null)
            ? Str::slug((string) $validated['slug'])
            : Str::slug($validated['name']);
        if ($rawSlug === '' || in_array($rawSlug, Store::RESERVED_SLUGS, true)) {
            throw ValidationException::withMessages(['slug' => 'Choose a valid non-reserved store URL slug.']);
        }
        if (Store::where('slug', $rawSlug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'This store URL slug is already taken.']);
        }

        $ownerEmail = strtolower(trim((string) ($validated['owner_email'] ?? '')));
        $grantAccess = $request->boolean('grant_shop_access', true);
        $provisioned = null;

        $store = DB::transaction(function () use (
            $request,
            $validated,
            $ownerMode,
            $ownerEmail,
            $rawSlug,
            $grantAccess,
            &$provisioned,
        ): Store {
            if ($ownerMode === 'create') {
                if ($ownerEmail === '') {
                    throw ValidationException::withMessages(['owner_email' => 'Enter a Gmail/email address for the new shop owner.']);
                }
                if (User::whereRaw('LOWER(email) = ?', [$ownerEmail])->exists()) {
                    throw ValidationException::withMessages(['owner_email' => 'An account with this email already exists. Switch to linking an existing account.']);
                }

                $owner = User::create([
                    'name' => trim((string) $validated['owner_name']),
                    'email' => $ownerEmail,
                    'password' => $validated['owner_password'],
                    'role' => 'vendor',
                    'seller_tier' => $grantAccess ? $validated['billing_tier'] : 'none',
                    'seller_plan_selected' => true,
                    'paystack_subscription_status' => $grantAccess ? 'active' : null,
                    'paystack_subscription_next_payment_at' => $grantAccess ? now()->addDays(30) : null,
                ]);
                $owner->forceFill(['email_verified_at' => now()])->save();

                $provisioned = [
                    'email' => $owner->email,
                    'password' => (string) $validated['owner_password'],
                    'storeName' => trim($validated['name']),
                    'storeSlug' => $rawSlug,
                    'role' => 'owner',
                    'loginUrl' => route('login.show', ['redirect' => '/seller-admin?store=' . $rawSlug]),
                ];
            } else {
                $owner = null;
                if (! empty($validated['owner_user_id'])) {
                    $owner = User::find($validated['owner_user_id']);
                } elseif ($ownerEmail !== '') {
                    $owner = User::whereRaw('LOWER(email) = ?', [$ownerEmail])->first();
                }

                if (! $owner) {
                    throw ValidationException::withMessages(['owner_email' => 'Select an existing user or enter their email address.']);
                }

                $this->ensureVendorAccess($owner, $validated['billing_tier'], $grantAccess);
            }

            return Store::create([
                'user_id' => $owner->id,
                'name' => trim($validated['name']),
                'slug' => $rawSlug,
                'tagline' => filled($validated['tagline'] ?? null) ? trim((string) $validated['tagline']) : null,
                'bio' => filled($validated['bio'] ?? null) ? trim((string) $validated['bio']) : null,
                'category' => $validated['category'],
                'business_type' => $validated['business_type'] ?? 'products',
                'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
                'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : '',
                'telegram_handle' => filled($validated['telegram_handle'] ?? null) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null,
                'snapchat_handle' => filled($validated['snapchat_handle'] ?? null) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null,
                'instagram_handle' => filled($validated['instagram_handle'] ?? null) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null,
                'tiktok_handle' => filled($validated['tiktok_handle'] ?? null) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null,
                'accepts_whatsapp_orders' => filled($validated['whatsapp_number'] ?? null),
                'offers_pickup' => $request->boolean('offers_pickup', true),
                'offers_delivery' => $request->boolean('offers_delivery', false),
                'pickup_location' => filled($validated['pickup_location'] ?? null) ? trim((string) $validated['pickup_location']) : (($validated['campus_zone'] ?? null) ?: null),
                'prep_or_delivery_time' => filled($validated['prep_or_delivery_time'] ?? null) ? trim((string) $validated['prep_or_delivery_time']) : null,
                'operating_hours' => filled($validated['operating_hours'] ?? null) ? trim((string) $validated['operating_hours']) : null,
                'accent_color' => filled($validated['accent_color'] ?? null) ? trim((string) $validated['accent_color']) : '#059669',
                'announcement_banner' => filled($validated['announcement_banner'] ?? null) ? trim((string) $validated['announcement_banner']) : null,
                'return_policy' => filled($validated['return_policy'] ?? null) ? trim((string) $validated['return_policy']) : null,
                'order_instructions' => filled($validated['order_instructions'] ?? null) ? trim((string) $validated['order_instructions']) : null,
                'billing_tier' => $validated['billing_tier'],
                'status' => $validated['status'],
                'is_active' => $request->boolean('is_active', true),
                'verification_status' => $validated['verification_status'],
                'verified_at' => $validated['verification_status'] === 'verified' ? now() : null,
                'verification_expires_at' => $validated['verification_status'] === 'verified' ? Store::verificationExpiryDate() : null,
            ]);
        });

        $audit->log(
            actor: $request->user(),
            action: 'store.created',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'] ?? 'Created shop via platform admin console.',
            after: ['slug' => $store->slug, 'owner_id' => $store->user_id, 'billing_tier' => $store->billing_tier],
            request: $request,
        );

        $redirect = back()->with('status', "Shop \"{$store->name}\" created.");
        if ($provisioned !== null) {
            $redirect->with('provisionedCredentials', $provisioned);
        }

        return $redirect;
    }

    public function update(Request $request, Store $store, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', 'string', Rule::in(Store::CATEGORIES)],
            'business_type' => ['nullable', 'string', Rule::in(array_keys(Store::BUSINESS_TYPES))],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:80'],
            'snapchat_handle' => ['nullable', 'string', 'max:80'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'tiktok_handle' => ['nullable', 'string', 'max:80'],
            'offers_pickup' => ['nullable', 'boolean'],
            'offers_delivery' => ['nullable', 'boolean'],
            'pickup_location' => ['nullable', 'string', 'max:120'],
            'prep_or_delivery_time' => ['nullable', 'string', 'max:60'],
            'operating_hours' => ['nullable', 'string', 'max:120'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'announcement_banner' => ['nullable', 'string', 'max:240'],
            'return_policy' => ['nullable', 'string', 'max:1000'],
            'order_instructions' => ['nullable', 'string', 'max:1000'],
            'billing_tier' => ['required', Rule::in(['basic', 'paid'])],
            'status' => ['required', Rule::in(['active', 'draft'])],
            'is_active' => ['nullable', 'boolean'],
            'verification_status' => ['required', Rule::in(['pending', 'verified', 'rejected'])],
            'verification_note' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $slug = Str::slug($validated['slug']);
        if ($slug === '' || in_array($slug, Store::RESERVED_SLUGS, true)) {
            throw ValidationException::withMessages(['slug' => 'Choose a valid non-reserved store URL slug.']);
        }
        if (Store::where('slug', $slug)->whereKeyNot($store->id)->exists()) {
            throw ValidationException::withMessages(['slug' => 'This store URL slug is already taken.']);
        }

        $before = [
            'name' => $store->name,
            'slug' => $store->slug,
            'billing_tier' => $store->billing_tier,
            'status' => $store->status,
            'is_active' => (bool) $store->is_active,
        ];

        $store->update([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'tagline' => filled($validated['tagline'] ?? null) ? trim((string) $validated['tagline']) : null,
            'bio' => filled($validated['bio'] ?? null) ? trim((string) $validated['bio']) : null,
            'category' => $validated['category'],
            'business_type' => $validated['business_type'] ?? $store->business_type,
            'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : '',
            'telegram_handle' => filled($validated['telegram_handle'] ?? null) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null,
            'snapchat_handle' => filled($validated['snapchat_handle'] ?? null) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null,
            'instagram_handle' => filled($validated['instagram_handle'] ?? null) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null,
            'tiktok_handle' => filled($validated['tiktok_handle'] ?? null) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null,
            'accepts_whatsapp_orders' => filled($validated['whatsapp_number'] ?? null),
            'offers_pickup' => $request->boolean('offers_pickup'),
            'offers_delivery' => $request->boolean('offers_delivery'),
            'pickup_location' => filled($validated['pickup_location'] ?? null) ? trim((string) $validated['pickup_location']) : null,
            'prep_or_delivery_time' => filled($validated['prep_or_delivery_time'] ?? null) ? trim((string) $validated['prep_or_delivery_time']) : null,
            'operating_hours' => filled($validated['operating_hours'] ?? null) ? trim((string) $validated['operating_hours']) : null,
            'accent_color' => filled($validated['accent_color'] ?? null) ? trim((string) $validated['accent_color']) : '#059669',
            'announcement_banner' => filled($validated['announcement_banner'] ?? null) ? trim((string) $validated['announcement_banner']) : null,
            'return_policy' => filled($validated['return_policy'] ?? null) ? trim((string) $validated['return_policy']) : null,
            'order_instructions' => filled($validated['order_instructions'] ?? null) ? trim((string) $validated['order_instructions']) : null,
            'billing_tier' => $validated['billing_tier'],
            'status' => $validated['status'],
            'is_active' => $request->boolean('is_active'),
            'verification_status' => $validated['verification_status'],
            'verified_at' => $validated['verification_status'] === 'verified' ? ($store->verified_at ?? now()) : null,
            'verification_expires_at' => $validated['verification_status'] === 'verified'
                ? ($store->verification_expires_at && ! $store->isVerificationExpired() ? $store->verification_expires_at : Store::verificationExpiryDate())
                : null,
            'verification_note' => filled($validated['verification_note'] ?? null) ? trim((string) $validated['verification_note']) : $store->verification_note,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'store.updated',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'] ?? 'Updated shop details via admin console.',
            before: $before,
            after: [
                'name' => $store->name,
                'slug' => $store->slug,
                'billing_tier' => $store->billing_tier,
                'status' => $store->status,
                'is_active' => (bool) $store->is_active,
            ],
            request: $request,
        );

        return back()->with('status', "Shop \"{$store->name}\" updated.");
    }

    public function destroy(Request $request, Store $store, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['name' => $store->name, 'slug' => $store->slug, 'owner_id' => $store->user_id];
        $deletedId = (int) $store->id;
        $deletedName = $store->name;

        $store->delete();

        $audit->log(
            actor: $request->user(),
            action: 'store.deleted',
            targetType: 'store',
            targetId: $deletedId,
            reason: $validated['reason'] ?? 'Deleted shop via platform admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Shop \"{$deletedName}\" deleted.");
    }

    public function grantAccess(Request $request, Store $store, AuditLogger $audit): RedirectResponse
    {
        $mode = $request->input('mode', 'create');
        $normalizedEmail = strtolower(trim((string) $request->input('email', '')));
        $request->merge(['email' => $normalizedEmail]);

        $validated = $request->validate([
            'mode' => ['required', Rule::in(['create', 'link'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required_if:mode,create', 'nullable', 'string', 'max:255'],
            'email' => [$mode === 'create' ? 'required' : 'nullable', 'email', 'max:255'],
            'password' => ['required_if:mode,create', 'nullable', 'string', 'min:8', 'max:120'],
            'new_password' => ['nullable', 'string', 'min:8', 'max:120'],
            'access_role' => ['required', Rule::in(['owner', 'manager'])],
            'grant_shop_access' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $grantShopAccess = $request->boolean('grant_shop_access', true);
        $provisioned = null;
        $targetUser = null;

        DB::transaction(function () use (
            $request,
            $store,
            $validated,
            $mode,
            $normalizedEmail,
            $grantShopAccess,
            &$provisioned,
            &$targetUser,
        ): void {
            if ($mode === 'create') {
                if (User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
                    throw ValidationException::withMessages(['email' => 'An account with this email already exists. Switch to Link existing Gmail instead.']);
                }

                $targetUser = User::create([
                    'name' => trim((string) $validated['name']),
                    'email' => $normalizedEmail,
                    'password' => $validated['password'],
                    'role' => 'vendor',
                    'seller_tier' => $grantShopAccess ? ($store->billing_tier === 'paid' ? 'paid' : 'basic') : 'none',
                    'seller_plan_selected' => true,
                    'paystack_subscription_status' => $grantShopAccess ? 'active' : null,
                    'paystack_subscription_next_payment_at' => $grantShopAccess ? now()->addDays(30) : null,
                ]);
                $targetUser->forceFill(['email_verified_at' => now()])->save();

                $provisioned = [
                    'email' => $targetUser->email,
                    'password' => (string) $validated['password'],
                    'storeName' => $store->name,
                    'storeSlug' => $store->slug,
                    'role' => $validated['access_role'],
                    'loginUrl' => route('login.show', ['redirect' => '/seller-admin?store=' . $store->slug]),
                ];
            } else {
                if (! empty($validated['user_id'])) {
                    $targetUser = User::find($validated['user_id']);
                } elseif ($normalizedEmail !== '') {
                    $targetUser = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
                }

                if (! $targetUser) {
                    throw ValidationException::withMessages(['email' => 'No user matched that email address or selection.']);
                }

                $this->ensureVendorAccess($targetUser, $store->billing_tier, $grantShopAccess);

                if (filled($validated['new_password'] ?? null)) {
                    $targetUser->forceFill(['password' => $validated['new_password']])->save();
                    $provisioned = [
                        'email' => $targetUser->email,
                        'password' => (string) $validated['new_password'],
                        'storeName' => $store->name,
                        'storeSlug' => $store->slug,
                        'role' => $validated['access_role'],
                        'loginUrl' => route('login.show', ['redirect' => '/seller-admin?store=' . $store->slug]),
                    ];
                }
            }

            if ($validated['access_role'] === 'owner') {
                $previousOwnerId = (int) $store->user_id;
                $store->update(['user_id' => $targetUser->id]);
                $store->members()->detach($targetUser->id);

                if ($previousOwnerId > 0 && $previousOwnerId !== (int) $targetUser->id) {
                    $store->members()->syncWithoutDetaching([
                        $previousOwnerId => [
                            'role' => 'manager',
                            'granted_by' => $request->user()->id,
                        ],
                    ]);
                }
            } else {
                if ((int) $store->user_id !== (int) $targetUser->id) {
                    $store->members()->syncWithoutDetaching([
                        $targetUser->id => [
                            'role' => 'manager',
                            'granted_by' => $request->user()->id,
                        ],
                    ]);
                }
            }
        });

        $audit->log(
            actor: $request->user(),
            action: $mode === 'create' ? 'store.login_provisioned' : 'store.access_linked',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'] ?? "Granted {$validated['access_role']} access for {$targetUser->email}.",
            after: [
                'user_id' => (int) $targetUser->id,
                'email' => $targetUser->email,
                'access_role' => $validated['access_role'],
            ],
            request: $request,
        );

        $redirect = back()->with('status', "Linked {$targetUser->email} ({$validated['access_role']}) to {$store->name}.");
        if ($provisioned !== null) {
            $redirect->with('provisionedCredentials', $provisioned);
        }

        return $redirect;
    }

    public function updateAccess(Request $request, Store $store, User $user, AuditLogger $audit): RedirectResponse
    {
        abort_unless($store->isManagedBy($user), 404);

        $validated = $request->validate([
            'access_role' => ['required', Rule::in(['owner', 'manager'])],
            'new_password' => ['nullable', 'string', 'min:8', 'max:120'],
            'grant_shop_access' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        if ((int) $store->user_id === (int) $user->id && $validated['access_role'] === 'manager') {
            throw ValidationException::withMessages(['access_role' => 'Promote another linked account to owner before changing the primary owner to manager.']);
        }

        $provisioned = null;
        $grantShopAccess = $request->boolean('grant_shop_access', true);

        DB::transaction(function () use (
            $request,
            $store,
            $user,
            $validated,
            $grantShopAccess,
            &$provisioned,
        ): void {
            $this->ensureVendorAccess($user, $store->billing_tier, $grantShopAccess);

            if (filled($validated['new_password'] ?? null)) {
                $user->forceFill(['password' => $validated['new_password']])->save();
                $provisioned = [
                    'email' => $user->email,
                    'password' => (string) $validated['new_password'],
                    'storeName' => $store->name,
                    'storeSlug' => $store->slug,
                    'role' => $validated['access_role'],
                    'loginUrl' => route('login.show', ['redirect' => '/seller-admin?store=' . $store->slug]),
                ];
            }

            if ($validated['access_role'] === 'owner' && (int) $store->user_id !== (int) $user->id) {
                $previousOwnerId = (int) $store->user_id;
                $store->update(['user_id' => $user->id]);
                $store->members()->detach($user->id);

                if ($previousOwnerId > 0) {
                    $store->members()->syncWithoutDetaching([
                        $previousOwnerId => [
                            'role' => 'manager',
                            'granted_by' => $request->user()->id,
                        ],
                    ]);
                }
            }
        });

        $audit->log(
            actor: $request->user(),
            action: 'store.access_updated',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'] ?? "Updated shop access for {$user->email}.",
            after: [
                'user_id' => (int) $user->id,
                'email' => $user->email,
                'access_role' => $validated['access_role'],
                'password_reset' => filled($validated['new_password'] ?? null),
            ],
            request: $request,
        );

        $redirect = back()->with('status', "Updated {$user->email} access on {$store->name}.");
        if ($provisioned !== null) {
            $redirect->with('provisionedCredentials', $provisioned);
        }

        return $redirect;
    }

    public function revokeAccess(Request $request, Store $store, User $user, AuditLogger $audit): RedirectResponse
    {
        if ((int) $store->user_id === (int) $user->id) {
            throw ValidationException::withMessages(['user' => 'Transfer store ownership to another account before unlinking the primary owner.']);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $store->members()->detach($user->id);

        $audit->log(
            actor: $request->user(),
            action: 'store.access_revoked',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'] ?? "Revoked shop access for {$user->email}.",
            before: ['user_id' => (int) $user->id, 'email' => $user->email],
            request: $request,
        );

        return back()->with('status', "Removed {$user->email} access from {$store->name}.");
    }

    public function storeVerificationRequest(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'method' => ['required', Rule::in(['student_email', 'document'])],
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'student_email' => ['nullable', 'email', 'max:255'],
            'document_type' => ['nullable', 'string', 'max:60'],
            'matric_number' => ['nullable', 'string', 'max:60'],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $store = Store::findOrFail($validated['store_id']);
        $vr = StoreVerificationRequest::create([
            'store_id' => $store->id,
            'user_id' => $store->user_id,
            'method' => $validated['method'],
            'status' => $validated['status'],
            'student_email' => ($validated['student_email'] ?? null) ?: null,
            'document_type' => ($validated['document_type'] ?? null) ?: null,
            'matric_number' => ($validated['matric_number'] ?? null) ?: null,
            'review_note' => ($validated['review_note'] ?? null) ?: null,
            'reviewed_by' => $validated['status'] !== 'pending' ? $request->user()->id : null,
            'reviewed_at' => $validated['status'] !== 'pending' ? now() : null,
        ]);

        if (in_array($validated['status'], ['approved', 'rejected'], true)) {
            $isApproved = $validated['status'] === 'approved';
            $store->update([
                'verification_status' => $isApproved ? 'verified' : 'rejected',
                'verified_at' => $isApproved ? now() : null,
                'verification_expires_at' => $isApproved ? Store::verificationExpiryDate() : null,
                'verification_note' => ($validated['review_note'] ?? null) ?: $store->verification_note,
            ]);
        }

        $audit->log(
            actor: $request->user(),
            action: 'verification_request.created',
            targetType: 'store_verification_request',
            targetId: (int) $vr->id,
            reason: $validated['review_note'] ?? 'Created verification record via admin console.',
            after: ['store_id' => $store->id, 'status' => $vr->status],
            request: $request,
        );

        return back()->with('status', "Verification request #{$vr->id} created.");
    }

    public function updateVerificationRequest(
        Request $request,
        StoreVerificationRequest $verificationRequest,
        AuditLogger $audit,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'student_email' => ['nullable', 'email', 'max:255'],
            'document_type' => ['nullable', 'string', 'max:60'],
            'matric_number' => ['nullable', 'string', 'max:60'],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $before = ['status' => $verificationRequest->status];
        $verificationRequest->loadMissing(['store', 'user']);
        $verificationRequest->update([
            'status' => $validated['status'],
            'student_email' => ($validated['student_email'] ?? null) ?: null,
            'document_type' => ($validated['document_type'] ?? null) ?: null,
            'matric_number' => ($validated['matric_number'] ?? null) ?: null,
            'review_note' => ($validated['review_note'] ?? null) ?: null,
            'reviewed_by' => $validated['status'] !== 'pending' ? $request->user()->id : null,
            'reviewed_at' => $validated['status'] !== 'pending' ? now() : null,
        ]);

        $mappedStatus = match ($validated['status']) {
            'approved' => 'verified',
            'rejected' => 'rejected',
            default => 'pending',
        };

        if ($verificationRequest->store) {
            $verificationRequest->store->update([
                'verification_status' => $mappedStatus,
                'verified_at' => $mappedStatus === 'verified' ? now() : ($mappedStatus === 'pending' ? $verificationRequest->store->verified_at : null),
                'verification_expires_at' => $mappedStatus === 'verified' ? Store::verificationExpiryDate() : ($mappedStatus === 'pending' ? $verificationRequest->store->verification_expires_at : null),
                'verification_note' => ($validated['review_note'] ?? null) ?: $verificationRequest->store->verification_note,
            ]);
        } elseif ($verificationRequest->user) {
            $directUser = $verificationRequest->user;
            $directUser->forceFill([
                'direct_verification_status' => $mappedStatus,
                'direct_verified_at' => $mappedStatus === 'verified' ? now() : ($mappedStatus === 'pending' ? $directUser->direct_verified_at : null),
                'direct_verification_expires_at' => $mappedStatus === 'verified' ? Store::verificationExpiryDate() : ($mappedStatus === 'pending' ? $directUser->direct_verification_expires_at : null),
                'direct_verification_note' => ($validated['review_note'] ?? null) ?: $directUser->direct_verification_note,
            ])->save();
            $notifications->notifyDirectVerificationStatus($directUser, $mappedStatus, ($validated['review_note'] ?? null) ?: null);
        }

        $audit->log(
            actor: $request->user(),
            action: 'verification_request.updated',
            targetType: 'store_verification_request',
            targetId: (int) $verificationRequest->id,
            reason: $validated['review_note'] ?? 'Updated verification request via admin console.',
            before: $before,
            after: ['status' => $verificationRequest->status],
            request: $request,
        );

        return back()->with('status', "Verification request #{$verificationRequest->id} updated.");
    }

    public function destroyVerificationRequest(
        Request $request,
        StoreVerificationRequest $verificationRequest,
        AuditLogger $audit,
    ): RedirectResponse {
        $id = (int) $verificationRequest->id;
        foreach (['document_path', 'selfie_path'] as $col) {
            if (filled($verificationRequest->{$col}) && Storage::disk('local')->exists((string) $verificationRequest->{$col})) {
                Storage::disk('local')->delete((string) $verificationRequest->{$col});
            }
        }
        $verificationRequest->delete();

        $audit->log(
            actor: $request->user(),
            action: 'verification_request.deleted',
            targetType: 'store_verification_request',
            targetId: $id,
            reason: 'Deleted verification request via admin console.',
            request: $request,
        );

        return back()->with('status', "Verification request #{$id} deleted.");
    }

    public function verify(
        Request $request,
        Store $store,
        AuditLogger $audit,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        $validated = $request->validate([
            'verification_status' => ['required', Rule::in(['verified', 'rejected', 'pending'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['verification_status' => $store->verification_status];
        $store->update([
            'verification_status' => $validated['verification_status'],
            'verified_at' => $validated['verification_status'] === 'verified' ? now() : null,
            'verification_expires_at' => $validated['verification_status'] === 'verified' ? Store::verificationExpiryDate() : null,
            'verification_reminder_30d_sent_at' => $validated['verification_status'] === 'verified' ? null : $store->verification_reminder_30d_sent_at,
            'verification_reminder_7d_sent_at' => $validated['verification_status'] === 'verified' ? null : $store->verification_reminder_7d_sent_at,
            'verification_note' => $validated['reason'],
        ]);

        $latestPending = $store->verificationRequests()->where('status', 'pending')->latest()->first();
        if ($latestPending && in_array($validated['verification_status'], ['verified', 'rejected'], true)) {
            $latestPending->update([
                'status' => $validated['verification_status'] === 'verified' ? 'approved' : 'rejected',
                'review_note' => $validated['reason'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }

        $notifications->notifyStoreVerificationStatus($store, $validated['verification_status'], $validated['reason']);

        $audit->log(
            actor: $request->user(),
            action: "store.verification_{$validated['verification_status']}",
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['verification_status' => $validated['verification_status']],
            request: $request,
        );

        return back()->with('status', "{$store->name} verification updated to {$validated['verification_status']}.");
    }

    public function viewVerificationDocument(StoreVerificationRequest $verificationRequest, string $fileType): BinaryFileResponse
    {
        abort_unless(in_array($fileType, ['document', 'selfie'], true), 404);
        $path = $fileType === 'document' ? $verificationRequest->document_path : $verificationRequest->selfie_path;
        abort_unless(filled($path) && Storage::disk('local')->exists((string) $path), 404);

        $fullPath = Storage::disk('local')->path((string) $path);
        $filename = basename($fullPath);
        $mime = Storage::disk('local')->mimeType((string) $path)
            ?: (str_ends_with(strtolower($filename), '.pdf') ? 'application/pdf' : 'application/octet-stream');

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function suspend(Request $request, Store $store, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_active' => (bool) $store->is_active, 'suspended_at' => $store->suspended_at?->toIso8601String()];
        $store->update([
            'is_active' => false,
            'suspended_at' => now(),
            'suspension_reason' => $validated['reason'],
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'store.suspended',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_active' => false, 'suspended' => true],
            request: $request,
        );

        $notifications->notifyStoreModerationChanged($store->fresh() ?? $store, 'suspended', $validated['reason']);

        return back()->with('status', "{$store->name} has been suspended.");
    }

    public function reactivate(Request $request, Store $store, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_active' => (bool) $store->is_active, 'suspended_at' => $store->suspended_at?->toIso8601String()];
        $store->update([
            'is_active' => true,
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'store.reactivated',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_active' => true, 'suspended' => false],
            request: $request,
        );

        $notifications->notifyStoreModerationChanged($store->fresh() ?? $store, 'reactivated', $validated['reason']);

        return back()->with('status', "{$store->name} has been reactivated.");
    }

    private function ensureVendorAccess(User $user, string $storeBillingTier, bool $grantShopAccess): void
    {
        $updates = [];
        if ($user->role === 'customer') {
            $updates['role'] = 'vendor';
        }
        if ($user->email_verified_at === null) {
            $updates['email_verified_at'] = now();
        }
        if ($grantShopAccess && ! $user->hasActiveShopPlan()) {
            $updates['seller_tier'] = $storeBillingTier === 'paid' ? 'paid' : 'basic';
            $updates['seller_plan_selected'] = true;
            $updates['paystack_subscription_status'] = 'active';
            $updates['paystack_subscription_next_payment_at'] = now()->addDays(30);
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }
    }
}

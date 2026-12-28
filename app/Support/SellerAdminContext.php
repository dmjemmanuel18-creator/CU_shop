<?php

namespace App\Support;

use App\Models\Store;
use App\Services\AdminDemoStoreService;
use App\Services\PlanBenefitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SellerAdminContext
{
    public static function resolveStore(Request $request): Store|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $demoStore = null;
        if ($user->isAdmin()) {
            $demoStore = app(AdminDemoStoreService::class)->ensureFor($user);
        }

        $stores = $user->isAdmin()
            ? $user->accessibleStores()
            : $user->accessibleStores()->whereNull('stores.locked_at');
        $slug = trim((string) $request->query('store', ''));

        if ($slug !== '') {
            return $stores->where('slug', $slug)->firstOrFail();
        }

        if ($demoStore) {
            return $demoStore;
        }

        $store = $stores->latest()->first();
        if ($store) {
            return $store;
        }

        if ($user->role !== 'vendor' && $user->role !== 'customer') {
            abort(403);
        }

        if (! $user->hasActiveManagedShopAccess()) {
            return $request->session()->get('shop_setup_available') === true
                ? redirect()->route('seller-plan.show', ['from' => 'signup'])
                : redirect()->route('selling-options.show');
        }

        if ($user->hasActiveShopPlan()) {
            return static::createDraftStoreForUser($user);
        }

        return $request->session()->get('shop_setup_available') === true
            ? redirect()->route('stores.create')
            : redirect()->route('selling-options.show');
    }

    private static function createDraftStoreForUser($user): Store
    {
        $baseSlug = Str::slug($user->name . '-shop');
        if (strlen($baseSlug) < 3 || in_array($baseSlug, Store::RESERVED_SLUGS, true)) {
            $baseSlug = 'campus-shop';
        }
        $slug = substr($baseSlug, 0, 50) . '-' . Str::lower(Str::random(5));
        while (Store::where('slug', $slug)->exists()) {
            $slug = substr($baseSlug, 0, 50) . '-' . Str::lower(Str::random(5));
        }

        $displayName = trim((string) $user->name);
        $storeName = $displayName !== '' ? "{$displayName}'s Shop" : 'My Campus Shop';

        return $user->stores()->create([
            'name' => $storeName,
            'slug' => $slug,
            'whatsapp_number' => $user->whatsapp_number ?: $user->phone,
            'telegram_handle' => $user->telegram_handle,
            'snapchat_handle' => $user->snapchat_handle,
            'instagram_handle' => $user->instagram_handle,
            'tiktok_handle' => $user->tiktok_handle,
            'campus_zone' => $user->campus_zone,
            'pickup_location' => $user->pickup_location,
            'offers_pickup' => (bool) $user->offers_pickup,
            'category' => Store::CATEGORIES[0],
            'business_type' => 'products',
            'status' => 'draft',
            'billing_tier' => $user->hasActiveProPlan() ? 'paid' : 'basic',
            'is_active' => false,
            'verification_status' => 'pending',
        ]);
    }

    public static function pageProps(Request $request, Store $activeStore): array
    {
        $stores = ($request->user()->isAdmin()
            ? $request->user()->accessibleStores()
            : $request->user()->accessibleStores()->whereNull('stores.locked_at'))
            ->withCount(['products', 'orders'])
            ->latest()
            ->get();
        $matched = $stores->firstWhere('id', $activeStore->id);
        $owner = $activeStore->relationLoaded('user') ? $activeStore->user : $activeStore->user()->first();
        $subscriptionGrace = null;
        if ($owner && $owner->isInSubscriptionGracePeriod() && $owner->subscription_grace_ends_at) {
            $subscriptionGrace = [
                'endsAt' => $owner->subscription_grace_ends_at->toIso8601String(),
                'daysRemaining' => max(1, (int) ceil(now()->diffInSeconds($owner->subscription_grace_ends_at, false) / 86400)),
                'previousTier' => $owner->previous_seller_tier === 'paid' ? 'pro' : 'basic',
                'hasArchivedProDesign' => is_array($activeStore->archived_pro_design),
            ];
        }

        return [
            'subscriptionGrace' => $subscriptionGrace,
            'stores' => $stores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'status' => $store->status,
                'isActive' => (bool) $store->is_active,
                'isDemo' => (bool) $store->is_demo,
                'verificationStatus' => $store->verification_status,
                'billingTier' => $store->billing_tier,
                'productsCount' => (int) $store->products_count,
                'ordersCount' => (int) $store->orders_count,
            ])->values(),
            'activeStore' => [
                'id' => (int) $activeStore->id,
                'name' => $activeStore->name,
                'slug' => $activeStore->slug,
                'status' => $activeStore->status,
                'isActive' => (bool) $activeStore->is_active,
                'isDemo' => (bool) $activeStore->is_demo,
                'verificationStatus' => $activeStore->verification_status,
                'billingTier' => $activeStore->billing_tier,
                'category' => $activeStore->category,
                'tagline' => $activeStore->tagline,
                'subcategories' => $activeStore->subcategories ?? [],
                'logoUrl' => $activeStore->logo_url,
                'canUseQrCodes' => app(PlanBenefitService::class)->hasQrCodes($activeStore),
                'productsCount' => (int) ($matched?->products_count ?? $activeStore->products()->count()),
                'ordersCount' => (int) ($matched?->orders_count ?? $activeStore->orders()->count()),
            ],
        ];
    }
}

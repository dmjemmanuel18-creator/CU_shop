<?php

namespace App\Support;

use App\Models\Store;
use App\Services\AdminDemoStoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        $stores = $user->accessibleStores();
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

        if ($user->role !== 'vendor') {
            abort(403);
        }

        if (! $user->hasActiveManagedShopAccess()) {
            return $request->session()->get('shop_setup_available') === true
                ? redirect()->route('seller-plan.show', ['from' => 'signup'])
                : redirect()->route('selling-options.show');
        }

        return $request->session()->get('shop_setup_available') === true
            ? redirect()->route('stores.create')
            : redirect()->route('selling-options.show');
    }

    public static function pageProps(Request $request, Store $activeStore): array
    {
        $stores = $request->user()->accessibleStores()->withCount(['products', 'orders'])->latest()->get();
        $matched = $stores->firstWhere('id', $activeStore->id);

        return [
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
                'productsCount' => (int) ($matched?->products_count ?? $activeStore->products()->count()),
                'ordersCount' => (int) ($matched?->orders_count ?? $activeStore->orders()->count()),
            ],
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FavoriteController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $tab = trim((string) $request->query('tab', 'all'));
        if (! in_array($tab, ['all', 'stores', 'products'], true)) {
            $tab = 'all';
        }

        $favorites = $user->favorites()->latest()->get();

        $storeIds = $favorites->where('favoritable_type', 'store')->pluck('favoritable_id')->all();
        $productIds = $favorites->where('favoritable_type', 'product')->pluck('favoritable_id')->all();

        $storeQuery = Store::query()
            ->active()
            ->whereIn('id', $storeIds === [] ? [-1] : $storeIds)
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)]);

        if ($search !== '') {
            $storeQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('bio', 'like', "%{$search}%");
            });
        }

        $stores = $storeQuery
            ->paginate(12, ['*'], 'stores_page')
            ->withQueryString()
            ->through(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'bio' => $store->bio,
                'category' => $store->category,
                'verified' => $store->isVerified(),
                'billingTier' => $store->billing_tier,
                'productsCount' => (int) $store->products_count,
                'logoUrl' => $store->logo_url,
                'coverImageUrl' => $store->cover_image_url,
            ]);

        $productQuery = Product::query()
            ->with(['store.user', 'user'])
            ->whereIn('id', $productIds === [] ? [-1] : $productIds)
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->where(function ($query): void {
                $query->whereHas('store', fn ($s) => $s->active())
                    ->orWhere(fn ($sub) => $sub->availableAsStandalone()
                        ->where(function ($owner): void {
                            $owner->whereHas('user', fn ($u) => $u->where('is_suspended', false))
                                ->orWhereHas('store.user', fn ($u) => $u->where('is_suspended', false));
                        }));
            });

        if ($search !== '') {
            $productQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $products = $productQuery
            ->paginate(12, ['*'], 'products_page')
            ->withQueryString()
            ->through(function (Product $product) {
                $isStandalone = $product->isSoldAsStandalone();
                $seller = $isStandalone ? $product->resolveSeller() : null;

                return [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'description' => $product->description,
                    'subcategory' => $isStandalone
                        ? ($product->category ?: ($product->store?->category ?? Store::CATEGORIES[0]))
                        : $product->subcategory,
                    'promoTag' => $isStandalone ? null : $product->promo_tag,
                    'isPreorder' => (bool) $product->is_preorder,
                    'preorderDate' => $product->preorder_date?->toDateString(),
                    'price' => (float) $product->price,
                    'stock' => (int) $product->stock,
                    'imageUrl' => $product->imageUrl(),
                    'store' => $isStandalone ? [
                        'name' => ($seller?->name ?? 'Direct seller') . ' · Direct seller',
                        'slug' => 'seller-' . ($seller?->id ?? $product->user_id),
                        'category' => $product->category ?: ($product->store?->category ?? Store::CATEGORIES[0]),
                        'verified' => (bool) $seller?->isDirectVerified(),
                        'billingTier' => 'basic',
                        'isStandalone' => true,
                    ] : [
                        'name' => $product->store->name,
                        'slug' => $product->store->slug,
                        'category' => $product->store->category,
                        'verified' => $product->store->isVerified(),
                        'billingTier' => $product->store->billing_tier,
                        'isStandalone' => false,
                    ],
                ];
            });

        return Inertia::render('Favorites/Index', [
            'stores' => $stores,
            'products' => $products,
            'search' => $search,
            'tabFilter' => $tab,
        ]);
    }

    public function toggleStore(Request $request, Store $store): RedirectResponse|JsonResponse
    {
        abort_unless($store->is_active && $store->status === 'active' && $store->locked_at === null, 404);

        $favorited = $this->toggle($request->user()->id, 'store', $store->id);

        if ($request->expectsJson()) {
            return response()->json(['favorited' => $favorited]);
        }

        return back()->with('status', $favorited ? "Saved {$store->name} to favorites." : "Removed {$store->name} from favorites.");
    }

    public function toggleProduct(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless($product->is_active && $product->moderation_status !== 'hidden', 404);

        $favorited = $this->toggle($request->user()->id, 'product', $product->id);

        if ($request->expectsJson()) {
            return response()->json(['favorited' => $favorited]);
        }

        return back()->with('status', $favorited ? "Saved {$product->name} to favorites." : "Removed {$product->name} from favorites.");
    }

    private function toggle(int $userId, string $type, int $id): bool
    {
        $existing = Favorite::where('user_id', $userId)
            ->where('favoritable_type', $type)
            ->where('favoritable_id', $id)
            ->first();

        if ($existing) {
            $existing->delete();

            return false;
        }

        Favorite::create([
            'user_id' => $userId,
            'favoritable_type' => $type,
            'favoritable_id' => $id,
        ]);

        return true;
    }
}

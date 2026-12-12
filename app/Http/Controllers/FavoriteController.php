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
        $favorites = $user->favorites()->latest()->get();

        $storeIds = $favorites->where('favoritable_type', 'store')->pluck('favoritable_id')->all();
        $productIds = $favorites->where('favoritable_type', 'product')->pluck('favoritable_id')->all();

        $stores = $storeIds === []
            ? collect()
            : Store::query()
                ->active()
                ->whereIn('id', $storeIds)
                ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
                ->get()
                ->map(fn (Store $store) => [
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
                ])->values();

        $products = $productIds === []
            ? collect()
            : Product::query()
                ->with('store')
                ->whereIn('id', $productIds)
                ->where('is_active', true)
                ->where('moderation_status', '!=', 'hidden')
                ->whereHas('store', fn ($query) => $query->active())
                ->get()
                ->map(fn (Product $product) => [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'description' => $product->description,
                    'subcategory' => $product->subcategory,
                    'promoTag' => $product->promo_tag,
                    'price' => (float) $product->price,
                    'stock' => (int) $product->stock,
                    'imageUrl' => $product->imageUrl(),
                    'store' => [
                        'name' => $product->store->name,
                        'slug' => $product->store->slug,
                        'category' => $product->store->category,
                        'verified' => $product->store->isVerified(),
                        'billingTier' => $product->store->billing_tier,
                    ],
                ])->values();

        return Inertia::render('Favorites/Index', [
            'stores' => $stores,
            'products' => $products,
        ]);
    }

    public function toggleStore(Request $request, Store $store): RedirectResponse|JsonResponse
    {
        abort_unless($store->is_active && $store->status === 'active', 404);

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

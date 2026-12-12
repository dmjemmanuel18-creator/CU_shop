<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LandingController extends Controller
{
    public function index(Request $request, PaystackService $paystack)
    {
        $featuredStores = Store::query()
            ->active()
            ->with(['products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden')->inRandomOrder()])
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)->where('moderation_status', '!=', 'hidden')])
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->inRandomOrder()
            ->take(5)
            ->get();

        $featuredProducts = Product::query()
            ->select('products.*')
            ->join('stores', 'stores.id', '=', 'products.store_id')
            ->join('users', 'users.id', '=', 'stores.user_id')
            ->with('store')
            ->where('products.is_active', true)
            ->where('products.moderation_status', '!=', 'hidden')
            ->where('stores.is_active', true)
            ->where('stores.status', 'active')
            ->whereNull('stores.suspended_at')
            ->where('users.is_suspended', false)
            ->orderByRaw("CASE WHEN stores.billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->inRandomOrder()
            ->take(4)
            ->get();

        $data = [
            'app' => config('app.name'),
            'featured_stores' => $featuredStores,
            'featured_products' => $featuredProducts,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return Inertia::render('Landing', [
            'featuredStores' => $featuredStores->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'bio' => $store->bio,
                'category' => $store->category,
                'verified' => $store->isVerified(),
                'billingTier' => $store->billing_tier,
                'productsCount' => (int) $store->products_count,
                'coverImageUrl' => $store->cover_image_url ?? $store->products->first()?->imageUrl(),
                'landingCardImageUrl' => $store->landing_card_image_url ?? $store->cover_image_url ?? $store->products->first()?->imageUrl(),
                'logoUrl' => $store->logo_url,
            ])->values(),
            'featuredProducts' => $featuredProducts->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'price' => (float) $product->price,
                'buyerPrice' => $paystack->customerTotal((float) $product->price, $product->store),
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'promoTag' => $product->promo_tag,
                'store' => [
                    'name' => $product->store->name,
                    'slug' => $product->store->slug,
                    'category' => $product->store->category,
                    'verified' => $product->store->isVerified(),
                    'billingTier' => $product->store->billing_tier,
                ],
            ])->values(),
        ])->withViewData('socialMeta', [
            'type' => 'website',
            'title' => 'Campus Store — Covenant University Student Marketplace',
            'description' => 'Discover student-run storefronts, snacks, study essentials, tech, and campus services across Covenant University.',
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('home'),
        ]);
    }
}

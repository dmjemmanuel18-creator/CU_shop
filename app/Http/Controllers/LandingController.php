<?php

namespace App\Http\Controllers;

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
            ->with(['products' => fn ($query) => $query->where('is_active', true)->take(3)])
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderByRaw("CASE WHEN billing_tier = 'paid' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->latest()
            ->take(5)
            ->get();

        $data = [
            'app' => config('app.name'),
            'featured_stores' => $featuredStores,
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
            'featuredProducts' => $featuredStores
                ->flatMap(fn (Store $store) => $store->products->map(fn ($product) => [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'description' => $product->description,
                    'price' => (float) $product->price,
                    'buyerPrice' => $paystack->customerTotal((float) $product->price, $store),
                    'stock' => (int) $product->stock,
                    'imageUrl' => $product->imageUrl(),
                    'promoTag' => $product->promo_tag,
                    'store' => [
                        'name' => $store->name,
                        'slug' => $store->slug,
                        'category' => $store->category,
                        'verified' => $store->isVerified(),
                        'billingTier' => $store->billing_tier,
                    ],
                ]))
                ->take(4)
                ->values(),
        ]);
    }
}

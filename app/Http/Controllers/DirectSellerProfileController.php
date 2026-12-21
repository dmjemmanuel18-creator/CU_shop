<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DirectSellerProfileController extends Controller
{
    public function show(Request $request, User $user, PaystackService $paystack): Response
    {
        abort_if($user->is_suspended, 404);
        abort_unless(in_array($user->role, ['vendor', 'admin'], true), 404);
        abort_unless($user->hasActiveDirectPlusPlan() || $user->isAdmin(), 404);

        $products = Product::query()
            ->availableAsStandaloneForSeller($user->id)
            ->with(['store'])
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->latest()
            ->get();

        $productIds = $products->pluck('id')->all();
        $ratingStats = $productIds !== []
            ? Review::whereIn('product_id', $productIds)
                ->published()
                ->selectRaw('COUNT(*) as review_count, COALESCE(AVG(rating), 0) as avg_rating')
                ->first()
            : null;

        $contacts = collect($user->contactMethods())
            ->map(fn (array $contact, string $key) => [
                'key' => $key,
                'label' => $contact['label'],
                'url' => $user->contactUrl($key, "Hi {$user->name}, I found your profile on Campus Store."),
            ])
            ->filter(fn (array $contact) => filled($contact['url']))
            ->values()
            ->all();

        $sellerSlug = $user->ensureSellerSlug();
        $isOwnProfile = $request->user() !== null && (int) $request->user()->id === (int) $user->id;

        return Inertia::render('Marketplace/DirectSeller', [
            'seller' => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'slug' => $sellerSlug,
                'campusZone' => $user->campus_zone,
                'pickupLocation' => $user->pickup_location ?: $user->campus_zone,
                'offersPickup' => (bool) ($user->offers_pickup ?? true),
                'verified' => $user->isDirectVerified(),
                'directTier' => $user->effectiveDirectTier(),
                'onlineCheckoutAvailable' => $paystack->canCheckoutStandaloneSeller($user),
                'isOwnProfile' => $isOwnProfile,
                'ratingAvg' => round((float) ($ratingStats?->avg_rating ?? 0), 1),
                'reviewsCount' => (int) ($ratingStats?->review_count ?? 0),
                'contacts' => $contacts,
            ],
            'products' => $products->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
                'promoTag' => null,
                'isService' => (bool) $product->is_service,
                'isPreorder' => (bool) $product->is_preorder,
                'preorderDate' => $product->preorder_date?->toDateString(),
                'store' => [
                    'name' => $user->name,
                    'slug' => 'seller-' . $user->id,
                    'sellerProfileSlug' => $sellerSlug,
                    'category' => $product->category ?: ($product->store?->category ?? Store::CATEGORIES[0]),
                    'verified' => $user->isDirectVerified(),
                    'billingTier' => 'basic',
                    'isStandalone' => true,
                ],
            ])->values(),
        ])->withViewData('socialMeta', [
            'type' => 'profile',
            'title' => "{$user->name} — Direct Seller | Campus Store",
            'description' => "Browse individual campus items listed by {$user->name} on Covenant University Campus Store.",
            'imageUrl' => url('/images/campus-store-logo.png'),
            'url' => route('sellers.show', ['user' => $sellerSlug]),
        ]);
    }
}

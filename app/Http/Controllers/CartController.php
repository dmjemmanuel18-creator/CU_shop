<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CartController extends Controller
{
    public function index(Request $request, PaystackService $paystack)
    {
        $stores = Store::query()->active()->latest()->get();
        $storeOptions = $stores->map(fn (Store $store) => [
            'isStandalone' => false,
            'name' => $store->name,
            'slug' => $store->slug,
            'category' => $store->category,
            'verified' => $store->isVerified(),
            'onlineCheckoutEnabled' => (bool) $store->accepts_online_payment,
            'onlineCheckoutAvailable' => $paystack->canCheckoutStore($store),
            'onlineCheckoutMessage' => $paystack->checkoutUnavailableReason($store),
            'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($store),
            'offersPickup' => $store->offers_pickup,
            'offersDelivery' => $store->offers_delivery,
            'pickupLocation' => $store->pickup_location,
            'deliveryZones' => $store->delivery_zones ?? [],
            'freeDeliveryThreshold' => $store->free_delivery_threshold !== null ? (float) $store->free_delivery_threshold : null,
            'contacts' => collect($store->contactMethods())
                ->map(fn (array $contact, string $key) => ['key' => $key, 'label' => $contact['label']])
                ->values(),
        ])->all();

        $standaloneSellers = User::query()
            ->where('is_suspended', false)
            ->where(function ($query): void {
                $query->whereHas('standaloneProducts', fn ($q) => $q->where('is_active', true)->where('moderation_status', '!=', 'hidden'))
                    ->orWhereHas('stores', fn ($s) => $s
                        ->whereNotNull('locked_at')
                        ->where('is_demo', false)
                        ->whereNull('suspended_at')
                        ->whereHas('products', fn ($q) => $q->where('is_active', true)->where('moderation_status', '!=', 'hidden')));
            })
            ->get();

        foreach ($standaloneSellers as $seller) {
            $storeOptions[] = [
                'isStandalone' => true,
                'name' => $seller->name . ' · Direct seller',
                'slug' => 'seller-' . $seller->id,
                'category' => 'Direct Listings',
                'verified' => $seller->isDirectVerified(),
                'onlineCheckoutEnabled' => $paystack->canCheckoutStandaloneSeller($seller),
                'onlineCheckoutAvailable' => $paystack->canCheckoutStandaloneSeller($seller),
                'onlineCheckoutMessage' => $paystack->standaloneCheckoutUnavailableReason($seller),
                'paystackCommissionPercentage' => $paystack->checkoutCommissionPercentage($seller),
                'offersPickup' => (bool) ($seller->offers_pickup ?? true),
                'offersDelivery' => false,
                'pickupLocation' => $seller->effectivePickupLocation(),
                'deliveryZones' => [],
                'freeDeliveryThreshold' => null,
                'contacts' => collect($seller->contactMethods())
                    ->map(fn (array $contact, string $key) => ['key' => $key, 'label' => $contact['label']])
                    ->values(),
            ];
        }

        if ($request->expectsJson()) {
            return response()->json(['stores' => array_values($storeOptions)]);
        }

        return Inertia::render('Cart', ['stores' => array_values($storeOptions)]);
    }
}

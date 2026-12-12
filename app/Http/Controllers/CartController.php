<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CartController extends Controller
{
    public function index(Request $request, PaystackService $paystack)
    {
        $stores = Store::query()->active()->latest()->get();
        $storeOptions = $stores->map(fn (Store $store) => [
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
        ])->values();

        if ($request->expectsJson()) {
            return response()->json(['stores' => $storeOptions]);
        }

        return Inertia::render('Cart', ['stores' => $storeOptions]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\PaystackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SellingOptionsController extends Controller
{
    public function show(Request $request, PaystackService $paystack)
    {
        $shop = $request->user()->stores()
            ->where('status', 'active')
            ->where('is_active', true)
            ->first();

        if ($shop) {
            return redirect()->route('storefront.show', ['store' => $shop->slug]);
        }

        return Inertia::render('Auth/SellingOptions', [
            'directFreeListingLimit' => max(1, (int) config('paystack.direct_free_product_limit', 10)),
            'directFreeCommissionPercentage' => $paystack->directCommissionPercentageForTier('free'),
            'directPlusCommissionPercentage' => $paystack->directCommissionPercentageForTier('plus'),
            'directPlusPrice' => (int) config('paystack.direct_plus_plan_price', 3000),
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        $choice = $request->validate([
            'choice' => ['required', Rule::in(['with_shop', 'without_shop'])],
        ])['choice'];
        $user = $request->user();
        $shop = $user->stores()
            ->where('status', 'active')
            ->where('is_active', true)
            ->first();

        if ($shop) {
            return redirect()->route('storefront.show', ['store' => $shop->slug]);
        }

        if ($user->role === 'customer') {
            $user->forceFill(['role' => 'vendor'])->save();
        }

        if ($choice === 'with_shop') {
            $request->session()->put('shop_setup_available', true);

            return $user->hasActiveShopPlan()
                ? redirect()->route('stores.create')
                : redirect()->route('seller-plan.show', ['from' => 'signup']);
        }

        $request->session()->forget('shop_setup_available');

        return $user->hasActiveDirectPlusPlan()
            ? redirect()->route('direct-admin.home')->with('status', 'Your Direct Plus Seller Admin workspace is ready.')
            : redirect()->route('seller-plan.show', ['mode' => 'direct', 'from' => 'signup']);
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SellingOptionsController extends Controller
{
    public function show(Request $request)
    {
        $shop = $request->user()->stores()
            ->where('status', 'active')
            ->where('is_active', true)
            ->first();

        if ($shop) {
            return redirect()->route('storefront.show', ['store' => $shop->slug]);
        }

        return Inertia::render('Auth/SellingOptions');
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

        if ($user->role !== 'vendor') {
            $user->forceFill(['role' => 'vendor'])->save();
        }

        if ($choice === 'with_shop') {
            $request->session()->put('shop_setup_available', true);

            return $user->hasActiveShopPlan()
                ? redirect()->route('stores.create')
                : redirect()->route('seller-plan.show', ['from' => 'signup']);
        }

        $request->session()->forget('shop_setup_available');

        return redirect()->route('sell.index')->with('status', 'Your direct listings workspace is ready. List up to ' . max(1, (int) config('paystack.no_shop_product_limit', 5)) . ' items or open a shop anytime.');
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Store;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CouponController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));
        $type = trim((string) $request->query('type', 'all'));

        $query = $store->coupons()->latest();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } else {
            $status = 'all';
        }

        if (in_array($type, ['percentage', 'fixed'], true)) {
            $query->where('type', $type);
        } else {
            $type = 'all';
        }

        if ($search !== '') {
            $query->where('code', 'like', "%{$search}%");
        }

        $coupons = $query
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Coupon $coupon) => [
                'id' => (int) $coupon->id,
                'code' => $coupon->code,
                'type' => $coupon->type,
                'value' => (float) $coupon->value,
                'minOrderAmount' => $coupon->min_order_amount !== null ? (float) $coupon->min_order_amount : null,
                'maxDiscountAmount' => $coupon->max_discount_amount !== null ? (float) $coupon->max_discount_amount : null,
                'maxUses' => $coupon->max_uses,
                'usedCount' => (int) $coupon->used_count,
                'startsAt' => $coupon->starts_at?->toIso8601String(),
                'expiresAt' => $coupon->expires_at?->toIso8601String(),
                'isActive' => (bool) $coupon->is_active,
            ]);

        return Inertia::render('Dashboard/Coupons', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'coupons' => $coupons,
                'search' => $search,
                'statusFilter' => $status,
                'typeFilter' => $type,
            ],
        ));
    }

    public function store(Request $request, Store $store): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('coupons', 'code')->where('store_id', $store->id),
            ],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:500000'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        if ($validated['type'] === 'percentage' && (float) $validated['value'] > 90) {
            return back()->withErrors(['value' => 'Percentage discounts cannot exceed 90%.']);
        }

        $store->coupons()->create([
            'code' => $validated['code'],
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => $validated['min_order_amount'] ?? null,
            'max_discount_amount' => $validated['max_discount_amount'] ?? null,
            'max_uses' => $validated['max_uses'] ?? null,
            'starts_at' => $validated['starts_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => true,
        ]);

        return redirect()->route('seller-admin.coupons.index', ['store' => $store->slug])
            ->with('status', "Promo code {$validated['code']} created.");
    }

    public function toggle(Request $request, Store $store, Coupon $coupon): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()) && $coupon->store_id === $store->id, 403);
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return back()->with('status', "Promo code {$coupon->code} is now " . ($coupon->is_active ? 'active' : 'paused') . '.');
    }

    public function destroy(Request $request, Store $store, Coupon $coupon): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()) && $coupon->store_id === $store->id, 403);
        $code = $coupon->code;
        $coupon->delete();

        return back()->with('status', "Promo code {$code} removed.");
    }
}

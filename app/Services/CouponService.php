<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Store;
use Illuminate\Validation\ValidationException;

class CouponService
{
    /**
     * @return array{coupon: Coupon, discount: float}
     */
    public function validateForStore(Store $store, string $code, float $subtotal, bool $lockForUpdate = false): array
    {
        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '') {
            throw ValidationException::withMessages(['coupon_code' => 'Enter a promo code to apply.']);
        }

        $query = Coupon::query()
            ->where('store_id', $store->id)
            ->where('code', $normalizedCode);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();
        if (! $coupon || ! $coupon->is_active) {
            throw ValidationException::withMessages(['coupon_code' => 'That promo code is invalid or inactive.']);
        }

        $now = now();
        if ($coupon->starts_at && $coupon->starts_at->isAfter($now)) {
            throw ValidationException::withMessages(['coupon_code' => 'That promo code is not active yet.']);
        }

        if ($coupon->expires_at && $coupon->expires_at->isBefore($now)) {
            throw ValidationException::withMessages(['coupon_code' => 'That promo code has expired.']);
        }

        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            throw ValidationException::withMessages(['coupon_code' => 'That promo code has reached its redemption limit.']);
        }

        if ($coupon->min_order_amount !== null && $subtotal < (float) $coupon->min_order_amount) {
            $min = number_format((float) $coupon->min_order_amount, 2);
            throw ValidationException::withMessages(['coupon_code' => "This promo code requires a minimum subtotal of ₦{$min}."]);
        }

        return [
            'coupon' => $coupon,
            'discount' => $this->calculateDiscount($coupon, $subtotal),
        ];
    }

    public function calculateDiscount(Coupon $coupon, float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        if ($coupon->type === 'percentage') {
            $discount = round($subtotal * ((float) $coupon->value / 100), 2);
            if ($coupon->max_discount_amount !== null) {
                $discount = min($discount, (float) $coupon->max_discount_amount);
            }
        } else {
            $discount = (float) $coupon->value;
        }

        return round(min($subtotal, max(0, $discount)), 2);
    }
}

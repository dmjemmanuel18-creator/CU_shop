<?php

namespace App\Services;

use App\Models\PlanBenefit;
use App\Models\Store;
use App\Models\StoreBenefitOverride;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PlanBenefitService
{
    private ?bool $tablesReadyCache = null;

    private bool $defaultsSeeded = false;

    /** @var array<string, PlanBenefit>|null */
    private ?array $benefitsByKey = null;

    /** @var array<int, array<int, StoreBenefitOverride>> */
    private array $overridesByStore = [];

    public function flushCache(): void
    {
        $this->tablesReadyCache = null;
        $this->defaultsSeeded = false;
        $this->benefitsByKey = null;
        $this->overridesByStore = [];
    }

    public function ensureDefaultsSeeded(): void
    {
        if ($this->defaultsSeeded || ! $this->tablesReady()) {
            return;
        }

        $defaults = [
            [
                'key' => 'listing_limit',
                'name' => 'Product listing limit',
                'description' => 'Maximum number of active/draft products a shop can list (use "unlimited" for no cap).',
                'value_type' => 'number',
                'free_value' => (string) config('paystack.basic_product_limit', config('paystack.free_product_limit', Store::BASIC_PRODUCT_LIMIT)),
                'paid_value' => 'unlimited',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'key' => 'commission_percentage',
                'name' => 'Checkout commission percentage',
                'description' => 'Total Paystack platform commission (%) split equally between buyer VAT and seller proceeds.',
                'value_type' => 'number',
                'free_value' => (string) config('paystack.tier_commission_percentages.basic', config('paystack.tier_commission_percentages.free', 15)),
                'paid_value' => (string) config('paystack.tier_commission_percentages.paid', 10),
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'key' => 'storefront_editor',
                'name' => 'Full storefront editor',
                'description' => 'Customize banners, layout sections, typography, colors, and stickers.',
                'value_type' => 'boolean',
                'free_value' => 'false',
                'paid_value' => 'true',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'key' => 'promo_tags',
                'name' => 'Promo tags & scheduled flash sales',
                'description' => 'Highlight products with custom promo badges, sale prices, and start/end dates that auto-expire.',
                'value_type' => 'boolean',
                'free_value' => 'false',
                'paid_value' => 'true',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'key' => 'shop_verification',
                'name' => 'Verified campus badge',
                'description' => 'Eligible to verify student identity via @stu.cu.edu.ng link or ID document.',
                'value_type' => 'boolean',
                'free_value' => 'false',
                'paid_value' => 'true',
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'key' => 'featured_boost',
                'name' => 'Homepage & category boost',
                'description' => 'Priority placement across landing page rotation, Explore, and Top Vendor badges.',
                'value_type' => 'boolean',
                'free_value' => 'false',
                'paid_value' => 'true',
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'key' => 'preorder_listings',
                'name' => 'Pre-order listings with release dates',
                'description' => 'Accept pre-orders with an expected availability or fulfillment date on product listings.',
                'value_type' => 'boolean',
                'free_value' => 'false',
                'paid_value' => 'true',
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'key' => 'qr_codes',
                'name' => 'QR code posters for shop & products',
                'description' => 'Generate downloadable QR code posters for your storefront and every individual product listing.',
                'value_type' => 'boolean',
                'free_value' => 'false',
                'paid_value' => 'true',
                'sort_order' => 8,
                'is_active' => true,
            ],
        ];

        $createdAny = false;
        foreach ($defaults as $entry) {
            $benefit = PlanBenefit::firstOrCreate(
                ['key' => $entry['key']],
                array_merge($entry, ['is_customized' => false]),
            );
            if ($benefit->wasRecentlyCreated) {
                $createdAny = true;
            }
        }

        $this->defaultsSeeded = true;
        if ($createdAny) {
            $this->benefitsByKey = null;
        }
    }

    public function listingLimit(Store $store): ?int
    {
        $raw = $this->rawValueForStore($store, 'listing_limit');
        if ($raw === null) {
            $limit = (int) config('paystack.basic_product_limit', config('paystack.free_product_limit', Store::BASIC_PRODUCT_LIMIT));

            return $store->billing_tier === 'paid' ? null : $limit;
        }

        if (strtolower(trim($raw)) === 'unlimited' || trim($raw) === '') {
            return null;
        }

        return max(0, (int) $raw);
    }

    public function basicListingLimit(): int
    {
        $benefit = $this->findBenefit('listing_limit');
        if ($benefit && $benefit->is_customized && is_numeric($benefit->free_value)) {
            return max(0, (int) $benefit->free_value);
        }

        return (int) config('paystack.basic_product_limit', config('paystack.free_product_limit', Store::BASIC_PRODUCT_LIMIT));
    }

    public function freeListingLimit(): int
    {
        return $this->basicListingLimit();
    }

    public function commissionPercentageForStore(Store $store): float
    {
        $raw = $this->rawValueForStore($store, 'commission_percentage');
        if ($raw !== null && is_numeric($raw)) {
            return max(0.0, min(99.99, (float) $raw));
        }

        $tier = $store->billing_tier ?: 'basic';

        return $this->configuredCommissionForTier($tier);
    }

    public function commissionPercentageForTier(string $tier): float
    {
        $benefit = $this->findBenefit('commission_percentage');
        if ($benefit && $benefit->is_customized) {
            $raw = $tier === 'paid' ? $benefit->paid_value : $benefit->free_value;
            if (is_numeric($raw)) {
                return max(0.0, min(99.99, (float) $raw));
            }
        }

        return $this->configuredCommissionForTier($tier);
    }

    public function hasStorefrontEditor(Store $store): bool
    {
        $raw = $this->rawValueForStore($store, 'storefront_editor');
        if ($raw !== null) {
            return $this->toBool($raw);
        }

        return $store->billing_tier === 'paid';
    }

    public function hasPromoTags(Store $store): bool
    {
        $raw = $this->rawValueForStore($store, 'promo_tags');
        if ($raw !== null) {
            return $this->toBool($raw);
        }

        return $store->billing_tier === 'paid';
    }

    public function hasShopVerification(Store $store): bool
    {
        $raw = $this->rawValueForStore($store, 'shop_verification');
        if ($raw !== null) {
            return $this->toBool($raw);
        }

        return $store->billing_tier === 'paid';
    }

    public function hasPreorder(Store $store): bool
    {
        $raw = $this->rawValueForStore($store, 'preorder_listings');
        if ($raw !== null) {
            return $this->toBool($raw);
        }

        return $store->billing_tier === 'paid';
    }

    public function hasQrCodes(Store $store): bool
    {
        $raw = $this->rawValueForStore($store, 'qr_codes');
        if ($raw !== null) {
            return $this->toBool($raw);
        }

        return $store->billing_tier === 'paid';
    }

    /**
     * @return array<int, string>
     */
    public function summaryBulletsForTier(string $tier): array
    {
        if (! $this->tablesReady()) {
            return [];
        }

        $this->ensureDefaultsSeeded();

        $bullets = collect($this->allBenefits())
            ->filter(fn (PlanBenefit $benefit) => (bool) $benefit->is_active)
            ->map(function (PlanBenefit $benefit) use ($tier): ?string {
                $raw = $tier === 'paid' ? $benefit->paid_value : $benefit->free_value;
                if (! $benefit->is_customized) {
                    if ($benefit->key === 'listing_limit' && $tier !== 'paid') {
                        $raw = (string) config('paystack.basic_product_limit', config('paystack.free_product_limit', Store::BASIC_PRODUCT_LIMIT));
                    } elseif ($benefit->key === 'commission_percentage') {
                        $raw = (string) $this->configuredCommissionForTier($tier);
                    }
                }

                if ($benefit->value_type === 'boolean') {
                    if ($this->toBool((string) $raw)) {
                        return $benefit->key === 'promo_tags'
                            ? 'Promo tags & scheduled flash sales'
                            : $benefit->name;
                    }

                    if ($tier !== 'paid') {
                        return match ($benefit->key) {
                            'storefront_editor' => 'Standard storefront appearance (logo & accent color)',
                            'promo_tags' => 'Standard product cards (promo tags & flash sales on Pro)',
                            'shop_verification' => 'Standard seller profile (verified badge on Pro)',
                            'featured_boost' => 'Standard search & category placement',
                            'preorder_listings' => 'Standard in-stock listings (pre-orders on Pro)',
                            'qr_codes' => 'Shareable links only (QR code posters on Pro)',
                            default => null,
                        };
                    }

                    return null;
                }

                if ($benefit->key === 'listing_limit') {
                    return strtolower(trim((string) $raw)) === 'unlimited'
                        ? 'Unlimited product listings'
                        : 'Up to ' . (int) $raw . ' product listings';
                }

                if ($benefit->key === 'commission_percentage') {
                    $pct = rtrim(rtrim(number_format((float) $raw, 2, '.', ''), '0'), '.');

                    return "{$pct}% commission, split between buyer and seller";
                }

                if (blank($raw) || strtolower(trim((string) $raw)) === 'none') {
                    return null;
                }

                return "{$benefit->name}: {$raw}";
            })
            ->filter()
            ->values()
            ->all();

        $bullets[] = $tier === 'paid'
            ? 'Bulk CSV product import & export'
            : 'CSV product export & import (up to listing limit)';
        $bullets[] = 'Earn 50% off your next subscription with referrals';

        return $bullets;
    }

    /**
     * @return array<int, string>
     */
    public function summaryBulletsForDirectTier(string $tier): array
    {
        $limit = max(1, (int) config('paystack.direct_free_product_limit', 5));
        $freePct = rtrim(rtrim(number_format((float) config('paystack.direct_free_commission_percentage', 20), 2, '.', ''), '0'), '.');
        $plusPct = rtrim(rtrim(number_format((float) config('paystack.direct_plus_commission_percentage', 15), 2, '.', ''), '0'), '.');

        if ($tier === 'plus') {
            return [
                'Unlimited individual item listings',
                "{$plusPct}% lower commission, split between buyer and seller",
                'Verified Campus Seller badge (@stu.cu.edu.ng or CU ID)',
                'Pre-order listings with release dates',
                'Shareable QR code posters for every listing',
                'Public direct seller profile page (/sellers/your-name)',
                'Earn 50% off your next subscription with referrals',
                'Commission-free contact checkout (WhatsApp / phone)',
                'Direct Paystack card & bank transfer payouts',
            ];
        }

        return [
            "Up to {$limit} individual item listings",
            "{$freePct}% commission, split between buyer and seller",
            'Standard seller profile (verified badge on Plus)',
            'Standard in-stock listings (pre-orders on Plus)',
            'Shareable listing links (QR code posters on Plus)',
            'Individual listing links only (seller profile page on Plus)',
            'Earn a commission-free week with referrals',
            'Commission-free contact checkout (WhatsApp / phone)',
            'No monthly fee — upgrade to Direct Plus or a shop anytime',
        ];
    }

    private function configuredCommissionForTier(string $tier): float
    {
        $explicit = config("paystack.tier_commission_percentages.{$tier}");
        if ($explicit !== null) {
            return (float) $explicit;
        }

        $normalized = $tier === 'paid' ? 'paid' : 'basic';

        return (float) config("paystack.tier_commission_percentages.{$normalized}", 0);
    }

    private function rawValueForStore(Store $store, string $key): ?string
    {
        if (! $this->tablesReady()) {
            return null;
        }

        $benefit = $this->findBenefit($key);
        if (! $benefit) {
            return null;
        }

        $storeId = (int) $store->id;
        if (! array_key_exists($storeId, $this->overridesByStore)) {
            $this->overridesByStore[$storeId] = StoreBenefitOverride::query()
                ->where('store_id', $storeId)
                ->where(function ($query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->get()
                ->keyBy('plan_benefit_id')
                ->all();
        }

        $override = $this->overridesByStore[$storeId][(int) $benefit->id] ?? null;

        if ($override) {
            return (string) $override->value;
        }

        if (! $benefit->is_active || ! $benefit->is_customized) {
            return null;
        }

        return $store->billing_tier === 'paid'
            ? (string) $benefit->paid_value
            : (string) $benefit->free_value;
    }

    /** @return array<string, PlanBenefit> */
    private function allBenefits(): array
    {
        if ($this->benefitsByKey !== null) {
            return $this->benefitsByKey;
        }

        if (! $this->tablesReady()) {
            return [];
        }

        $this->benefitsByKey = PlanBenefit::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->keyBy('key')
            ->all();

        return $this->benefitsByKey;
    }

    private function findBenefit(string $key): ?PlanBenefit
    {
        return $this->allBenefits()[$key] ?? null;
    }

    private function toBool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    private function tablesReady(): bool
    {
        if ($this->tablesReadyCache === true) {
            return true;
        }

        try {
            if (Schema::hasTable('plan_benefits') && Schema::hasTable('store_benefit_overrides')) {
                $this->tablesReadyCache = true;

                return true;
            }

            return false;
        } catch (Throwable) {
            return false;
        }
    }
}

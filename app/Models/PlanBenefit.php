<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanBenefit extends Model
{
    use HasFactory;

    public const CORE_KEYS = [
        'listing_limit',
        'commission_percentage',
        'storefront_editor',
        'promo_tags',
        'shop_verification',
        'featured_boost',
        'preorder_listings',
        'qr_codes',
    ];

    protected $fillable = [
        'key',
        'name',
        'description',
        'value_type',
        'free_value',
        'paid_value',
        'sort_order',
        'is_active',
        'is_customized',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_customized' => 'boolean',
        ];
    }

    public function storeOverrides(): HasMany
    {
        return $this->hasMany(StoreBenefitOverride::class);
    }

    public function isCore(): bool
    {
        return in_array($this->key, self::CORE_KEYS, true);
    }
}

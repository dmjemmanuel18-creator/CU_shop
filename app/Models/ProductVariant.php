<?php

namespace App\Models;

use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id',
        'name',
        'sku',
        'size',
        'color',
        'price',
        'stock',
        'low_stock_threshold',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function stockAlerts(): HasMany
    {
        return $this->hasMany(StockAlert::class, 'product_variant_id');
    }

    protected static function booted(): void
    {
        static::updated(function (ProductVariant $variant): void {
            if (! $variant->wasChanged('stock')) {
                return;
            }

            if ((int) $variant->getOriginal('stock') > 0 || (int) $variant->stock <= 0) {
                return;
            }

            $alerts = StockAlert::query()
                ->with(['product.store', 'variant', 'user'])
                ->where('product_id', $variant->product_id)
                ->where('product_variant_id', $variant->id)
                ->whereNull('notified_at')
                ->get();

            if ($alerts->isEmpty()) {
                return;
            }

            $dispatcher = app(NotificationDispatcher::class);
            foreach ($alerts as $alert) {
                $alert->update(['notified_at' => now()]);
                $dispatcher->notifyBackInStock($alert);
            }
        });
    }

    public function effectivePrice(): float
    {
        return $this->price !== null
            ? (float) $this->price
            : (float) ($this->product?->price ?? 0);
    }
}

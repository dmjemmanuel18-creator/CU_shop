<?php

namespace App\Models;

use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'user_id',
        'name',
        'slug',
        'description',
        'specifications',
        'useful_info',
        'subcategory',
        'category',
        'promo_tag',
        'promo_starts_at',
        'promo_ends_at',
        'price',
        'promo_price',
        'stock',
        'views_count',
        'low_stock_threshold',
        'low_stock_alerted_at',
        'image_path',
        'is_active',
        'is_service',
        'service_duration_minutes',
        'requires_booking_slot',
        'is_preorder',
        'preorder_date',
        'moderation_status',
        'moderation_reason',
    ];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'price' => 'decimal:2',
            'promo_price' => 'decimal:2',
            'promo_starts_at' => 'datetime',
            'promo_ends_at' => 'datetime',
            'stock' => 'integer',
            'views_count' => 'integer',
            'low_stock_threshold' => 'integer',
            'low_stock_alerted_at' => 'datetime',
            'is_active' => 'boolean',
            'is_service' => 'boolean',
            'service_duration_minutes' => 'integer',
            'requires_booking_slot' => 'boolean',
            'is_preorder' => 'boolean',
            'preorder_date' => 'date',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isStandalone(): bool
    {
        return $this->store_id === null;
    }

    public function isSoldAsStandalone(): bool
    {
        if ($this->store_id === null) {
            return true;
        }

        $store = $this->relationLoaded('store') ? $this->store : $this->store()->first();

        return $store !== null
            && ! $store->is_demo
            && $store->suspended_at === null
            && ($store->locked_at !== null || $store->status === 'draft');
    }

    public function resolveSeller(): ?User
    {
        if ($this->user_id !== null) {
            return $this->relationLoaded('user') ? $this->user : $this->user()->first();
        }

        $store = $this->relationLoaded('store') ? $this->store : $this->store()->first();

        return $store ? ($store->relationLoaded('user') ? $store->user : $store->user()->first()) : null;
    }

    public function scopeAvailableAsStandalone(Builder $query): Builder
    {
        return $query->where(function (Builder $sub): void {
            $sub->whereNull('products.store_id')
                ->orWhereHas('store', fn (Builder $store) => $store
                    ->where('stores.is_demo', false)
                    ->whereNull('stores.suspended_at')
                    ->where(fn (Builder $s) => $s->whereNotNull('stores.locked_at')->orWhere('stores.status', 'draft')));
        });
    }

    public function scopeAvailableAsStandaloneForSeller(Builder $query, int $sellerId): Builder
    {
        return $query->where(function (Builder $sub) use ($sellerId): void {
            $sub->where(function (Builder $direct) use ($sellerId): void {
                $direct->whereNull('products.store_id')
                    ->where('products.user_id', $sellerId);
            })->orWhereHas('store', fn (Builder $store) => $store
                ->where('stores.user_id', $sellerId)
                ->where('stores.is_demo', false)
                ->whereNull('stores.suspended_at')
                ->where(fn (Builder $s) => $s->whereNotNull('stores.locked_at')->orWhere('stores.status', 'draft')));
        });
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function stockAlerts(): HasMany
    {
        return $this->hasMany(StockAlert::class);
    }

    public function isPromoActive(): bool
    {
        $hasPromo = filled($this->promo_tag)
            || ($this->promo_price !== null && (float) $this->promo_price > 0 && (float) $this->promo_price < (float) $this->price);

        if (! $hasPromo) {
            return false;
        }

        $now = now();
        if ($this->promo_starts_at !== null && $this->promo_starts_at->isFuture()) {
            return false;
        }
        if ($this->promo_ends_at !== null && $this->promo_ends_at->lessThanOrEqualTo($now)) {
            return false;
        }

        return true;
    }

    public function effectivePrice(): float
    {
        if (
            $this->promo_price !== null
            && (float) $this->promo_price > 0
            && (float) $this->promo_price < (float) $this->price
            && $this->isPromoActive()
        ) {
            return (float) $this->promo_price;
        }

        return (float) $this->price;
    }

    public function activePromoTag(): ?string
    {
        if (! $this->isPromoActive()) {
            return null;
        }

        return filled($this->promo_tag) ? (string) $this->promo_tag : null;
    }

    public function recordView(Request $request): void
    {
        $viewer = $request->user();
        if ($viewer !== null) {
            if ($this->user_id !== null && (int) $this->user_id === (int) $viewer->id) {
                return;
            }
            if ($this->store_id !== null && in_array((int) $this->store_id, $viewer->ownedOrManagedStoreIds(), true)) {
                return;
            }
        }

        if ($request->hasSession()) {
            $viewed = (array) $request->session()->get('viewed_product_ids', []);
            if (in_array((int) $this->id, $viewed, true)) {
                return;
            }
            $viewed[] = (int) $this->id;
            $request->session()->put('viewed_product_ids', array_slice($viewed, -100));
        }

        static::whereKey($this->id)->increment('views_count');
        $this->views_count = (int) $this->views_count + 1;
    }

    protected static function booted(): void
    {
        static::updated(function (Product $product): void {
            if (! $product->wasChanged('stock')) {
                return;
            }

            if ((int) $product->getOriginal('stock') > 0 || (int) $product->stock <= 0) {
                return;
            }

            $alerts = StockAlert::query()
                ->with(['product.store', 'variant', 'user'])
                ->where('product_id', $product->id)
                ->whereNull('product_variant_id')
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

    /** @return array<int, string> */
    public function galleryUrls(): array
    {
        $gallery = $this->relationLoaded('images') ? $this->images : $this->images()->get();
        if ($gallery->isNotEmpty()) {
            return $gallery->map(fn (ProductImage $image) => $image->url())->values()->all();
        }

        $fallback = $this->imageUrl();

        return $fallback ? [$fallback] : [];
    }

    public function syncStockFromVariants(): void
    {
        $summary = $this->variants()
            ->where('is_active', true)
            ->selectRaw('COUNT(*) as active_count, COALESCE(SUM(stock), 0) as total_stock')
            ->first();

        if (! $summary || (int) $summary->active_count === 0) {
            return;
        }

        $this->update(['stock' => (int) $summary->total_stock]);
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (Str::startsWith($this->image_path, ['http://', 'https://', '/'])) {
            return $this->image_path;
        }

        $disk = (string) config('filesystems.media_disk', 'public');
        if ($disk !== 'public') {
            return Storage::disk($disk)->url($this->image_path);
        }

        return asset('storage/' . ltrim($this->image_path, '/'));
    }
}

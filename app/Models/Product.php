<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'price',
        'stock',
        'low_stock_threshold',
        'low_stock_alerted_at',
        'image_path',
        'is_active',
        'is_service',
        'service_duration_minutes',
        'requires_booking_slot',
        'moderation_status',
        'moderation_reason',
    ];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'price' => 'decimal:2',
            'stock' => 'integer',
            'low_stock_threshold' => 'integer',
            'low_stock_alerted_at' => 'datetime',
            'is_active' => 'boolean',
            'is_service' => 'boolean',
            'service_duration_minutes' => 'integer',
            'requires_booking_slot' => 'boolean',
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

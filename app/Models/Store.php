<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Store extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'Apparel',
        'Food & Snacks',
        'Tech & Gadgets',
        'Books & Study',
        'Beauty & Care',
        'Dorm & Essentials',
        'Campus Services',
    ];

    public const RESERVED_SLUGS = [
        'api',
        'assets',
        'build',
        'checkout',
        'dashboard',
        'explore',
        'login',
        'logout',
        'onboarding',
        'register',
        'storage',
        'stores',
        'up',
    ];

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'bio',
        'whatsapp_number',
        'category',
        'verification_status',
        'logo_path',
        'cover_image_path',
        'is_active',
    ];

    protected $appends = [
        'cover_image_url',
        'logo_url',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('verification_status', 'verified');
    }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified';
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        return $this->publicImageUrl($this->cover_image_path);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->publicImageUrl($this->logo_path);
    }

    private function publicImageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://', '/'])) {
            return $path;
        }

        return asset('storage/' . ltrim($path, '/'));
    }

    public function whatsappUrl(?string $message = null): string
    {
        $digits = preg_replace('/\D+/', '', $this->whatsapp_number) ?? '';
        $base = 'https://wa.me/' . $digits;

        if ($message !== null && $message !== '') {
            return $base . '?text=' . rawurlencode($message);
        }

        return $base;
    }
}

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

    public const BILLING_TIERS = ['free', 'paid'];
    public const FREE_PRODUCT_LIMIT = 10;

    public const CATEGORIES = [
        'Apparel',
        'Food & Snacks',
        'Tech & Gadgets',
        'Books & Study',
        'Beauty & Care',
        'Hostel & Essentials',
        'Campus Services',
    ];

    public const BUSINESS_TYPES = [
        'products' => 'Physical Products',
        'food' => 'Food & Snacks',
        'services' => 'Services & Bookings',
        'hybrid' => 'Products & Services',
    ];

    public const LAYOUT_STYLES = [
        'grid' => 'Visual Grid',
        'menu' => 'Compact Menu',
        'list' => 'Service Showcase',
    ];

    public const CAMPUS_ZONES = [
        'John Hall',
        'Peter Hall',
        'Paul Hall',
        'Joshua Hall',
        'Joseph Hall',
        'Daniel Hall',
        'Lydia Hall',
        'Dorcas Hall',
        'Mary Hall',
        'Deborah Hall',
    ];

    public const PREP_TIMES = [
        '15–30 mins',
        '1–2 hours',
        'Same day',
        'Pre-order (1–3 days)',
    ];

    public const BANNER_STYLES = [
        'emerald' => 'Emerald Wave',
        'night' => 'Campus Night',
        'paper' => 'Soft Pattern',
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
        'profile',
        'register',
        'seller-admin',
        'storage',
        'stores',
        'up',
    ];

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'tagline',
        'bio',
        'whatsapp_number',
        'telegram_handle',
        'snapchat_handle',
        'category',
        'business_type',
        'subcategories',
        'banner_style',
        'accent_color',
        'background_color',
        'surface_color',
        'text_color',
        'muted_text_color',
        'border_color',
        'layout_style',
        'layout_config',
        'announcement_banner',
        'instagram_handle',
        'campus_zone',
        'pickup_location',
        'delivery_zones',
        'offers_pickup',
        'offers_delivery',
        'prep_or_delivery_time',
        'operating_hours',
        'accepts_whatsapp_orders',
        'accepts_online_payment',
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'paystack_subaccount_code',
        'return_policy',
        'order_instructions',
        'matric_number',
        'hall_of_residence',
        'status',
        'billing_tier',
        'verification_status',
        'logo_path',
        'cover_image_path',
        'landing_card_image_path',
        'is_active',
    ];

    protected $appends = [
        'cover_image_url',
        'landing_card_image_url',
        'logo_url',
    ];

    protected $hidden = [
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'paystack_subaccount_code',
        'tiktok_handle',
        'matric_number',
        'hall_of_residence',
        'student_id_card_path',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'subcategories' => 'array',
            'delivery_zones' => 'array',
            'operating_hours' => 'array',
            'layout_config' => 'array',
            'offers_pickup' => 'boolean',
            'offers_delivery' => 'boolean',
            'accepts_whatsapp_orders' => 'boolean',
            'accepts_online_payment' => 'boolean',
            'account_number' => 'encrypted',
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
        return $query->where('is_active', true)->where('status', 'active');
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

    public function getLandingCardImageUrlAttribute(): ?string
    {
        return $this->publicImageUrl($this->landing_card_image_path);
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

    public function primaryContactUrl(?string $message = null): ?string
    {
        $methods = $this->contactMethods();
        $method = array_key_first($methods);

        return $method ? $this->contactUrl($method, $message) : null;
    }

    public function contactMethods(): array
    {
        $methods = [];

        if ($this->accepts_whatsapp_orders && filled($this->whatsapp_number)) {
            $methods['whatsapp'] = ['label' => 'WhatsApp'];
        }
        if (filled($this->telegram_handle)) {
            $methods['telegram'] = ['label' => 'Telegram'];
        }
        if (filled($this->snapchat_handle)) {
            $methods['snapchat'] = ['label' => 'Snapchat'];
        }
        if (filled($this->instagram_handle)) {
            $methods['instagram'] = ['label' => 'Instagram'];
        }

        return $methods;
    }

    public function contactUrl(string $method, ?string $message = null): ?string
    {
        return match ($method) {
            'whatsapp' => $this->accepts_whatsapp_orders && filled($this->whatsapp_number)
                ? $this->whatsappUrl($message)
                : null,
            'telegram' => filled($this->telegram_handle)
                ? 'https://t.me/' . rawurlencode(ltrim($this->telegram_handle, '@'))
                : null,
            'snapchat' => filled($this->snapchat_handle)
                ? 'https://www.snapchat.com/add/' . rawurlencode(ltrim($this->snapchat_handle, '@'))
                : null,
            'instagram' => filled($this->instagram_handle)
                ? 'https://www.instagram.com/' . rawurlencode(ltrim($this->instagram_handle, '@'))
                : null,
            default => null,
        };
    }
}

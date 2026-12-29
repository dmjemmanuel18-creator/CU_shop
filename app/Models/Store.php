<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Store extends Model
{
    use HasFactory;

    public const BILLING_TIERS = ['basic', 'paid', 'free'];
    public const BASIC_PRODUCT_LIMIT = 7;
    public const FREE_PRODUCT_LIMIT = 7;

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
        '15-30 mins',
        '1-2 hours',
        'Same day',
        'Pre-order (1-3 days)',
    ];

    public const BANNER_STYLES = [
        'emerald' => 'Emerald Wave',
        'night' => 'Campus Night',
        'paper' => 'Soft Pattern',
    ];

    public const RESERVED_SLUGS = [
        'admin',
        'api',
        'assets',
        'build',
        'cart',
        'checkout',
        'checkout-groups',
        'dashboard',
        'email',
        'explore',
        'favorites',
        'forgot-password',
        'items',
        'login',
        'logout',
        'notifications',
        'onboarding',
        'order-messages',
        'orders',
        'privacy',
        'profile',
        'refund-policy',
        'register',
        'reports',
        'reset-password',
        'sell',
        'seller-admin',
        'seller-plan',
        'seller-verification',
        'selling-options',
        'shops',
        'storage',
        'stores',
        'terms',
        'track-order',
        'up',
    ];

    protected $attributes = [
        'billing_tier' => 'basic',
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
        'tiktok_handle',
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
        'heading_font',
        'body_font',
        'layout_style',
        'builder_version',
        'color_preset',
        'layout_config',
        'draft_theme_config',
        'published_theme_config',
        'builder_draft_saved_at',
        'builder_published_at',
        'archived_pro_design',
        'announcement_banner',
        'instagram_handle',
        'campus_zone',
        'pickup_location',
        'delivery_zones',
        'free_delivery_threshold',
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
        'verification_note',
        'verified_at',
        'verification_expires_at',
        'verification_reminder_30d_sent_at',
        'verification_reminder_7d_sent_at',
        'logo_path',
        'cover_image_path',
        'landing_card_image_path',
        'is_active',
        'is_demo',
        'locked_at',
        'suspended_at',
        'suspension_reason',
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
            'is_demo' => 'boolean',
            'locked_at' => 'datetime',
            'subcategories' => 'array',
            'delivery_zones' => 'array',
            'free_delivery_threshold' => 'decimal:2',
            'operating_hours' => 'array',
            'builder_version' => 'integer',
            'layout_config' => 'array',
            'draft_theme_config' => 'array',
            'published_theme_config' => 'array',
            'builder_draft_saved_at' => 'datetime',
            'builder_published_at' => 'datetime',
            'archived_pro_design' => 'array',
            'offers_pickup' => 'boolean',
            'offers_delivery' => 'boolean',
            'accepts_whatsapp_orders' => 'boolean',
            'accepts_online_payment' => 'boolean',
            'account_number' => 'encrypted',
            'verified_at' => 'datetime',
            'verification_expires_at' => 'datetime',
            'verification_reminder_30d_sent_at' => 'datetime',
            'verification_reminder_7d_sent_at' => 'datetime',
            'suspended_at' => 'datetime',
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

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(OrderDispute::class);
    }

    public function verificationRequests(): HasMany
    {
        return $this->hasMany(StoreVerificationRequest::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(StorePage::class)->orderByDesc('is_home')->orderBy('nav_order')->orderBy('id');
    }

    public function designRevisions(): HasMany
    {
        return $this->hasMany(StoreDesignRevision::class)->latest();
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(StoreMediaAsset::class)->latest();
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function paystackSettlements(): HasMany
    {
        return $this->hasMany(PaystackSettlement::class);
    }

    public function paystackChargebacks(): HasMany
    {
        return $this->hasMany(PaystackChargeback::class);
    }

    public function serviceBookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function benefitOverrides(): HasMany
    {
        return $this->hasMany(StoreBenefitOverride::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user')
            ->withPivot(['role', 'granted_by'])
            ->withTimestamps();
    }

    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ((int) $this->user_id === (int) $user->id) {
            return true;
        }

        if ($this->relationLoaded('members')) {
            return $this->members->contains('id', $user->id);
        }

        return $this->members()->where('users.id', $user->id)->exists();
    }

    public function isPlanLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('stores.is_active', true)
            ->where('stores.status', 'active')
            ->where('stores.is_demo', false)
            ->whereNull('stores.locked_at')
            ->whereNull('stores.suspended_at')
            ->whereHas('user', fn (Builder $user) => $user->where('is_suspended', false));
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('verification_status', 'verified')
            ->where(function (Builder $q): void {
                $q->whereNull('verification_expires_at')
                    ->orWhere('verification_expires_at', '>', now());
            });
    }

    public function isVerificationExpired(): bool
    {
        return $this->verification_expires_at !== null && $this->verification_expires_at->isPast();
    }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified' && ! $this->isVerificationExpired();
    }

    public static function verificationExpiryDate(): \Illuminate\Support\Carbon
    {
        return now()->addYears(max(1, (int) config('campus.verification_validity_years', 1)));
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

        $disk = (string) config('filesystems.media_disk', 'public');
        if ($disk !== 'public') {
            return Storage::disk($disk)->url($path);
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
        if (filled($this->tiktok_handle)) {
            $methods['tiktok'] = ['label' => 'TikTok'];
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
            'tiktok' => filled($this->tiktok_handle)
                ? 'https://www.tiktok.com/@' . rawurlencode(ltrim($this->tiktok_handle, '@'))
                : null,
            default => null,
        };
    }
}

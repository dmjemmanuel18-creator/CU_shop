<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyAccountNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $attributes = [
        'seller_tier' => 'none',
        'direct_tier' => 'free',
        'direct_verification_status' => 'unverified',
    ];

    protected $fillable = [
        'name',
        'seller_slug',
        'referral_code',
        'referred_by_user_id',
        'commission_free_until',
        'next_subscription_discount_percent',
        'referral_discount_credits',
        'email',
        'student_id',
        'role',
        'is_suspended',
        'suspended_at',
        'suspension_reason',
        'notify_order_updates',
        'notify_seller_orders',
        'notify_low_stock',
        'notify_sms',
        'notify_whatsapp',
        'notify_telegram',
        'phone',
        'whatsapp_number',
        'telegram_handle',
        'instagram_handle',
        'snapchat_handle',
        'tiktok_handle',
        'accepts_whatsapp_orders',
        'accepts_online_payment',
        'telegram_chat_id',
        'campus_zone',
        'offers_pickup',
        'pickup_location',
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'paystack_subaccount_code',
        'billing_hostel',
        'billing_room',
        'seller_tier',
        'previous_seller_tier',
        'seller_plan_selected',
        'paystack_subscription_code',
        'paystack_subscription_status',
        'paystack_subscription_next_payment_at',
        'subscription_grace_ends_at',
        'paystack_pending_plan_reference',
        'paystack_authorization_code',
        'paystack_auto_renew',
        'direct_tier',
        'direct_paystack_subscription_code',
        'direct_paystack_subscription_status',
        'direct_paystack_subscription_next_payment_at',
        'direct_paystack_pending_plan_reference',
        'direct_paystack_auto_renew',
        'direct_subscription_grace_ends_at',
        'archived_direct_features',
        'direct_verification_status',
        'direct_verification_note',
        'direct_verified_at',
        'direct_verification_expires_at',
        'direct_verification_reminder_30d_sent_at',
        'direct_verification_reminder_7d_sent_at',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'account_number',
        'paystack_authorization_code',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'billing_hostel',
        'billing_room',
        'billing_address',
        'billing_address_line_2',
        'billing_city',
        'billing_state',
        'billing_postal_code',
        'billing_country',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'seller_plan_selected' => 'boolean',
            'paystack_subscription_next_payment_at' => 'datetime',
            'subscription_grace_ends_at' => 'datetime',
            'direct_paystack_subscription_next_payment_at' => 'datetime',
            'direct_subscription_grace_ends_at' => 'datetime',
            'archived_direct_features' => 'array',
            'direct_verified_at' => 'datetime',
            'direct_verification_expires_at' => 'datetime',
            'direct_verification_reminder_30d_sent_at' => 'datetime',
            'direct_verification_reminder_7d_sent_at' => 'datetime',
            'commission_free_until' => 'datetime',
            'next_subscription_discount_percent' => 'integer',
            'referral_discount_credits' => 'integer',
            'paystack_authorization_code' => 'encrypted',
            'paystack_auto_renew' => 'boolean',
            'direct_paystack_auto_renew' => 'boolean',
            'is_suspended' => 'boolean',
            'suspended_at' => 'datetime',
            'notify_order_updates' => 'boolean',
            'notify_seller_orders' => 'boolean',
            'notify_low_stock' => 'boolean',
            'notify_sms' => 'boolean',
            'notify_whatsapp' => 'boolean',
            'notify_telegram' => 'boolean',
            'accepts_whatsapp_orders' => 'boolean',
            'accepts_online_payment' => 'boolean',
            'offers_pickup' => 'boolean',
            'account_number' => 'encrypted',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' && ! $this->is_suspended;
    }

    protected static function booted(): void
    {
        static::created(function (User $user): void {
            $updates = [];
            if (blank($user->seller_slug)) {
                $base = Str::slug((string) $user->name) ?: 'seller';
                $updates['seller_slug'] = Str::limit($base, 80, '') . '-' . $user->id;
            }
            if (blank($user->referral_code)) {
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $user->name) ?: 'CU', 0, 4));
                $updates['referral_code'] = sprintf('CU-%s%d', $prefix, $user->id);
            }
            if ($updates !== []) {
                $user->forceFill($updates)->saveQuietly();
            }
        });
    }

    public function ensureSellerSlug(): string
    {
        if (filled($this->seller_slug)) {
            return (string) $this->seller_slug;
        }

        $base = Str::slug((string) $this->name) ?: 'seller';
        $slug = Str::limit($base, 80, '') . '-' . $this->id;
        $this->forceFill(['seller_slug' => $slug])->saveQuietly();

        return $slug;
    }

    public function ensureReferralCode(): string
    {
        if (filled($this->referral_code)) {
            return (string) $this->referral_code;
        }

        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->name) ?: 'CU', 0, 4));
        $code = sprintf('CU-%s%d', $prefix, $this->id);
        $this->forceFill(['referral_code' => $code])->saveQuietly();

        return $code;
    }

    public function hasActiveCommissionFreeWeek(): bool
    {
        return $this->commission_free_until !== null && $this->commission_free_until->isFuture();
    }

    public function referralDiscountCreditsCount(): int
    {
        return max(0, min(3, (int) ($this->referral_discount_credits ?? 0)));
    }

    public function hasReferralDiscountCredits(): bool
    {
        return $this->referralDiscountCreditsCount() > 0;
    }

    /**
     * Separate non-referral promo discount percentage (e.g. a redeemed <100% promo code).
     * When referral_discount_credits > 0 and next_subscription_discount_percent was only
     * synced to 50 for backwards-compatibility, this returns 0 unless an active <100% promo
     * redemption or a discount different from 50% exists.
     */
    public function nonReferralPromoDiscountPercent(?string $planKey = null): int
    {
        $raw = max(0, min(99, (int) ($this->next_subscription_discount_percent ?? 0)));
        if ($raw <= 0) {
            return 0;
        }

        $activeDiscountRedemptions = FreeTrialRedemption::query()
            ->where('user_id', $this->id)
            ->where('status', 'active')
            ->where('discount_percentage', '<', 100)
            ->where('discount_percentage', '>', 0)
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->get(['plan_key', 'discount_percentage']);

        if ($planKey !== null && $activeDiscountRedemptions->isNotEmpty()) {
            $normalizedPlan = match ($planKey) {
                'paid' => 'pro',
                'plus' => 'direct_plus',
                default => $planKey,
            };

            return (int) ($activeDiscountRedemptions
                ->where('plan_key', $normalizedPlan)
                ->max('discount_percentage') ?? 0);
        }

        if (! $this->hasReferralDiscountCredits()) {
            return $raw;
        }
        if ($raw !== 50) {
            return $raw;
        }

        return $activeDiscountRedemptions->isNotEmpty() ? $raw : 0;
    }

    public function effectiveNextSubscriptionDiscountPercent(): int
    {
        return max(
            max(0, min(99, (int) ($this->next_subscription_discount_percent ?? 0))),
            $this->hasReferralDiscountCredits() ? 50 : 0,
        );
    }

    public function hasActivePromoOrTrial(): bool
    {
        $shopCode = (string) ($this->paystack_subscription_code ?? '');
        $directCode = (string) ($this->direct_paystack_subscription_code ?? '');
        if (str_starts_with($shopCode, 'TRIAL-') && $this->hasActiveShopPlan()) {
            return true;
        }
        if (str_starts_with($directCode, 'TRIAL-') && $this->hasActiveDirectPlusPlan()) {
            return true;
        }

        return FreeTrialRedemption::query()
            ->where('user_id', $this->id)
            ->where('status', 'active')
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->exists();
    }

    public function isPaidPlanMember(): bool
    {
        return $this->hasActiveShopPlan()
            || $this->hasActiveDirectPlusPlan()
            || $this->hasActivePromoOrTrial();
    }

    public function referralsMade(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->role === 'admin' || parent::hasVerifiedEmail();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    public function isDeactivated(): bool
    {
        return (bool) $this->is_suspended;
    }

    public function isInSubscriptionGracePeriod(): bool
    {
        return $this->paystack_subscription_status === 'grace_period'
            && (bool) $this->subscription_grace_ends_at?->isFuture();
    }

    /**
     * Direct (no-shop) Plus sellers who missed a renewal keep Plus benefits for a 7-day grace window.
     */
    public function isInDirectGracePeriod(): bool
    {
        return $this->direct_paystack_subscription_status === 'grace_period'
            && (bool) $this->direct_subscription_grace_ends_at?->isFuture();
    }

    public function hasActiveDirectPlusPlan(): bool
    {
        if ($this->isInDirectGracePeriod()) {
            return true;
        }

        return $this->direct_tier === 'plus'
            && in_array($this->direct_paystack_subscription_status, ['active', 'non_renewing'], true)
            && (bool) $this->direct_paystack_subscription_next_payment_at?->isFuture();
    }

    /**
     * @return 'free'|'plus'
     */
    public function effectiveDirectTier(): string
    {
        return $this->hasActiveDirectPlusPlan() ? 'plus' : 'free';
    }

    /**
     * Maximum direct (no-shop) listings for this seller; null means unlimited (Plus).
     */
    public function directListingLimit(): ?int
    {
        if ($this->hasActiveDirectPlusPlan()) {
            return null;
        }

        return max(1, (int) config('paystack.direct_free_product_limit', 5));
    }

    public function isDirectVerificationExpired(): bool
    {
        return $this->direct_verification_expires_at !== null && $this->direct_verification_expires_at->isPast();
    }

    public function isDirectVerified(): bool
    {
        return $this->direct_verification_status === 'verified'
            && $this->hasActiveDirectPlusPlan()
            && ! $this->isDirectVerificationExpired();
    }

    public function hasActiveProPlan(): bool
    {
        return $this->seller_tier === 'paid'
            && in_array($this->paystack_subscription_status, ['active', 'non_renewing'], true)
            && (bool) $this->paystack_subscription_next_payment_at?->isFuture();
    }

    public function hasActiveBasicPlan(): bool
    {
        if ($this->isInSubscriptionGracePeriod()) {
            return true;
        }

        return $this->seller_tier === 'basic'
            && in_array($this->paystack_subscription_status, ['active', 'non_renewing'], true)
            && (bool) $this->paystack_subscription_next_payment_at?->isFuture();
    }

    public function hasActiveShopPlan(): bool
    {
        return $this->hasActiveBasicPlan() || $this->hasActiveProPlan();
    }

    public function hasActiveManagedShopAccess(): bool
    {
        if ($this->hasActiveShopPlan()) {
            return true;
        }

        return $this->managedStores()
            ->whereHas('user', function (Builder $owner): void {
                $owner->where(function (Builder $active): void {
                    $active->where(function (Builder $paid): void {
                        $paid->whereIn('seller_tier', ['basic', 'paid'])
                            ->whereIn('paystack_subscription_status', ['active', 'non_renewing'])
                            ->where('paystack_subscription_next_payment_at', '>', now());
                    })->orWhere(function (Builder $grace): void {
                        $grace->where('paystack_subscription_status', 'grace_period')
                            ->where('subscription_grace_ends_at', '>', now());
                    });
                });
            })
            ->exists();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyAccountNotification());
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function managedStores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_user')
            ->withPivot(['role', 'granted_by'])
            ->withTimestamps();
    }

    /**
     * IDs of stores owned or managed by this user.
     *
     * @return array<int, int>
     */
    public function ownedOrManagedStoreIds(): array
    {
        return $this->stores()
            ->pluck('id')
            ->merge($this->managedStores()->pluck('stores.id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function accessibleStores(): Builder
    {
        return Store::query()->where(function (Builder $query): void {
            $query->where('user_id', $this->id)
                ->orWhereHas('members', fn (Builder $members) => $members->where('users.id', $this->id));
        });
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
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

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function serviceBookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)->latest();
    }

    public function standaloneProducts(): HasMany
    {
        return $this->hasMany(Product::class, 'user_id')->whereNull('store_id');
    }

    public function standaloneOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_user_id')->whereNull('store_id');
    }

    public function effectivePaystackSubaccountCode(): ?string
    {
        if (filled($this->paystack_subaccount_code)) {
            return (string) $this->paystack_subaccount_code;
        }

        $fallbackStoreCode = $this->stores()
            ->where('is_demo', false)
            ->where('accepts_online_payment', true)
            ->whereNotNull('paystack_subaccount_code')
            ->latest()
            ->value('paystack_subaccount_code');

        return filled($fallbackStoreCode) ? (string) $fallbackStoreCode : null;
    }

    public function effectivePickupLocation(): string
    {
        if (filled($this->pickup_location ?: $this->campus_zone)) {
            return (string) ($this->pickup_location ?: $this->campus_zone);
        }

        $fallbackStore = $this->stores()->where('is_demo', false)->latest()->first(['pickup_location', 'campus_zone']);
        if ($fallbackStore && filled($fallbackStore->pickup_location ?: $fallbackStore->campus_zone)) {
            return (string) ($fallbackStore->pickup_location ?: $fallbackStore->campus_zone);
        }

        return 'Campus pickup';
    }

    public function whatsappUrl(?string $message = null): string
    {
        $rawPhone = $this->whatsapp_number ?: $this->phone;
        if (blank($rawPhone)) {
            $rawPhone = $this->stores()->where('is_demo', false)->whereNotNull('whatsapp_number')->latest()->value('whatsapp_number');
        }
        $digits = preg_replace('/\D+/', '', (string) $rawPhone) ?? '';
        $base = 'https://wa.me/' . $digits;

        if ($message !== null && $message !== '') {
            return $base . '?text=' . rawurlencode($message);
        }

        return $base;
    }

    /**
     * @return array<string, array{label: string}>
     */
    public function contactMethods(): array
    {
        $methods = [];

        if (($this->accepts_whatsapp_orders ?? true) && filled($this->whatsapp_number ?: $this->phone)) {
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

        if ($methods === []) {
            $fallbackStore = $this->stores()->where('is_demo', false)->latest()->first();
            if ($fallbackStore) {
                return $fallbackStore->contactMethods();
            }
        }

        return $methods;
    }

    public function contactUrl(string $method, ?string $message = null): ?string
    {
        if ($method === 'whatsapp' && ($this->accepts_whatsapp_orders ?? true) && filled($this->whatsapp_number ?: $this->phone)) {
            return $this->whatsappUrl($message);
        }
        if ($method === 'telegram' && filled($this->telegram_handle)) {
            return 'https://t.me/' . rawurlencode(ltrim((string) $this->telegram_handle, '@'));
        }
        if ($method === 'snapchat' && filled($this->snapchat_handle)) {
            return 'https://www.snapchat.com/add/' . rawurlencode(ltrim((string) $this->snapchat_handle, '@'));
        }
        if ($method === 'instagram' && filled($this->instagram_handle)) {
            return 'https://www.instagram.com/' . rawurlencode(ltrim((string) $this->instagram_handle, '@'));
        }
        if ($method === 'tiktok' && filled($this->tiktok_handle)) {
            return 'https://www.tiktok.com/@' . rawurlencode(ltrim((string) $this->tiktok_handle, '@'));
        }

        $fallbackStore = $this->stores()->where('is_demo', false)->latest()->first();
        if ($fallbackStore) {
            return $fallbackStore->contactUrl($method, $message);
        }

        return null;
    }

    public function primaryContactUrl(?string $message = null): ?string
    {
        $methods = $this->contactMethods();
        $method = array_key_first($methods);

        return $method ? $this->contactUrl($method, $message) : null;
    }
}

<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyAccountNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $attributes = [
        'seller_tier' => 'none',
    ];

    protected $fillable = [
        'name',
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
        'seller_plan_selected',
        'paystack_subscription_code',
        'paystack_subscription_status',
        'paystack_subscription_next_payment_at',
        'paystack_pending_plan_reference',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'account_number',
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
            'is_suspended' => 'boolean',
            'suspended_at' => 'datetime',
            'notify_order_updates' => 'boolean',
            'notify_seller_orders' => 'boolean',
            'notify_low_stock' => 'boolean',
            'notify_sms' => 'boolean',
            'notify_whatsapp' => 'boolean',
            'notify_telegram' => 'boolean',
            'offers_pickup' => 'boolean',
            'account_number' => 'encrypted',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' && ! $this->is_suspended;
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

    public function hasActiveProPlan(): bool
    {
        return $this->seller_tier === 'paid'
            && in_array($this->paystack_subscription_status, ['active', 'non_renewing'], true)
            && (bool) $this->paystack_subscription_next_payment_at?->isFuture();
    }

    public function hasActiveBasicPlan(): bool
    {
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
                $owner->whereIn('seller_tier', ['basic', 'paid'])
                    ->whereIn('paystack_subscription_status', ['active', 'non_renewing'])
                    ->where('paystack_subscription_next_payment_at', '>', now());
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

    public function whatsappUrl(?string $message = null): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($this->whatsapp_number ?: $this->phone)) ?? '';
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

        if (filled($this->whatsapp_number ?: $this->phone)) {
            $methods['whatsapp'] = ['label' => 'WhatsApp'];
        }

        return $methods;
    }

    public function contactUrl(string $method, ?string $message = null): ?string
    {
        return match ($method) {
            'whatsapp' => filled($this->whatsapp_number ?: $this->phone)
                ? $this->whatsappUrl($message)
                : null,
            default => null,
        };
    }

    public function primaryContactUrl(?string $message = null): ?string
    {
        $methods = $this->contactMethods();
        $method = array_key_first($methods);

        return $method ? $this->contactUrl($method, $message) : null;
    }
}

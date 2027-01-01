<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            if (($order->fulfillment_type ?? 'campus_pickup') === 'campus_pickup' && blank($order->pickup_code)) {
                $order->pickup_code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            }
        });
    }

    public function setBuyerPhoneAttribute(?string $phone): void
    {
        $this->attributes['buyer_phone'] = $phone;
        $this->attributes['buyer_phone_normalized'] = preg_replace('/\D+/', '', (string) $phone) ?: null;
    }

    protected $fillable = [
        'store_id',
        'seller_user_id',
        'user_id',
        'order_number',
        'checkout_group_id',
        'buyer_name',
        'buyer_phone',
        'buyer_email',
        'status',
        'payment_method',
        'payment_status',
        'payment_reference',
        'paid_at',
        'checkout_expires_at',
        'stock_reserved',
        'fulfillment_type',
        'pickup_location',
        'pickup_code',
        'pickup_verified_at',
        'delivery_zone',
        'subtotal',
        'delivery_fee',
        'discount_amount',
        'coupon_code',
        'total',
        'payment_total',
        'payment_fee',
        'commission_rate',
        'seller_commission_waived',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'payment_total' => 'decimal:2',
            'payment_fee' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'seller_commission_waived' => 'boolean',
            'paid_at' => 'datetime',
            'pickup_verified_at' => 'datetime',
            'checkout_expires_at' => 'datetime',
            'stock_reserved' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    public function isStandalone(): bool
    {
        return $this->store_id === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(OrderDispute::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class)->orderBy('id');
    }

    public function serviceBookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function isCancellableByBuyer(): bool
    {
        return $this->payment_status !== 'paid'
            && in_array($this->status, ['pending', 'awaiting_payment', 'preparing'], true);
    }

    public function isRefundable(): bool
    {
        return $this->payment_status === 'paid'
            && ! in_array($this->status, ['refunded', 'refund_pending'], true);
    }

    public function contactSummaryText(): string
    {
        $sellerName = $this->store?->name ?? $this->seller?->name ?? 'Seller';
        $lines = [
            "Hi {$sellerName}! I'd like to confirm order {$this->order_number}:",
            '',
        ];

        foreach ($this->items as $item) {
            $lineTotal = number_format((float) $item->line_total, 2);
            $lines[] = "- {$item->quantity}x {$item->product_name} (₦{$lineTotal})";
        }

        $fulfillment = $this->fulfillment_type === 'hostel_delivery' ? 'Hostel Delivery' : 'Campus Pickup';

        $lines[] = '';
        if ((float) $this->delivery_fee > 0) {
            $lines[] = 'Delivery: ₦' . number_format((float) $this->delivery_fee, 2);
        }

        $lines[] = 'Total: ₦' . number_format((float) $this->total, 2);
        $lines[] = "Buyer: {$this->buyer_name} ({$this->buyer_phone})";
        $location = $this->fulfillment_type === 'hostel_delivery' ? $this->delivery_zone : $this->pickup_location;
        $lines[] = "Fulfillment: {$fulfillment}" . ($location ? " - {$location}" : '');

        if ($this->notes) {
            $lines[] = "Notes: {$this->notes}";
        }

        return implode("\n", $lines);
    }

    public function whatsappSummaryText(): string
    {
        return $this->contactSummaryText();
    }
}

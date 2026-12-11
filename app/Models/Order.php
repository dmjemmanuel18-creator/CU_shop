<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    public function setBuyerPhoneAttribute(?string $phone): void
    {
        $this->attributes['buyer_phone'] = $phone;
        $this->attributes['buyer_phone_normalized'] = preg_replace('/\D+/', '', (string) $phone) ?: null;
    }

    protected $fillable = [
        'store_id',
        'user_id',
        'order_number',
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
        'delivery_zone',
        'subtotal',
        'delivery_fee',
        'total',
        'payment_total',
        'payment_fee',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'payment_total' => 'decimal:2',
            'payment_fee' => 'decimal:2',
            'paid_at' => 'datetime',
            'checkout_expires_at' => 'datetime',
            'stock_reserved' => 'boolean',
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

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function contactSummaryText(): string
    {
        $lines = [
            "Hi {$this->store->name}! I'd like to confirm order {$this->order_number}:",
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

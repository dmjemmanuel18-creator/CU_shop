<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'user_id',
        'order_number',
        'buyer_name',
        'buyer_phone',
        'status',
        'fulfillment_type',
        'pickup_location',
        'subtotal',
        'total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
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

    public function whatsappSummaryText(): string
    {
        $lines = [
            "Hi {$this->store->name}! I'd like to confirm order {$this->order_number}:",
            '',
        ];

        foreach ($this->items as $item) {
            $lineTotal = number_format((float) $item->line_total, 0);
            $lines[] = "- {$item->quantity}x {$item->product_name} (₦{$lineTotal})";
        }

        $fulfillment = $this->fulfillment_type === 'dorm_delivery' ? 'Dorm Delivery' : 'Campus Pickup';

        $lines[] = '';
        $lines[] = 'Total: ₦' . number_format((float) $this->total, 0);
        $lines[] = "Buyer: {$this->buyer_name} ({$this->buyer_phone})";
        $lines[] = "Fulfillment: {$fulfillment}" . ($this->pickup_location ? " - {$this->pickup_location}" : '');

        if ($this->notes) {
            $lines[] = "Notes: {$this->notes}";
        }

        return implode("\n", $lines);
    }
}

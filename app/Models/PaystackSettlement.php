<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaystackSettlement extends Model
{
    use HasFactory;

    protected $fillable = [
        'paystack_settlement_id',
        'store_id',
        'subaccount_code',
        'status',
        'currency',
        'total_amount',
        'total_fees',
        'total_processed',
        'settlement_date',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'total_fees' => 'decimal:2',
            'total_processed' => 'decimal:2',
            'settlement_date' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}

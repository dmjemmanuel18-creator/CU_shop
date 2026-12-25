<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $fillable = [
        'order_id',
        'store_id',
        'product_id',
        'user_id',
        'rating',
        'title',
        'body',
        'seller_reply',
        'seller_replied_at',
        'admin_reply',
        'admin_replied_by',
        'admin_replied_at',
        'status',
        'moderated_by',
        'moderation_reason',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'seller_replied_at' => 'datetime',
            'admin_replied_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function adminReplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_replied_by');
    }

    public function isVerifiedPurchase(): bool
    {
        return $this->order_id !== null;
    }
}

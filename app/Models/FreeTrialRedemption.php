<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FreeTrialRedemption extends Model
{
    protected $fillable = [
        'free_trial_id',
        'user_id',
        'plan_key',
        'discount_percentage',
        'started_at',
        'ends_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'discount_percentage' => 'integer',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function trial(): BelongsTo
    {
        return $this->belongsTo(FreeTrial::class, 'free_trial_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->ends_at->isFuture();
    }
}

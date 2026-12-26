<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class FreeTrial extends Model
{
    public const PLAN_KEYS = ['basic', 'pro', 'direct_plus'];

    public const PLAN_LABELS = [
        'basic' => 'Shop Basic',
        'pro' => 'Shop Pro',
        'direct_plus' => 'Direct Plus',
    ];

    public const TARGET_TYPES = ['user', 'campaign'];

    public const ELIGIBILITY_OPTIONS = ['all', 'customers', 'existing_vendors'];

    public const DURATION_UNITS = ['hours', 'days', 'weeks', 'months'];

    public const STATUSES = ['scheduled', 'active', 'paused', 'ended', 'expired'];

    protected $fillable = [
        'name',
        'description',
        'modal_badge',
        'modal_headline',
        'modal_cta_label',
        'modal_footer_note',
        'plan_key',
        'target_type',
        'user_id',
        'code',
        'eligibility',
        'duration_value',
        'duration_unit',
        'starts_at',
        'claim_deadline_at',
        'ends_at',
        'max_uses',
        'used_count',
        'status',
        'auto_apply_on_signup',
        'notify_user',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'duration_value' => 'integer',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'claim_deadline_at' => 'datetime',
            'ends_at' => 'datetime',
            'auto_apply_on_signup' => 'boolean',
            'notify_user' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(FreeTrialRedemption::class);
    }

    public function planLabel(): string
    {
        return self::PLAN_LABELS[$this->plan_key] ?? ucfirst(str_replace('_', ' ', $this->plan_key));
    }

    public function durationLabel(): string
    {
        $value = max(1, (int) $this->duration_value);
        $unit = rtrim($this->duration_unit ?: 'days', 's');

        return "{$value} {$unit}" . ($value === 1 ? '' : 's');
    }

    public function computeEndsAt(?Carbon $start = null): Carbon
    {
        $base = ($start ?? now())->copy();
        $value = max(1, (int) $this->duration_value);

        return match ($this->duration_unit) {
            'hours' => $base->addHours($value),
            'weeks' => $base->addWeeks($value),
            'months' => $base->addMonths($value),
            default => $base->addDays($value),
        };
    }

    public function effectiveStatus(): string
    {
        if (in_array($this->status, ['paused', 'ended'], true)) {
            return $this->status;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return 'expired';
        }

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        if ($this->target_type === 'campaign' && $this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return 'ended';
        }

        return 'active';
    }

    public function subscriptionCode(): string
    {
        return 'TRIAL-' . $this->id;
    }

    public function hasClaimDeadlinePassed(): bool
    {
        return $this->claim_deadline_at !== null && $this->claim_deadline_at->isPast();
    }

    public function isClaimWindowOpen(): bool
    {
        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->claim_deadline_at !== null && $this->claim_deadline_at->isPast()) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return false;
        }

        return true;
    }

    public function isClaimableBy(User $user): bool
    {
        if ($this->target_type !== 'campaign') {
            return false;
        }

        if ($this->effectiveStatus() !== 'active') {
            return false;
        }

        if (! $this->isClaimWindowOpen()) {
            return false;
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return false;
        }

        if ($this->eligibility === 'customers' && $user->role !== 'customer') {
            return false;
        }

        if ($this->eligibility === 'existing_vendors' && $user->role !== 'vendor') {
            return false;
        }

        if ($this->redemptions()->where('user_id', $user->id)->exists()) {
            return false;
        }

        return true;
    }
}

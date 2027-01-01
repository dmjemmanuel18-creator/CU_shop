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
        'header_tag_label',
        'plan_key',
        'applicable_plans',
        'discount_percentage',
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
            'applicable_plans' => 'array',
            'discount_percentage' => 'integer',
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

    /**
     * @return array<int, string>
     */
    public function planKeys(): array
    {
        $plans = is_array($this->applicable_plans) ? $this->applicable_plans : [];
        $normalized = array_values(array_unique(array_filter(
            $plans,
            fn ($key) => is_string($key) && in_array($key, self::PLAN_KEYS, true),
        )));

        if ($normalized !== []) {
            return $normalized;
        }

        return in_array($this->plan_key, self::PLAN_KEYS, true) ? [$this->plan_key] : ['pro'];
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function planOptions(): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => self::PLAN_LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key)),
        ], $this->planKeys());
    }

    public function supportsPlan(string $planKey): bool
    {
        return in_array($planKey, $this->planKeys(), true);
    }

    public function isMultiPlan(): bool
    {
        return count($this->planKeys()) > 1;
    }

    public function planLabelFor(?string $planKey = null): string
    {
        $key = $planKey && in_array($planKey, self::PLAN_KEYS, true) ? $planKey : $this->plan_key;

        return self::PLAN_LABELS[$key] ?? ucfirst(str_replace('_', ' ', (string) $key));
    }

    public function planLabel(): string
    {
        $keys = $this->planKeys();
        if (count($keys) === count(self::PLAN_KEYS)) {
            return 'All plans';
        }

        $labels = array_map(fn (string $key) => self::PLAN_LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key)), $keys);
        if (count($labels) === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode(', ', $labels) . ' & ' . $last;
    }

    public function isFreeTrial(): bool
    {
        return (int) ($this->discount_percentage ?? 100) >= 100;
    }

    public function discountLabel(): string
    {
        $pct = max(1, min(100, (int) ($this->discount_percentage ?? 100)));

        return $pct >= 100 ? '100% off (Free trial)' : "{$pct}% off";
    }

    public function defaultHeaderTagLabel(): string
    {
        return $this->isFreeTrial() ? 'Free trial available' : 'Promo available';
    }

    public function resolvedHeaderTagLabel(): string
    {
        return filled($this->header_tag_label)
            ? trim((string) $this->header_tag_label)
            : $this->defaultHeaderTagLabel();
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

    public function subscriptionCodeForUser(User|int $user): string
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return 'TRIAL-' . $this->id . '-U' . $userId;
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
        if ($user->isAdmin()) {
            return false;
        }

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

<?php

namespace App\Services;

use App\Models\FreeTrial;
use App\Models\FreeTrialRedemption;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FreeTrialService
{
    public function __construct(
        private readonly SellerSubscriptionLifecycleService $lifecycle,
    ) {}

    public function isAlreadyOnTrialPlan(FreeTrial $trial, User $user): bool
    {
        if ($trial->plan_key === 'direct_plus') {
            return $user->hasActiveDirectPlusPlan()
                && ! $user->isInDirectGracePeriod()
                && $user->direct_paystack_subscription_next_payment_at?->isFuture();
        }

        if ($trial->plan_key === 'pro') {
            return $user->hasActiveProPlan()
                && ! $user->isInSubscriptionGracePeriod()
                && $user->paystack_subscription_next_payment_at?->isFuture();
        }

        return $user->hasActiveBasicPlan()
            && ! $user->isInSubscriptionGracePeriod()
            && $user->paystack_subscription_next_payment_at?->isFuture();
    }

    public function activateForUser(
        FreeTrial $trial,
        User $user,
        ?Carbon $startsAt = null,
        ?Carbon $endsAt = null,
        bool $incrementUsage = true,
    ): FreeTrialRedemption {
        return DB::transaction(function () use ($trial, $user, $startsAt, $endsAt, $incrementUsage): FreeTrialRedemption {
            $alreadyOnPlan = $endsAt === null && $this->isAlreadyOnTrialPlan($trial, $user);

            if ($user->role === 'customer') {
                $user->forceFill(['role' => 'vendor'])->save();
            }

            if ($alreadyOnPlan) {
                if ($trial->plan_key === 'direct_plus') {
                    $baseDate = $user->direct_paystack_subscription_next_payment_at->copy();
                    $end = $trial->computeEndsAt($baseDate);
                    $user->forceFill([
                        'direct_paystack_subscription_next_payment_at' => $end,
                    ])->save();
                    $start = $baseDate;
                } else {
                    $baseDate = $user->paystack_subscription_next_payment_at->copy();
                    $end = $trial->computeEndsAt($baseDate);
                    $user->forceFill([
                        'paystack_subscription_next_payment_at' => $end,
                    ])->save();
                    $start = $baseDate;
                }
            } else {
                $start = ($startsAt ?? now())->copy();
                $useCampaignEndDate = $endsAt === null
                    && $trial->target_type === 'campaign'
                    && $trial->ends_at !== null
                    && $trial->ends_at->isFuture();
                $end = ($endsAt ?? ($useCampaignEndDate ? $trial->ends_at : $trial->computeEndsAt($start)))->copy();
                $trialCode = $trial->subscriptionCode();
                if ($trial->plan_key === 'direct_plus') {
                    $this->lifecycle->activateDirectPlusPlan($user, $trialCode, $end);
                } else {
                    $tier = $trial->plan_key === 'pro' ? 'paid' : 'basic';
                    $this->lifecycle->activatePlan($user, $tier, $trialCode, $end);
                }
            }

            $existing = FreeTrialRedemption::query()
                ->where('free_trial_id', $trial->id)
                ->where('user_id', $user->id)
                ->first();

            $redemption = FreeTrialRedemption::updateOrCreate(
                [
                    'free_trial_id' => $trial->id,
                    'user_id' => $user->id,
                ],
                [
                    'plan_key' => $trial->plan_key,
                    'started_at' => $start,
                    'ends_at' => $end,
                    'status' => 'active',
                ],
            );

            if ($incrementUsage && ! $existing) {
                $trial->increment('used_count');
            }

            if ($trial->notify_user) {
                $actionUrl = $alreadyOnPlan
                    ? '/subscriptions'
                    : ($trial->plan_key === 'direct_plus' ? '/direct-admin' : '/seller-plan?from=signup');

                UserNotification::create([
                    'user_id' => $user->id,
                    'type' => 'free_trial_activated',
                    'title' => $alreadyOnPlan
                        ? sprintf('%s credit applied to your next payment', $trial->planLabel())
                        : sprintf('%s free trial activated', $trial->planLabel()),
                    'body' => $alreadyOnPlan
                        ? sprintf(
                            'Your "%s" promo (%s) was applied to your active %s plan. Your next billing date is now %s.',
                            $trial->name,
                            $trial->durationLabel(),
                            $trial->planLabel(),
                            $end->format('M j, Y g:i A'),
                        )
                        : sprintf(
                            'Your free trial "%s" for %s is now active and expires on %s.',
                            $trial->name,
                            $trial->planLabel(),
                            $end->format('M j, Y g:i A'),
                        ),
                    'action_url' => $actionUrl,
                ]);
            }

            return $redemption;
        });
    }

    public function revokeRedemption(FreeTrialRedemption $redemption, string $status = 'revoked'): void
    {
        DB::transaction(function () use ($redemption, $status): void {
            $redemption->update(['status' => $status]);
            $user = $redemption->user;
            if (! $user) {
                return;
            }

            $trialCode = 'TRIAL-' . $redemption->free_trial_id;
            if ($redemption->plan_key === 'direct_plus') {
                if ($user->direct_paystack_subscription_code === $trialCode) {
                    $this->lifecycle->expireDirectPlusToFree($user, $status === 'expired' ? 'expired' : 'cancelled');
                }
            } else {
                if ($user->paystack_subscription_code === $trialCode) {
                    $this->lifecycle->lockSellerShops($user, $status === 'expired' ? 'expired' : 'cancelled');
                }
            }
        });
    }

    public function syncExtendedEndDate(FreeTrial $trial, Carbon $newEndsAt): void
    {
        DB::transaction(function () use ($trial, $newEndsAt): void {
            $trial->update([
                'ends_at' => $newEndsAt,
                'status' => $trial->starts_at && $trial->starts_at->isFuture() ? 'scheduled' : 'active',
            ]);

            if ($trial->target_type === 'user' && $trial->user) {
                $trialCode = $trial->subscriptionCode();
                $redemption = FreeTrialRedemption::query()
                    ->where('free_trial_id', $trial->id)
                    ->where('user_id', $trial->user_id)
                    ->first();

                if ($redemption) {
                    $redemption->update([
                        'ends_at' => $newEndsAt,
                        'status' => 'active',
                    ]);
                }

                $user = $trial->user;
                if ($trial->plan_key === 'direct_plus' && ($user->direct_paystack_subscription_code === $trialCode || $redemption?->status === 'active')) {
                    $this->lifecycle->activateDirectPlusPlan($user, $trialCode, $newEndsAt);
                } elseif ($trial->plan_key !== 'direct_plus' && ($user->paystack_subscription_code === $trialCode || $redemption?->status === 'active')) {
                    $tier = $trial->plan_key === 'pro' ? 'paid' : 'basic';
                    $this->lifecycle->activatePlan($user, $tier, $trialCode, $newEndsAt);
                }
            }
        });
    }

    public function revokeAllForTrial(FreeTrial $trial, string $status = 'revoked'): int
    {
        $count = 0;
        $trial->redemptions()
            ->where('status', 'active')
            ->with('user')
            ->get()
            ->each(function (FreeTrialRedemption $redemption) use ($status, &$count): void {
                $this->revokeRedemption($redemption, $status);
                $count++;
            });

        return $count;
    }

    public function processLifecycle(): array
    {
        $now = now();
        $activated = 0;
        $expiredTrials = 0;
        $expiredRedemptions = 0;

        FreeTrial::query()
            ->where('status', 'scheduled')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->with('user')
            ->get()
            ->each(function (FreeTrial $trial) use ($now, &$activated): void {
                $trial->update(['status' => 'active']);
                if ($trial->target_type === 'user' && $trial->user) {
                    $end = $trial->ends_at && $trial->ends_at->isFuture()
                        ? $trial->ends_at
                        : $trial->computeEndsAt($now);
                    $this->activateForUser($trial, $trial->user, $now, $end);
                }
                $activated++;
            });

        $expiredTrials = FreeTrial::query()
            ->whereIn('status', ['active', 'scheduled', 'paused'])
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->update(['status' => 'expired']);

        $expiredRedemptions = FreeTrialRedemption::query()
            ->where('status', 'active')
            ->where('ends_at', '<=', $now)
            ->update(['status' => 'expired']);

        return [
            'trials_activated' => $activated,
            'trials_expired' => $expiredTrials,
            'trial_redemptions_expired' => $expiredRedemptions,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function availableOffersForUser(User $user): array
    {
        return FreeTrial::query()
            ->where('target_type', 'campaign')
            ->where('status', 'active')
            ->whereNull('code')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('claim_deadline_at')->orWhere('claim_deadline_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('auto_apply_on_signup')
            ->orderBy('ends_at')
            ->get()
            ->filter(fn (FreeTrial $trial) => $trial->isClaimableBy($user))
            ->map(fn (FreeTrial $trial) => [
                'id' => (int) $trial->id,
                'name' => $trial->name,
                'description' => $trial->description,
                'planKey' => $trial->plan_key,
                'planLabel' => $trial->planLabel(),
                'durationLabel' => $trial->durationLabel(),
                'claimDeadlineAt' => $trial->claim_deadline_at?->toIso8601String(),
                'endsAt' => $trial->ends_at?->toIso8601String(),
                'spotsLeft' => $trial->max_uses !== null ? max(0, $trial->max_uses - $trial->used_count) : null,
            ])->values()->all();
    }

    /**
     * Active site-wide promo banner offers (one Open offer + one Promo-Code offer).
     * Automatically hides everything if the user already has an active free trial redemption,
     * and excludes any specific campaign the user already redeemed or is ineligible for.
     *
     * @return array{openOffer: array<string, mixed>|null, promoCodeOffer: array<string, mixed>|null}
     */
    public function activeSiteBannerOffers(?User $user): array
    {
        if ($user !== null) {
            $hasActiveTrial = FreeTrialRedemption::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->where('ends_at', '>', now())
                ->exists();

            if ($hasActiveTrial) {
                return ['openOffer' => null, 'promoCodeOffer' => null];
            }
        }

        $redeemedIds = $user !== null
            ? FreeTrialRedemption::query()
                ->where('user_id', $user->id)
                ->pluck('free_trial_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $campaigns = FreeTrial::query()
            ->where('target_type', 'campaign')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('claim_deadline_at')->orWhere('claim_deadline_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
            ->orderByDesc('auto_apply_on_signup')
            ->orderByRaw('CASE WHEN ends_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('ends_at')
            ->get()
            ->filter(function (FreeTrial $trial) use ($user, $redeemedIds): bool {
                if (in_array((int) $trial->id, $redeemedIds, true)) {
                    return false;
                }

                if ($user === null) {
                    return in_array($trial->eligibility, ['all', 'customers'], true);
                }

                if ($trial->eligibility === 'customers' && $user->role !== 'customer') {
                    return false;
                }

                if ($trial->eligibility === 'existing_vendors' && $user->role !== 'vendor') {
                    return false;
                }

                return true;
            });

        $format = fn (?FreeTrial $trial) => $trial ? [
            'id' => (int) $trial->id,
            'kind' => filled($trial->code) ? 'promo_code' : 'open',
            'name' => $trial->name,
            'description' => $trial->description,
            'modalBadge' => $trial->modal_badge,
            'modalHeadline' => $trial->modal_headline,
            'modalCtaLabel' => $trial->modal_cta_label,
            'modalFooterNote' => $trial->modal_footer_note,
            'planKey' => $trial->plan_key,
            'planLabel' => $trial->planLabel(),
            'durationLabel' => $trial->durationLabel(),
            'code' => $trial->code,
            'startsAt' => $trial->starts_at?->toIso8601String(),
            'claimDeadlineAt' => $trial->claim_deadline_at?->toIso8601String(),
            'endsAt' => $trial->ends_at?->toIso8601String(),
            'maxUses' => $trial->max_uses,
            'usedCount' => (int) $trial->used_count,
            'spotsLeft' => $trial->max_uses !== null ? max(0, $trial->max_uses - $trial->used_count) : null,
            'claimUrl' => $trial->plan_key === 'direct_plus' ? '/seller-plan?mode=direct' : '/seller-plan',
        ] : null;

        $open = $campaigns->first(fn (FreeTrial $t) => blank($t->code));
        $promo = $campaigns->first(fn (FreeTrial $t) => filled($t->code));

        return [
            'openOffer' => $format($open),
            'promoCodeOffer' => $format($promo),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activeRedemptionForUser(User $user): ?array
    {
        $redemption = FreeTrialRedemption::query()
            ->with('trial:id,name,plan_key,duration_value,duration_unit')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->latest('ends_at')
            ->first();

        if (! $redemption) {
            return null;
        }

        return [
            'id' => (int) $redemption->id,
            'trialName' => $redemption->trial?->name ?? 'Free trial',
            'planKey' => $redemption->plan_key,
            'planLabel' => FreeTrial::PLAN_LABELS[$redemption->plan_key] ?? $redemption->plan_key,
            'endsAt' => $redemption->ends_at->toIso8601String(),
            'daysRemaining' => max(1, (int) ceil(now()->diffInSeconds($redemption->ends_at, false) / 86400)),
        ];
    }
}

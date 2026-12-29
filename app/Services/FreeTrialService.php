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

    public function resolvePlanKeyForClaim(FreeTrial $trial, ?string $selectedPlanKey = null): string
    {
        if ($selectedPlanKey !== null && $trial->supportsPlan($selectedPlanKey)) {
            return $selectedPlanKey;
        }

        $keys = $trial->planKeys();

        return $keys[0] ?? $trial->plan_key;
    }

    public function isAlreadyOnTrialPlan(FreeTrial $trial, User $user, ?string $planKey = null): bool
    {
        $targetPlan = $this->resolvePlanKeyForClaim($trial, $planKey);

        if ($targetPlan === 'direct_plus') {
            return $user->hasActiveDirectPlusPlan()
                && ! $user->isInDirectGracePeriod()
                && $user->direct_paystack_subscription_next_payment_at?->isFuture();
        }

        if ($targetPlan === 'pro') {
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
        ?string $selectedPlanKey = null,
    ): FreeTrialRedemption {
        return DB::transaction(function () use ($trial, $user, $startsAt, $endsAt, $incrementUsage, $selectedPlanKey): FreeTrialRedemption {
            $planKey = $this->resolvePlanKeyForClaim($trial, $selectedPlanKey);
            $planLabel = $trial->planLabelFor($planKey);
            $discountPercent = max(1, min(100, (int) ($trial->discount_percentage ?? 100)));
            $isFreeTrial = $discountPercent >= 100;
            $alreadyOnPlan = $isFreeTrial && $endsAt === null && $this->isAlreadyOnTrialPlan($trial, $user, $planKey);

            if ($isFreeTrial && $user->role === 'customer') {
                $user->forceFill(['role' => 'vendor'])->save();
            }

            if (! $isFreeTrial) {
                $start = ($startsAt ?? now())->copy();
                $useCampaignEndDate = $endsAt === null
                    && $trial->target_type === 'campaign'
                    && $trial->ends_at !== null
                    && $trial->ends_at->isFuture();
                $end = ($endsAt ?? ($useCampaignEndDate ? $trial->ends_at : $trial->computeEndsAt($start)))->copy();

                $newDiscount = max((int) ($user->next_subscription_discount_percent ?? 0), $discountPercent);
                $user->forceFill([
                    'next_subscription_discount_percent' => min(99, $newDiscount),
                ])->save();
            } elseif ($alreadyOnPlan) {
                if ($planKey === 'direct_plus') {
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
                $trialCode = $trial->subscriptionCodeForUser($user);
                if ($planKey === 'direct_plus') {
                    $this->lifecycle->activateDirectPlusPlan($user, $trialCode, $end);
                } else {
                    $tier = $planKey === 'pro' ? 'paid' : 'basic';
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
                    'plan_key' => $planKey,
                    'discount_percentage' => $discountPercent,
                    'started_at' => $start,
                    'ends_at' => $end,
                    'status' => 'active',
                ],
            );

            if ($incrementUsage && ! $existing) {
                $trial->increment('used_count');
            }

            if ($trial->notify_user) {
                if (! $isFreeTrial) {
                    $actionUrl = $planKey === 'direct_plus' ? '/seller-plan?mode=direct' : '/seller-plan';
                    $title = sprintf('%d%% %s promo applied', $discountPercent, $planLabel);
                    $body = sprintf(
                        'Your promo "%s" (%d%% off) has been applied to your account. You will receive %d%% off your next %s subscription payment.',
                        $trial->name,
                        $discountPercent,
                        $discountPercent,
                        $planLabel,
                    );
                } elseif ($alreadyOnPlan) {
                    $actionUrl = '/subscriptions';
                    $title = sprintf('%s credit applied to your next payment', $planLabel);
                    $body = sprintf(
                        'Your "%s" free trial (%s) was applied to your active %s plan. Your next billing date is now %s.',
                        $trial->name,
                        $trial->durationLabel(),
                        $planLabel,
                        $end->format('d/m/Y H:i'),
                    );
                } else {
                    $actionUrl = $planKey === 'direct_plus' ? '/direct-admin' : '/seller-plan?from=signup';
                    $title = sprintf('%s free trial activated', $planLabel);
                    $body = sprintf(
                        'Your free trial "%s" for %s is now active and expires on %s.',
                        $trial->name,
                        $planLabel,
                        $end->format('d/m/Y H:i'),
                    );
                }

                UserNotification::create([
                    'user_id' => $user->id,
                    'type' => $isFreeTrial ? 'free_trial_activated' : 'promo_discount_applied',
                    'title' => $title,
                    'body' => $body,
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

            $discountPercent = (int) ($redemption->discount_percentage ?? 100);
            if ($discountPercent < 100) {
                if ((int) ($user->next_subscription_discount_percent ?? 0) === $discountPercent) {
                    $user->forceFill([
                        'next_subscription_discount_percent' => $user->hasReferralDiscountCredits() ? 50 : 0,
                    ])->save();
                }

                return;
            }

            $trialCode = 'TRIAL-' . $redemption->free_trial_id;
            $userTrialCode = $trialCode . '-U' . $user->id;
            if ($redemption->plan_key === 'direct_plus') {
                if (in_array($user->direct_paystack_subscription_code, [$userTrialCode, $trialCode], true)) {
                    $this->lifecycle->expireDirectPlusToFree($user, $status === 'expired' ? 'expired' : 'cancelled');
                }
            } else {
                if (in_array($user->paystack_subscription_code, [$userTrialCode, $trialCode], true)) {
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
                $trialCode = $trial->subscriptionCodeForUser($trial->user);
                $legacyCode = $trial->subscriptionCode();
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

                $targetPlanKey = $redemption?->plan_key ?? $trial->plan_key;
                $user = $trial->user;
                if ($targetPlanKey === 'direct_plus' && (in_array($user->direct_paystack_subscription_code, [$trialCode, $legacyCode], true) || $redemption?->status === 'active')) {
                    $this->lifecycle->activateDirectPlusPlan($user, $trialCode, $newEndsAt);
                } elseif ($targetPlanKey !== 'direct_plus' && (in_array($user->paystack_subscription_code, [$trialCode, $legacyCode], true) || $redemption?->status === 'active')) {
                    $tier = $targetPlanKey === 'pro' ? 'paid' : 'basic';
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
     * Best currently claimable open (no-code) campaign promo applicable to the given plan key.
     * Returns null for admins or users who already hold an active free-trial redemption.
     */
    public function bestOpenPromoForPlan(User $user, string $planKey): ?FreeTrial
    {
        if ($user->isAdmin() || $this->activeRedemptionForUser($user) !== null) {
            return null;
        }

        $now = now();

        return FreeTrial::query()
            ->where('target_type', 'campaign')
            ->where('status', 'active')
            ->whereNull('code')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('claim_deadline_at')->orWhere('claim_deadline_at', '>', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('discount_percentage')
            ->orderByDesc('auto_apply_on_signup')
            ->orderByRaw('CASE WHEN ends_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('ends_at')
            ->get()
            ->first(fn (FreeTrial $trial) => $trial->supportsPlan($planKey) && $trial->isClaimableBy($user));
    }

    /**
     * Idempotently record redemption of a discounted (<100%) promo once Paystack payment succeeds.
     */
    public function recordPaidPromoRedemption(FreeTrial $trial, User $user, string $planKey): FreeTrialRedemption
    {
        return DB::transaction(function () use ($trial, $user, $planKey): FreeTrialRedemption {
            $discountPercent = max(1, min(99, (int) ($trial->discount_percentage ?? 0)));
            $start = now();
            $useCampaignEndDate = $trial->target_type === 'campaign'
                && $trial->ends_at !== null
                && $trial->ends_at->isFuture();
            $end = ($useCampaignEndDate ? $trial->ends_at : $trial->computeEndsAt($start))->copy();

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
                    'plan_key' => $planKey,
                    'discount_percentage' => $discountPercent,
                    'started_at' => $existing?->started_at ?? $start,
                    'ends_at' => $existing?->ends_at ?? $end,
                    'status' => 'active',
                ],
            );

            if (! $existing) {
                $trial->increment('used_count');

                if ($trial->notify_user) {
                    $planLabel = $trial->planLabelFor($planKey);
                    UserNotification::create([
                        'user_id' => $user->id,
                        'type' => 'promo_discount_applied',
                        'title' => sprintf('%d%% %s promo applied', $discountPercent, $planLabel),
                        'body' => sprintf(
                            'Your payment used "%s" (%d%% off) on your %s plan.',
                            $trial->name,
                            $discountPercent,
                            $planLabel,
                        ),
                        'action_url' => $planKey === 'direct_plus' ? '/direct-admin' : '/subscriptions',
                    ]);
                }
            }

            return $redemption;
        });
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
                'planKeys' => $trial->planKeys(),
                'planOptions' => $trial->planOptions(),
                'isMultiPlan' => $trial->isMultiPlan(),
                'planLabel' => $trial->planLabel(),
                'discountPercentage' => (int) ($trial->discount_percentage ?? 100),
                'isFreeTrial' => $trial->isFreeTrial(),
                'headerTagLabel' => $trial->resolvedHeaderTagLabel(),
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
        $now = now();
        $redeemedIds = [];

        if ($user !== null) {
            $redemptions = FreeTrialRedemption::query()
                ->where('user_id', $user->id)
                ->get(['free_trial_id', 'discount_percentage', 'status', 'ends_at']);

            $hasActiveTrial = $redemptions->contains(
                fn (FreeTrialRedemption $r) => (int) $r->discount_percentage >= 100
                    && $r->status === 'active'
                    && $r->ends_at !== null
                    && $r->ends_at->gt($now),
            );

            if ($hasActiveTrial) {
                return ['openOffer' => null, 'promoCodeOffer' => null];
            }

            $redeemedIds = $redemptions
                ->pluck('free_trial_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $activeCampaigns = \Illuminate\Support\Facades\Cache::remember(
            'promo:active_campaigns_list',
            60,
            fn () => FreeTrial::query()
                ->where('target_type', 'campaign')
                ->where('status', 'active')
                ->orderByDesc('auto_apply_on_signup')
                ->orderByRaw('CASE WHEN ends_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('ends_at')
                ->get(),
        );

        $campaigns = $activeCampaigns
            ->filter(function (FreeTrial $trial) use ($user, $redeemedIds, $now): bool {
                if ($trial->starts_at !== null && $trial->starts_at->gt($now)) {
                    return false;
                }
                if ($trial->claim_deadline_at !== null && $trial->claim_deadline_at->lte($now)) {
                    return false;
                }
                if ($trial->ends_at !== null && $trial->ends_at->lte($now)) {
                    return false;
                }
                if ($trial->max_uses !== null && (int) $trial->used_count >= (int) $trial->max_uses) {
                    return false;
                }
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
            'headerTagLabel' => $trial->resolvedHeaderTagLabel(),
            'planKey' => $trial->plan_key,
            'planKeys' => $trial->planKeys(),
            'planOptions' => $trial->planOptions(),
            'isMultiPlan' => $trial->isMultiPlan(),
            'planLabel' => $trial->planLabel(),
            'discountPercentage' => (int) ($trial->discount_percentage ?? 100),
            'isFreeTrial' => $trial->isFreeTrial(),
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

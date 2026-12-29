<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReferralService
{
    public const MAX_REWARDED_REFERRALS = 3;

    /**
     * Validate an optional referral code at signup. Returns null if valid or blank,
     * or a user-facing error message if invalid, self-referred, or maxed out.
     */
    public function validateCode(?string $rawCode, ?User $signingUpUser = null): ?string
    {
        $code = strtoupper(trim((string) $rawCode));
        if ($code === '') {
            return null;
        }

        $referrer = User::query()
            ->whereRaw('UPPER(referral_code) = ?', [$code])
            ->where('is_suspended', false)
            ->first();

        if (! $referrer) {
            return 'That referral code was not found. Double-check the code or leave it blank.';
        }

        if ($signingUpUser && (int) $referrer->id === (int) $signingUpUser->id) {
            return 'You cannot use your own referral code.';
        }

        $rewardedCount = Referral::query()
            ->where('referrer_id', $referrer->id)
            ->where('status', 'rewarded')
            ->count();

        if ($rewardedCount >= self::MAX_REWARDED_REFERRALS) {
            return 'This referral code has already reached its maximum of ' . self::MAX_REWARDED_REFERRALS . ' referral rewards.';
        }

        return null;
    }

    public function attributeSignup(User $newUser, ?string $rawCode): ?Referral
    {
        $code = strtoupper(trim((string) $rawCode));
        if ($code === '') {
            return null;
        }

        $referrer = User::query()
            ->whereRaw('UPPER(referral_code) = ?', [$code])
            ->where('is_suspended', false)
            ->first();

        if (! $referrer || (int) $referrer->id === (int) $newUser->id) {
            return null;
        }

        $rewardedCount = Referral::query()
            ->where('referrer_id', $referrer->id)
            ->where('status', 'rewarded')
            ->count();

        if ($rewardedCount >= self::MAX_REWARDED_REFERRALS) {
            return null;
        }

        return DB::transaction(function () use ($referrer, $newUser, $code): Referral {
            $newUser->forceFill(['referred_by_user_id' => $referrer->id])->saveQuietly();

            return Referral::firstOrCreate(
                ['referred_user_id' => $newUser->id],
                [
                    'referrer_id' => $referrer->id,
                    'code_used' => $code,
                    'status' => 'pending',
                ],
            );
        });
    }

    public function qualifyAndRewardForUser(User $referredUser, string $reason = 'Verified Campus Store account'): ?Referral
    {
        $referral = Referral::query()
            ->with('referrer')
            ->where('referred_user_id', $referredUser->id)
            ->where('status', 'pending')
            ->first();

        if (! $referral || ! $referral->referrer) {
            return null;
        }

        return $this->grantReward($referral, $reason);
    }

    public function grantReward(Referral $referral, ?string $reason = null): Referral
    {
        if ($referral->status === 'rewarded') {
            return $referral;
        }

        $referral->loadMissing(['referrer', 'referredUser']);
        if (! $referral->referrer) {
            return $referral;
        }

        $shouldPrepareAutoRenew = false;
        $referrerId = (int) $referral->referrer_id;

        $result = DB::transaction(function () use ($referral, $referrerId, $reason, &$shouldPrepareAutoRenew): Referral {
            $lockedReferral = Referral::query()->whereKey($referral->id)->lockForUpdate()->first();
            if (! $lockedReferral || $lockedReferral->status === 'rewarded') {
                return $lockedReferral?->fresh(['referrer', 'referredUser']) ?? $referral;
            }

            $referrer = User::query()->whereKey($referrerId)->lockForUpdate()->first();
            if (! $referrer) {
                return $lockedReferral;
            }

            $now = now();
            $rewardedCount = Referral::query()
                ->where('referrer_id', $referrer->id)
                ->where('status', 'rewarded')
                ->count();

            if ($rewardedCount >= self::MAX_REWARDED_REFERRALS) {
                $lockedReferral->update([
                    'status' => 'qualified',
                    'reward_note' => 'Referrer has already reached the maximum of ' . self::MAX_REWARDED_REFERRALS . ' referral rewards.',
                    'qualified_at' => $lockedReferral->qualified_at ?? $now,
                ]);

                return $lockedReferral->fresh(['referrer', 'referredUser']) ?? $lockedReferral;
            }

            $newRewardedTotal = $rewardedCount + 1;
            $referredName = $referral->referredUser?->name ?? 'A new student';

            if ($referrer->isPaidPlanMember()) {
                $credits = min(self::MAX_REWARDED_REFERRALS, $referrer->referralDiscountCreditsCount() + 1);
                $referrer->forceFill([
                    'referral_discount_credits' => $credits,
                    'next_subscription_discount_percent' => max((int) ($referrer->next_subscription_discount_percent ?? 0), 50),
                ])->save();

                $shouldPrepareAutoRenew = true;
                $onTrialOrPromo = $referrer->hasActivePromoOrTrial();
                $trialSuffix = $onTrialOrPromo ? ' (after your current trial/promo)' : '';
                $capSuffix = $newRewardedTotal >= self::MAX_REWARDED_REFERRALS
                    ? ' You have reached the maximum of ' . self::MAX_REWARDED_REFERRALS . ' referral rewards.'
                    : '';

                $rewardType = 'subscription_50_off';
                $rewardNote = sprintf(
                    '50%% off next due full payment credited (%d queued, %d/%d cap)%s',
                    $credits,
                    $newRewardedTotal,
                    self::MAX_REWARDED_REFERRALS,
                    $reason ? " ({$reason})" : '',
                );

                if ($credits === 1) {
                    $notifTitle = 'Referral reward unlocked: 50% off your next due payment!';
                    $notifBody = sprintf(
                        '%s joined Campus Store with your referral code. Your next due full subscription payment%s will automatically be 50%% off (1 referral reward due).%s',
                        $referredName,
                        $trialSuffix,
                        $capSuffix,
                    );
                } else {
                    $notifTitle = sprintf('Referral rewards updated: %d due payments at 50%% off!', $credits);
                    $notifBody = sprintf(
                        '%s joined Campus Store with your referral code. You now have %d referral rewards queued - your next %d due full subscription payments%s will each be 50%% off.%s',
                        $referredName,
                        $credits,
                        $credits,
                        $trialSuffix,
                        $capSuffix,
                    );
                }

                $actionUrl = ($referrer->hasActiveShopPlan() || $referrer->hasActiveDirectPlusPlan())
                    ? '/subscriptions'
                    : '/seller-plan';
            } else {
                $base = $referrer->commission_free_until && $referrer->commission_free_until->isFuture()
                    ? $referrer->commission_free_until->copy()
                    : $now->copy();
                $expiresAt = $base->addDays(7);

                $referrer->forceFill([
                    'commission_free_until' => $expiresAt,
                ])->save();

                $rewardType = 'commission_free_week';
                $rewardNote = sprintf(
                    'Commission-free week granted until %s (%d/%d cap)%s',
                    $expiresAt->format('d/m/Y'),
                    $newRewardedTotal,
                    self::MAX_REWARDED_REFERRALS,
                    $reason ? " ({$reason})" : '',
                );
                $notifTitle = 'Referral reward unlocked: 7-day commission-free week!';
                $notifBody = sprintf(
                    '%s joined Campus Store with your referral code. Your platform commission share is waived through %s (%d of %d referral rewards used).',
                    $referredName,
                    $expiresAt->format('d/m/Y'),
                    $newRewardedTotal,
                    self::MAX_REWARDED_REFERRALS,
                );
                $actionUrl = '/profile#referrals';
            }

            $lockedReferral->update([
                'status' => 'rewarded',
                'reward_type' => $rewardType,
                'reward_note' => $rewardNote,
                'qualified_at' => $lockedReferral->qualified_at ?? $now,
                'rewarded_at' => $now,
            ]);

            UserNotification::create([
                'user_id' => $referrer->id,
                'type' => 'referral.rewarded',
                'title' => $notifTitle,
                'body' => $notifBody,
                'action_url' => $actionUrl,
            ]);

            return $lockedReferral->fresh(['referrer', 'referredUser']) ?? $lockedReferral;
        });

        if ($shouldPrepareAutoRenew) {
            $freshReferrer = User::find($referrerId);
            if ($freshReferrer) {
                $this->prepareAutoRenewalForReferralCredit($freshReferrer);
            }
        }

        return $result;
    }

    /**
     * When a user with an active Paystack auto-renewing subscription holds referral discount credits,
     * pause the full-price Paystack subscription (saving their reusable card authorization) so Paystack
     * does not auto-bill 100%, letting our renewal scheduler automatically charge 50% off when due.
     */
    public function prepareAutoRenewalForReferralCredit(User $user): void
    {
        if (! $user->hasReferralDiscountCredits()) {
            return;
        }

        $paystack = app(PaystackService::class);
        if (! $paystack->isConfigured()) {
            return;
        }

        // Shop subscription
        $shopCode = (string) ($user->paystack_subscription_code ?? '');
        if (
            $user->hasActiveShopPlan()
            && ! $user->isInSubscriptionGracePeriod()
            && $user->paystack_subscription_status === 'active'
            && $shopCode !== ''
            && ! str_starts_with($shopCode, 'TRIAL-')
            && ! str_starts_with($shopCode, 'REF-AUTO-')
        ) {
            $this->pauseFullPriceSubscriptionForDiscountedAutoRenew($user, $paystack, $shopCode, 'shop');
        }

        // Direct Plus subscription
        $directCode = (string) ($user->direct_paystack_subscription_code ?? '');
        if (
            $user->hasActiveDirectPlusPlan()
            && ! $user->isInDirectGracePeriod()
            && $user->direct_paystack_subscription_status === 'active'
            && $directCode !== ''
            && ! str_starts_with($directCode, 'TRIAL-')
            && ! str_starts_with($directCode, 'REF-AUTO-')
        ) {
            $this->pauseFullPriceSubscriptionForDiscountedAutoRenew($user, $paystack, $directCode, 'direct');
        }
    }

    private function pauseFullPriceSubscriptionForDiscountedAutoRenew(
        User $user,
        PaystackService $paystack,
        string $subscriptionCode,
        string $scope,
    ): void {
        try {
            $subscription = $paystack->fetchSubscription($subscriptionCode);
            $emailToken = (string) ($subscription['email_token'] ?? '');
            $auth = is_array($subscription['authorization'] ?? null) ? $subscription['authorization'] : [];
            $reusable = (bool) ($auth['reusable'] ?? false);
            $authCode = is_string($auth['authorization_code'] ?? null) ? trim($auth['authorization_code']) : '';

            $updates = [];
            if ($reusable && $authCode !== '' && blank($user->paystack_authorization_code)) {
                $updates['paystack_authorization_code'] = $authCode;
            }

            $hasReusableAuth = filled($user->paystack_authorization_code) || ($reusable && $authCode !== '');
            if ($emailToken !== '' && $hasReusableAuth) {
                $paystack->disableSubscription($subscriptionCode, $emailToken);
                if ($scope === 'direct') {
                    $updates['direct_paystack_subscription_code'] = 'REF-AUTO-' . $user->id . '-' . now()->timestamp;
                    $updates['direct_paystack_auto_renew'] = true;
                } else {
                    $updates['paystack_subscription_code'] = 'REF-AUTO-' . $user->id . '-' . now()->timestamp;
                    $updates['paystack_auto_renew'] = true;
                }
            } elseif (! $hasReusableAuth) {
                $actionUrl = $scope === 'direct' ? '/seller-plan?mode=direct' : '/seller-plan';
                $alreadyNotified = UserNotification::query()
                    ->where('user_id', $user->id)
                    ->where('type', 'referral.manual_renewal_needed')
                    ->where('created_at', '>=', now()->subDays(7))
                    ->exists();
                if (! $alreadyNotified) {
                    UserNotification::create([
                        'user_id' => $user->id,
                        'type' => 'referral.manual_renewal_needed',
                        'title' => 'Action needed to use your 50% off referral reward',
                        'body' => 'Your current Paystack payment method is not reusable for automatic discounted renewals. Renew manually from your plan page before your billing date so your 50% off referral credit applies automatically.',
                        'action_url' => $actionUrl,
                    ]);
                }
            }

            if ($updates !== []) {
                $user->forceFill($updates)->save();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

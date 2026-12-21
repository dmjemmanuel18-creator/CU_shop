<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;

class ReferralService
{
    public const MAX_REWARDED_REFERRALS = 3;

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
        $referrer = $referral->referrer;
        if (! $referrer) {
            return $referral;
        }

        return DB::transaction(function () use ($referral, $referrer, $reason): Referral {
            $now = now();

            $rewardedCount = Referral::query()
                ->where('referrer_id', $referrer->id)
                ->where('status', 'rewarded')
                ->count();

            if ($rewardedCount >= self::MAX_REWARDED_REFERRALS) {
                $referral->update([
                    'status' => 'qualified',
                    'reward_note' => 'Referrer has already reached the maximum of ' . self::MAX_REWARDED_REFERRALS . ' referral rewards.',
                    'qualified_at' => $referral->qualified_at ?? $now,
                ]);

                return $referral->fresh(['referrer', 'referredUser']) ?? $referral;
            }

            if ($referrer->isPaidPlanMember()) {
                $referrer->forceFill([
                    'next_subscription_discount_percent' => max((int) $referrer->next_subscription_discount_percent, 50),
                ])->save();

                $rewardType = 'subscription_50_off';
                $rewardNote = '50% off next subscription payment credited' . ($reason ? " ({$reason})" : '');
                $notifTitle = 'Referral reward unlocked: 50% off your next subscription!';
                $notifBody = sprintf(
                    '%s joined Campus Store with your referral code. Your next Shop or Direct Plus subscription payment automatically gets 50%% off.',
                    $referral->referredUser?->name ?? 'A new student',
                );
                $actionUrl = '/seller-plan';
            } else {
                $base = $referrer->commission_free_until && $referrer->commission_free_until->isFuture()
                    ? $referrer->commission_free_until->copy()
                    : $now->copy();
                $expiresAt = $base->addDays(7);

                $referrer->forceFill([
                    'commission_free_until' => $expiresAt,
                ])->save();

                $rewardType = 'commission_free_week';
                $rewardNote = 'Commission-free week granted until ' . $expiresAt->format('M j, Y') . ($reason ? " ({$reason})" : '');
                $notifTitle = 'Referral reward unlocked: 7-day commission-free week!';
                $notifBody = sprintf(
                    '%s joined Campus Store with your referral code. Your platform commission share is waived through %s.',
                    $referral->referredUser?->name ?? 'A new student',
                    $expiresAt->format('M j, Y'),
                );
                $actionUrl = '/profile#referrals';
            }

            $referral->update([
                'status' => 'rewarded',
                'reward_type' => $rewardType,
                'reward_note' => $rewardNote,
                'qualified_at' => $referral->qualified_at ?? $now,
                'rewarded_at' => $now,
            ]);

            UserNotification::create([
                'user_id' => $referrer->id,
                'type' => 'referral.rewarded',
                'title' => $notifTitle,
                'body' => $notifBody,
                'action_url' => $actionUrl,
            ]);

            return $referral->fresh(['referrer', 'referredUser']) ?? $referral;
        });
    }
}

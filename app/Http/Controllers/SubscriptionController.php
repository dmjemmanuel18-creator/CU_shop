<?php

namespace App\Http\Controllers;

use App\Models\FreeTrialRedemption;
use App\Models\UserNotification;
use App\Services\FreeTrialService;
use App\Services\PaystackService;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SubscriptionController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $plans = [];

        if ($user->hasActiveShopPlan()) {
            $isPro = $user->hasActiveProPlan();
            $code = (string) ($user->paystack_subscription_code ?? '');
            $isTrial = str_starts_with($code, 'TRIAL-');
            $plans[] = [
                'type' => 'shop',
                'name' => $isPro ? 'Shop Pro' : 'Shop Basic',
                'price' => $isPro ? (int) config('paystack.pro_plan_price', 5000) : (int) config('paystack.basic_plan_price', 2500),
                'status' => $user->paystack_subscription_status ?: 'active',
                'isTrial' => $isTrial,
                'isGracePeriod' => $user->isInSubscriptionGracePeriod(),
                'renewsAt' => ($user->isInSubscriptionGracePeriod()
                    ? $user->subscription_grace_ends_at
                    : $user->paystack_subscription_next_payment_at)?->toIso8601String(),
                'canCancel' => $isTrial || in_array($user->paystack_subscription_status, ['active', 'grace_period'], true),
                'description' => $isTrial
                    ? 'Free trial access. Ending it now removes trial benefits immediately.'
                    : 'Your shop stays open until the end of your current paid period; future automatic renewals will stop.',
            ];
        }

        if ($user->hasActiveDirectPlusPlan()) {
            $code = (string) ($user->direct_paystack_subscription_code ?? '');
            $isTrial = str_starts_with($code, 'TRIAL-');
            $plans[] = [
                'type' => 'direct',
                'name' => 'Direct Plus',
                'price' => (int) config('paystack.direct_plus_plan_price', 3000),
                'status' => $user->direct_paystack_subscription_status ?: 'active',
                'isTrial' => $isTrial,
                'isGracePeriod' => $user->isInDirectGracePeriod(),
                'renewsAt' => ($user->isInDirectGracePeriod()
                    ? $user->direct_subscription_grace_ends_at
                    : $user->direct_paystack_subscription_next_payment_at)?->toIso8601String(),
                'canCancel' => $isTrial || in_array($user->direct_paystack_subscription_status, ['active', 'grace_period'], true),
                'description' => $isTrial
                    ? 'Free trial access. Ending it now reverts your account to Direct Free immediately.'
                    : 'Direct Plus stays active until the end of your paid period, then reverts automatically to Direct Free.',
            ];
        }

        return Inertia::render('Subscriptions/Manage', [
            'plans' => $plans,
            'referralDiscountCredits' => $user->referralDiscountCreditsCount(),
            'nonReferralPromoDiscountPercent' => $user->nonReferralPromoDiscountPercent(),
        ]);
    }

    public function cancel(
        Request $request,
        PaystackService $paystack,
        FreeTrialService $trialService,
        SellerSubscriptionLifecycleService $lifecycle,
    ): RedirectResponse {
        $validated = $request->validate([
            'plan_type' => ['required', Rule::in(['shop', 'direct'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $planType = $validated['plan_type'];
        $reason = trim((string) ($validated['reason'] ?? ''));

        if ($planType === 'shop') {
            if (! $user->hasActiveShopPlan()) {
                return back()->withErrors(['plan_type' => 'You do not have an active Shop Basic or Shop Pro subscription to cancel.']);
            }

            $code = (string) ($user->paystack_subscription_code ?? '');
            $planLabel = $user->hasActiveProPlan() ? 'Shop Pro' : 'Shop Basic';

            if (str_starts_with($code, 'TRIAL-')) {
                $trialId = preg_match('/^TRIAL-(\d+)(?:-U\d+)?$/', $code, $matches) ? (int) $matches[1] : 0;
                $redemption = $trialId > 0
                    ? FreeTrialRedemption::query()
                        ->where('free_trial_id', $trialId)
                        ->where('user_id', $user->id)
                        ->first()
                    : null;

                if ($redemption) {
                    $trialService->revokeRedemption($redemption, 'revoked');
                } else {
                    $lifecycle->lockSellerShops($user, 'cancelled');
                }

                UserNotification::create([
                    'user_id' => $user->id,
                    'type' => 'subscription_cancelled',
                    'title' => "{$planLabel} free trial ended",
                    'body' => "Your {$planLabel} free trial has been cancelled." . ($reason !== '' ? " Reason: {$reason}" : ''),
                    'action_url' => '/seller-plan',
                ]);

                if (Auth::user()?->is($user)) {
                    Auth::setUser($user->fresh());
                }

                return back()->with('status', "Your {$planLabel} free trial has been cancelled.");
            }

            if ($code !== '' && ! str_starts_with($code, 'REF-AUTO-') && $paystack->isConfigured()) {
                try {
                    $subscription = $paystack->fetchSubscription($code);
                    $token = (string) ($subscription['email_token'] ?? '');
                    if ($token !== '') {
                        $paystack->disableSubscription($code, $token);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $paidThrough = $user->paystack_subscription_next_payment_at;
            $user->forceFill([
                'paystack_subscription_status' => 'non_renewing',
                'paystack_auto_renew' => false,
            ])->save();

            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'subscription_cancelled',
                'title' => "{$planLabel} auto-renewal cancelled",
                'body' => sprintf(
                    'Your %s subscription will not renew automatically. You keep full access until %s.%s',
                    $planLabel,
                    $paidThrough ? $paidThrough->format('d/m/Y') : 'the end of your billing cycle',
                    $reason !== '' ? " Reason: {$reason}" : '',
                ),
                'action_url' => '/subscriptions',
            ]);

            if (Auth::user()?->is($user)) {
                Auth::setUser($user->fresh());
            }

            return back()->with('status', "Your {$planLabel} subscription has been cancelled. You keep access until " . ($paidThrough ? $paidThrough->format('d/m/Y') : 'the end of your billing period') . '.');
        }

        // Direct Plus
        if (! $user->hasActiveDirectPlusPlan()) {
            return back()->withErrors(['plan_type' => 'You do not have an active Direct Plus subscription to cancel.']);
        }

        $code = (string) ($user->direct_paystack_subscription_code ?? '');
        if (str_starts_with($code, 'TRIAL-')) {
            $trialId = preg_match('/^TRIAL-(\d+)(?:-U\d+)?$/', $code, $matches) ? (int) $matches[1] : 0;
            $redemption = $trialId > 0
                ? FreeTrialRedemption::query()
                    ->where('free_trial_id', $trialId)
                    ->where('user_id', $user->id)
                    ->first()
                : null;

            if ($redemption) {
                $trialService->revokeRedemption($redemption, 'revoked');
            } else {
                $lifecycle->expireDirectPlusToFree($user, 'cancelled');
            }

            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'subscription_cancelled',
                'title' => 'Direct Plus free trial ended',
                'body' => 'Your Direct Plus free trial has been cancelled. Your account is back on Direct Free.' . ($reason !== '' ? " Reason: {$reason}" : ''),
                'action_url' => '/seller-plan?mode=direct',
            ]);

            if (Auth::user()?->is($user)) {
                Auth::setUser($user->fresh());
            }

            return back()->with('status', 'Your Direct Plus free trial has been cancelled.');
        }

        if ($code !== '' && ! str_starts_with($code, 'REF-AUTO-') && $paystack->isConfigured()) {
            try {
                $subscription = $paystack->fetchSubscription($code);
                $token = (string) ($subscription['email_token'] ?? '');
                if ($token !== '') {
                    $paystack->disableSubscription($code, $token);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $paidThrough = $user->direct_paystack_subscription_next_payment_at;
        $user->forceFill([
            'direct_paystack_subscription_status' => 'non_renewing',
            'direct_paystack_auto_renew' => false,
        ])->save();

        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'subscription_cancelled',
            'title' => 'Direct Plus auto-renewal cancelled',
            'body' => sprintf(
                'Your Direct Plus subscription will not renew automatically. You keep Plus benefits until %s, then revert to Direct Free.%s',
                $paidThrough ? $paidThrough->format('d/m/Y') : 'the end of your billing cycle',
                $reason !== '' ? " Reason: {$reason}" : '',
            ),
            'action_url' => '/subscriptions',
        ]);

        if (Auth::user()?->is($user)) {
            Auth::setUser($user->fresh());
        }

        return back()->with('status', 'Your Direct Plus subscription has been cancelled. You keep Plus benefits until ' . ($paidThrough ? $paidThrough->format('d/m/Y') : 'the end of your billing period') . '.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\FreeTrial;
use App\Models\FreeTrialRedemption;
use App\Services\FreeTrialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RedeemCodeController extends Controller
{
    public function show(Request $request, FreeTrialService $trialService): Response
    {
        $user = $request->user();
        $prefillCode = strtoupper(trim((string) $request->query('code', '')));

        $activePlans = [];
        if ($user->hasActiveShopPlan()) {
            $activePlans[] = [
                'planKey' => $user->hasActiveProPlan() ? 'pro' : 'basic',
                'planLabel' => $user->hasActiveProPlan() ? 'Shop Pro' : 'Shop Basic',
                'status' => $user->paystack_subscription_status ?: 'active',
                'nextPaymentAt' => ($user->isInSubscriptionGracePeriod()
                    ? $user->subscription_grace_ends_at
                    : $user->paystack_subscription_next_payment_at)?->toIso8601String(),
            ];
        }
        if ($user->hasActiveDirectPlusPlan()) {
            $activePlans[] = [
                'planKey' => 'direct_plus',
                'planLabel' => 'Direct Plus',
                'status' => $user->direct_paystack_subscription_status ?: 'active',
                'nextPaymentAt' => ($user->isInDirectGracePeriod()
                    ? $user->direct_subscription_grace_ends_at
                    : $user->direct_paystack_subscription_next_payment_at)?->toIso8601String(),
            ];
        }

        $history = FreeTrialRedemption::query()
            ->with('trial:id,name,code,duration_value,duration_unit,plan_key')
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->take(12)
            ->get()
            ->map(fn (FreeTrialRedemption $r) => [
                'id' => (int) $r->id,
                'trialName' => $r->trial?->name ?? 'Free trial offer',
                'code' => $r->trial?->code,
                'planKey' => $r->plan_key,
                'planLabel' => FreeTrial::PLAN_LABELS[$r->plan_key] ?? $r->plan_key,
                'durationLabel' => $r->trial?->durationLabel(),
                'startedAt' => $r->started_at?->toIso8601String(),
                'endsAt' => $r->ends_at?->toIso8601String(),
                'status' => $r->status,
                'isActive' => $r->isActive(),
            ])->values();

        return Inertia::render('Subscriptions/RedeemCode', [
            'prefillCode' => $prefillCode,
            'isAdmin' => $user->isAdmin(),
            'activePlans' => $activePlans,
            'availableOffers' => $user->isAdmin() ? [] : $trialService->availableOffersForUser($user),
            'redemptions' => $history,
            'choosePromoPlan' => $request->session()->get('choose_promo_plan'),
        ]);
    }

    public function redeem(Request $request, FreeTrialService $trialService): RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return back()->withErrors([
                'code' => 'Admin accounts cannot redeem seller promo codes. Use /admin/free-trials to test or assign trials to a customer or vendor account.',
            ]);
        }

        $validated = $request->validate([
            'trial_id' => ['nullable', 'integer', 'exists:free_trials,id'],
            'code' => ['nullable', 'string', 'max:40'],
            'plan_key' => ['nullable', Rule::in(FreeTrial::PLAN_KEYS)],
        ]);

        $trial = null;
        if (filled($validated['trial_id'] ?? null)) {
            $trial = FreeTrial::find((int) $validated['trial_id']);
        } elseif (filled($validated['code'] ?? null)) {
            $normalizedCode = strtoupper(trim((string) $validated['code']));
            $trial = FreeTrial::query()->where('code', $normalizedCode)->first();
            if (! $trial) {
                return back()->withErrors(['code' => 'That promo code was not found. Double-check the spelling and try again.']);
            }
        } else {
            return back()->withErrors(['code' => 'Enter a promo code or choose an available open offer.']);
        }

        if ($trial && $trial->hasClaimDeadlinePassed()) {
            return back()->withErrors([
                'code' => 'The claim deadline for this promo offer has passed. Users who claimed before the cutoff keep access until the promo end date.',
            ]);
        }

        if (! $trial || ! $trial->isClaimableBy($user)) {
            return back()->withErrors([
                'code' => 'This promo offer is expired, already claimed by your account, maxed out, or not eligible for your account type.',
            ]);
        }

        $selectedPlanKey = $validated['plan_key'] ?? null;
        if ($selectedPlanKey !== null && ! $trial->supportsPlan($selectedPlanKey)) {
            return back()->withErrors([
                'code' => "This promo offer is only valid for {$trial->planLabel()}.",
            ]);
        }

        if ($trial->isMultiPlan() && $selectedPlanKey === null) {
            return back()->with('choose_promo_plan', [
                'trialId' => (int) $trial->id,
                'code' => $trial->code,
                'name' => $trial->name,
                'discountPercentage' => (int) ($trial->discount_percentage ?? 100),
                'isFreeTrial' => $trial->isFreeTrial(),
                'durationLabel' => $trial->durationLabel(),
                'planOptions' => $trial->planOptions(),
            ]);
        }

        $targetPlanKey = $trialService->resolvePlanKeyForClaim($trial, $selectedPlanKey);
        $targetPlanLabel = $trial->planLabelFor($targetPlanKey);
        $alreadyOnPlan = $trial->isFreeTrial() && $trialService->isAlreadyOnTrialPlan($trial, $user, $targetPlanKey);
        $redemption = $trialService->activateForUser($trial, $user, selectedPlanKey: $targetPlanKey);

        if (Auth::user()?->is($user)) {
            Auth::setUser($user->fresh());
        }

        if (! $trial->isFreeTrial()) {
            $planRoute = $targetPlanKey === 'direct_plus'
                ? route('seller-plan.show', ['mode' => 'direct'])
                : route('seller-plan.show');

            return redirect($planRoute)->with(
                'status',
                "Applied {$trial->discount_percentage}% off promo to your account! Choose {$targetPlanLabel} to use your discount on your next payment.",
            );
        }

        if ($alreadyOnPlan) {
            return back()->with(
                'status',
                "Applied {$trial->durationLabel()} free credit to your active {$targetPlanLabel} plan! Your next payment is now pushed to {$redemption->ends_at->format('d/m/Y H:i')}.",
            );
        }

        if ($targetPlanKey === 'direct_plus') {
            return redirect()->route('direct-admin.home')
                ->with('status', "Your {$targetPlanLabel} free trial is active until {$redemption->ends_at->format('d/m/Y H:i')}!");
        }

        if ($user->stores()->where('is_demo', false)->exists()) {
            return redirect()->route('seller-admin.home')
                ->with('status', "Your {$targetPlanLabel} free trial is active until {$redemption->ends_at->format('d/m/Y H:i')}!");
        }

        $request->session()->put('shop_setup_available', true);

        return redirect()->route('stores.create')
            ->with('status', "Your {$targetPlanLabel} free trial is active until {$redemption->ends_at->format('d/m/Y H:i')}! Set up your campus shop.");
    }
}

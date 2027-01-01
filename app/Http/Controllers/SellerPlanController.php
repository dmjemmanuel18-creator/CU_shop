<?php

namespace App\Http\Controllers;

use App\Models\FreeTrial;
use App\Models\Store;
use App\Models\User;
use App\Services\FreeTrialService;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SellerPlanController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['vendor', 'customer'], true) || $user->isAdmin(), 403);

        $source = $this->resolveSource($request, $user);
        $mode = $this->resolveMode($request, $source);
        $storeSlug = $this->resolveStoreSlug($request, $user, $source);

        $request->session()->put('seller_plan_source', $source);
        if ($storeSlug !== null) {
            $request->session()->put('seller_plan_store_slug', $storeSlug);
        } else {
            $request->session()->forget('seller_plan_store_slug');
        }

        $requestedSelection = trim((string) $request->query(
            'selected',
            (string) ($mode === 'direct'
                ? $request->session()->get('post_activation_direct_plan', '')
                : $request->session()->get('post_activation_plan', ''))
        ));
        $preselectedTier = match ($requestedSelection) {
            'basic', 'pro' => $requestedSelection,
            'free', 'direct_free' => 'direct_free',
            'plus', 'direct_plus' => 'direct_plus',
            default => null,
        };

        $paystack = app(PaystackService::class);
        $benefits = app(PlanBenefitService::class);

        $inGracePeriod = $user->isInSubscriptionGracePeriod();
        $hasPaidPlan = $user->hasActiveShopPlan() && ! $inGracePeriod;
        $currentTier = $user->hasActiveProPlan()
            ? 'pro'
            : ($user->hasActiveBasicPlan() ? 'basic' : 'none');

        $graceDaysRemaining = $inGracePeriod && $user->subscription_grace_ends_at
            ? max(1, (int) ceil(now()->diffInSeconds($user->subscription_grace_ends_at, false) / 86400))
            : 0;

        $directInGracePeriod = $user->isInDirectGracePeriod();
        $directPlusActive = $user->hasActiveDirectPlusPlan() && ! $directInGracePeriod;
        $directCurrentTier = $user->effectiveDirectTier();
        $directGraceDaysRemaining = $directInGracePeriod && $user->direct_subscription_grace_ends_at
            ? max(1, (int) ceil(now()->diffInSeconds($user->direct_subscription_grace_ends_at, false) / 86400))
            : 0;

        $lockedStoresCount = $user->stores()->where('is_demo', false)->whereNotNull('locked_at')->count();
        $hasArchivedProDesign = $user->stores()->where('is_demo', false)->whereNotNull('archived_pro_design')->exists();

        return Inertia::render('Auth/SellerPlan', [
            'mode' => $mode,
            'currentTier' => $currentTier,
            'planSelected' => $hasPaidPlan,
            'preselectedTier' => $preselectedTier,
            'inGracePeriod' => $inGracePeriod,
            'graceEndsAt' => $inGracePeriod ? $user->subscription_grace_ends_at?->toIso8601String() : null,
            'graceDaysRemaining' => $graceDaysRemaining,
            'previousTier' => $user->previous_seller_tier === 'paid' ? 'pro' : ($user->previous_seller_tier ?: null),
            'hasLockedShop' => $lockedStoresCount > 0,
            'hasArchivedProDesign' => $hasArchivedProDesign,
            'basicPrice' => (int) config('paystack.basic_plan_price', 2500),
            'proPrice' => (int) config('paystack.pro_plan_price', 5000),
            'basicListingLimit' => $benefits->basicListingLimit(),
            'basicCommissionPercentage' => $paystack->commissionPercentageForTier('basic'),
            'proCommissionPercentage' => $paystack->commissionPercentageForTier('paid'),
            'basicBenefits' => $benefits->summaryBulletsForTier('basic'),
            'proBenefits' => $benefits->summaryBulletsForTier('paid'),
            'basicAvailable' => $paystack->isConfigured() && filled(config('paystack.basic_plan_code')),
            'proAvailable' => $paystack->isConfigured() && filled(config('paystack.pro_plan_code')),
            'directCurrentTier' => $directCurrentTier,
            'directPlusActive' => $directPlusActive,
            'directInGracePeriod' => $directInGracePeriod,
            'directGraceEndsAt' => $directInGracePeriod ? $user->direct_subscription_grace_ends_at?->toIso8601String() : null,
            'directGraceDaysRemaining' => $directGraceDaysRemaining,
            'directFreeListingLimit' => max(1, (int) config('paystack.direct_free_product_limit', 10)),
            'directFreeCommissionPercentage' => $paystack->directCommissionPercentageForTier('free'),
            'directPlusCommissionPercentage' => $paystack->directCommissionPercentageForTier('plus'),
            'directPlusPrice' => (int) config('paystack.direct_plus_plan_price', 3000),
            'directPlusAvailable' => $paystack->isDirectPlusCheckoutAvailable(),
            'directFreeBenefits' => $benefits->summaryBulletsForDirectTier('free'),
            'directPlusBenefits' => $benefits->summaryBulletsForDirectTier('plus'),
            'availableTrials' => app(FreeTrialService::class)->availableOffersForUser($user),
            'activeTrial' => app(FreeTrialService::class)->activeRedemptionForUser($user),
            'choosePromoPlan' => $request->session()->get('choose_promo_plan'),
            'userDiscountPercent' => $user->nonReferralPromoDiscountPercent(),
            'userDiscountByPlan' => [
                'basic' => $user->nonReferralPromoDiscountPercent('basic'),
                'pro' => $user->nonReferralPromoDiscountPercent('pro'),
                'direct_plus' => $user->nonReferralPromoDiscountPercent('direct_plus'),
            ],
            'referralDiscountCredits' => $user->referralDiscountCreditsCount(),
            'source' => $source,
            'storeSlug' => $storeSlug,
        ]);
    }

    public function claimTrial(Request $request, FreeTrialService $trialService): RedirectResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['vendor', 'customer'], true) || $user->isAdmin(), 403);

        if ($user->isAdmin()) {
            return back()->withErrors([
                'trial_code' => 'Admin accounts cannot claim seller promos directly. Preview offers here or manage them in Promos & trials (/admin/free-trials).',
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
                return back()->withErrors(['trial_code' => 'That free trial code was not found.']);
            }
        } else {
            return back()->withErrors(['trial_code' => 'Enter a free trial code or select an available offer.']);
        }

        if ($trial && $trial->hasClaimDeadlinePassed()) {
            return back()->withErrors(['trial_code' => 'The claim deadline for this promo offer has passed. Users who claimed before the cutoff keep access until the promo end date.']);
        }

        if (! $trial || ! $trial->isClaimableBy($user)) {
            return back()->withErrors(['trial_code' => 'This free trial is expired, already claimed, maxed out, or not available for your account.']);
        }

        $selectedPlanKey = $validated['plan_key'] ?? null;
        if ($selectedPlanKey !== null && ! $trial->supportsPlan($selectedPlanKey)) {
            return back()->withErrors(['trial_code' => "This promo offer is only valid for {$trial->planLabel()}."]);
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

        if (! $trial->isFreeTrial()) {
            return back()->with(
                'status',
                "Applied {$trial->discount_percentage}% off promo to your account! Select {$targetPlanLabel} below to pay the discounted rate.",
            );
        }

        if ($alreadyOnPlan) {
            return redirect()->route('subscriptions.show')
                ->with('status', "Applied {$trial->durationLabel()} free credit to your active {$targetPlanLabel} plan! Your next payment is now pushed to {$redemption->ends_at->format('d/m/Y H:i')}.");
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

    public function choose(Request $request, PaystackService $paystack, FreeTrialService $trialService): RedirectResponse|Response
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['vendor', 'customer'], true) || $user->isAdmin(), 403);

        if ($user->isAdmin()) {
            return back()->withErrors([
                'tier' => 'Admin accounts cannot purchase or switch seller plans directly. Preview plans here or manage subscriptions in /admin/operations.',
            ]);
        }

        $validated = $request->validate([
            'tier' => ['required', Rule::in(['basic', 'pro', 'none', 'direct_free', 'direct_plus'])],
            'source' => ['nullable', Rule::in(['signup', 'seller-admin', 'sell'])],
            'store_slug' => ['nullable', 'string', 'max:60'],
        ]);

        if ($user->role === 'customer' && $validated['tier'] !== 'none') {
            $user->forceFill(['role' => 'vendor'])->save();
        }
        $tier = $validated['tier'];
        $source = $validated['source'] ?? $this->resolveSource($request, $user);
        $storeSlug = filled($validated['store_slug'] ?? null)
            ? (string) $validated['store_slug']
            : $this->resolveStoreSlug($request, $user, $source);

        $request->session()->put('seller_plan_source', $source);
        if ($storeSlug !== null) {
            $request->session()->put('seller_plan_store_slug', $storeSlug);
        } else {
            $request->session()->forget('seller_plan_store_slug');
        }

        if ($tier === 'direct_free') {
            $request->session()->forget([
                'shop_setup_available',
                'post_activation_open_shop',
                'post_activation_plan',
                'post_activation_sell_standalone',
                'post_activation_direct_plan',
                'seller_plan_source',
                'seller_plan_store_slug',
            ]);

            if ($user->hasActiveDirectPlusPlan() && ! $user->isInDirectGracePeriod()) {
                return redirect()->route('sell.index')
                    ->with('status', 'Your Direct Plus subscription remains active until its paid-through date.');
            }

            $lifecycle = app(SellerSubscriptionLifecycleService::class);
            $lifecycle->syncSharedDetailsFromStoresToUser($user);

            if ($user->direct_tier === 'plus') {
                $lifecycle->expireDirectPlusToFree(
                    $user,
                    $user->isInDirectGracePeriod() ? 'cancelled' : 'expired',
                );
            } else {
                $user->forceFill([
                    'direct_tier' => 'free',
                    'direct_paystack_pending_plan_reference' => null,
                ])->save();
                if (Auth::user()?->is($user)) {
                    Auth::setUser($user->fresh());
                }
            }

            $limit = max(1, (int) config('paystack.direct_free_product_limit', 10));

            return redirect()->route('sell.index')
                ->with('status', "Your Direct Free workspace is ready. List up to {$limit} individual items or upgrade to Direct Plus anytime.");
        }

        if ($tier === 'direct_plus') {
            if ($user->hasActiveDirectPlusPlan() && ! $user->isInDirectGracePeriod()) {
                $request->session()->forget(['post_activation_sell_standalone', 'post_activation_direct_plan']);

                return redirect()->route('direct-admin.home')
                    ->with('status', 'Your Direct Plus plan is already active.');
            }

            $openPromo = $trialService->bestOpenPromoForPlan($user, 'direct_plus');
            if ($openPromo && $openPromo->isFreeTrial()) {
                return $this->activateFreeTrialFromPlanChoice($request, $trialService, $openPromo, $user, 'direct_plus');
            }

            $reference = 'CS-DPLUS-' . strtoupper(Str::random(24));
            $wasInGrace = $user->isInDirectGracePeriod();
            $user->forceFill([
                'direct_paystack_pending_plan_reference' => $reference,
                ...(! $wasInGrace ? ['direct_paystack_subscription_status' => 'pending'] : []),
            ])->save();

            try {
                $useReferralCredit = ! $openPromo && $user->nonReferralPromoDiscountPercent('direct_plus') === 0 && $user->hasReferralDiscountCredits();
                $payment = $paystack->initializeSubscription(
                    $user,
                    'direct_plus',
                    $reference,
                    $source,
                    null,
                    $openPromo && ! $openPromo->isFreeTrial() ? (int) $openPromo->discount_percentage : null,
                    $openPromo && ! $openPromo->isFreeTrial() ? (int) $openPromo->id : null,
                    $useReferralCredit,
                );
            } catch (Throwable $exception) {
                $user->forceFill([
                    'direct_paystack_pending_plan_reference' => null,
                    ...(! $wasInGrace ? ['direct_paystack_subscription_status' => null] : []),
                ])->save();
                report($exception);

                return back()->withErrors([
                    'tier' => 'Direct Plus checkout could not be started. Please try again or continue with Direct Free.',
                ]);
            }

            return Inertia::location($payment['authorization_url']);
        }

        if ($tier === 'none') {
            $request->session()->forget([
                'shop_setup_available',
                'post_activation_open_shop',
                'post_activation_plan',
                'seller_plan_source',
                'seller_plan_store_slug',
            ]);

            if (! $user->hasActiveShopPlan()) {
                $user->forceFill([
                    'seller_tier' => 'none',
                    'seller_plan_selected' => false,
                    'paystack_pending_plan_reference' => null,
                ])->save();
                if (Auth::user()?->is($user)) {
                    Auth::setUser($user->fresh());
                }
            }

            return redirect()->route('explore')
                ->with('status', 'No shop plan selected. Subscribe to Basic or Pro anytime if you want to open a shop.');
        }

        if ($tier === 'basic') {
            if ($user->hasActiveProPlan()) {
                return back()->with('status', 'Your Pro subscription remains active until its paid-through date.');
            }

            if ($user->hasActiveBasicPlan() && ! $user->isInSubscriptionGracePeriod()) {
                return $this->afterPlanActivation($request, $user, 'basic', null, $source, $storeSlug);
            }

            $openPromo = $trialService->bestOpenPromoForPlan($user, 'basic');
            if ($openPromo && $openPromo->isFreeTrial()) {
                return $this->activateFreeTrialFromPlanChoice($request, $trialService, $openPromo, $user, 'basic');
            }

            $reference = 'CS-BASIC-' . strtoupper(Str::random(24));
            $wasInGrace = $user->isInSubscriptionGracePeriod();
            $user->forceFill([
                'paystack_pending_plan_reference' => $reference,
                ...(! $wasInGrace ? ['paystack_subscription_status' => 'pending'] : []),
            ])->save();

            try {
                $useReferralCredit = ! $openPromo && $user->nonReferralPromoDiscountPercent('basic') === 0 && $user->hasReferralDiscountCredits();
                $payment = $paystack->initializeSubscription(
                    $user,
                    'basic',
                    $reference,
                    $source,
                    $storeSlug,
                    $openPromo && ! $openPromo->isFreeTrial() ? (int) $openPromo->discount_percentage : null,
                    $openPromo && ! $openPromo->isFreeTrial() ? (int) $openPromo->id : null,
                    $useReferralCredit,
                );
            } catch (Throwable $exception) {
                $user->forceFill([
                    'paystack_pending_plan_reference' => null,
                    ...(! $wasInGrace ? ['paystack_subscription_status' => null] : []),
                ])->save();
                report($exception);

                return back()->withErrors([
                    'tier' => 'Basic checkout could not be started. Please try again or continue without a shop.',
                ]);
            }

            return Inertia::location($payment['authorization_url']);
        }

        if ($user->hasActiveProPlan()) {
            return $this->afterPlanActivation($request, $user, 'paid', null, $source, $storeSlug);
        }

        $openPromo = $trialService->bestOpenPromoForPlan($user, 'pro');
        if ($openPromo && $openPromo->isFreeTrial()) {
            return $this->activateFreeTrialFromPlanChoice($request, $trialService, $openPromo, $user, 'pro');
        }

        $reference = 'CS-PRO-' . strtoupper(Str::random(24));
        $hadActiveBasic = $user->hasActiveBasicPlan();
        $user->forceFill([
            'paystack_pending_plan_reference' => $reference,
            ...(! $hadActiveBasic ? ['paystack_subscription_status' => 'pending'] : []),
        ])->save();

        try {
            $useReferralCredit = ! $openPromo && $user->nonReferralPromoDiscountPercent('pro') === 0 && $user->hasReferralDiscountCredits();
            $payment = $paystack->initializeSubscription(
                $user,
                'pro',
                $reference,
                $source,
                $storeSlug,
                $openPromo && ! $openPromo->isFreeTrial() ? (int) $openPromo->discount_percentage : null,
                $openPromo && ! $openPromo->isFreeTrial() ? (int) $openPromo->id : null,
                $useReferralCredit,
            );
        } catch (Throwable $exception) {
            $user->forceFill([
                'paystack_pending_plan_reference' => null,
                ...(! $hadActiveBasic ? ['paystack_subscription_status' => null] : []),
            ])->save();
            report($exception);

            return back()->withErrors([
                'tier' => 'Pro checkout could not be started. Please try again.',
            ]);
        }

        return Inertia::location($payment['authorization_url']);
    }

    public function callback(Request $request, PaystackService $paystack): RedirectResponse
    {
        $reference = (string) $request->query('reference', $request->query('trxref', ''));
        $authenticatedSeller = $request->user();

        if ($authenticatedSeller?->role === 'vendor'
            && $reference !== ''
            && str_starts_with($reference, 'CS-DPLUS-')
            && $authenticatedSeller->hasActiveDirectPlusPlan()
            && ! $authenticatedSeller->isInDirectGracePeriod()
            && $authenticatedSeller->direct_paystack_pending_plan_reference === null
        ) {
            $request->session()->forget(['post_activation_sell_standalone', 'post_activation_direct_plan', 'seller_plan_source', 'seller_plan_store_slug']);

            return redirect()->route('direct-admin.home')
                ->with('status', 'Your Direct Plus plan is active! Welcome to your Direct Plus Seller Admin.');
        }

        if ($authenticatedSeller?->role === 'vendor' && ! str_starts_with($reference, 'CS-DPLUS-') && (
            ($reference === '' && $authenticatedSeller->hasActiveShopPlan())
            || $authenticatedSeller->hasActiveProPlan()
            || (
                $reference !== ''
                && $authenticatedSeller->hasActiveBasicPlan()
                && str_starts_with($reference, 'CS-BASIC-')
                && $authenticatedSeller->paystack_pending_plan_reference === null
            )
        )) {
            $transaction = null;
            if ($reference !== '') {
                try {
                    $transaction = $paystack->verify($reference);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $activeTier = $authenticatedSeller->hasActiveProPlan() ? 'paid' : 'basic';

            return $this->afterPlanActivation($request, $authenticatedSeller, $activeTier, $transaction);
        }

        if ($reference === '') {
            return redirect()->route('seller-plan.show')
                ->withErrors(['tier' => 'We could not match this payment to a pending seller subscription.']);
        }

        try {
            $transaction = $paystack->verify($reference);
            $matchedPendingUser = User::where('paystack_pending_plan_reference', $reference)
                ->orWhere('direct_paystack_pending_plan_reference', $reference)
                ->first();
            $user = $matchedPendingUser
                ?? $this->findVerifiedTransactionUser($transaction)
                ?? ($authenticatedSeller?->role === 'vendor' ? $authenticatedSeller : null);
            if (! $user) {
                return redirect()->route('seller-plan.show')
                    ->withErrors(['tier' => 'We could not match this payment to a seller account.']);
            }

            $tier = $this->resolvePlanFromTransaction($transaction, $reference);

            if (! $this->validSubscriptionTransaction($transaction, $user, $reference, $tier)) {
                if ($tier === 'direct_plus') {
                    if ($user->direct_paystack_pending_plan_reference === $reference) {
                        $this->failPendingDirectPlan($user);
                    }

                    return redirect()->route('seller-plan.show', ['mode' => 'direct'])
                        ->withErrors(['tier' => 'The Direct Plus subscription payment could not be verified. Your account remains on Direct Free.']);
                }

                if ($user->paystack_pending_plan_reference === $reference) {
                    $this->failPendingPlan($user);
                }

                $planLabel = $tier === 'paid' ? 'Pro' : 'Basic';

                return redirect()->route('seller-plan.show')
                    ->withErrors(['tier' => "The {$planLabel} subscription payment could not be verified. No shop plan access was granted."]);
            }

            $this->activateVerifiedTransaction($transaction, $user, $tier);
            $this->recordTransactionPromoRedemption($transaction, $user, $tier);

            if (! Auth::check() && $matchedPendingUser?->is($user)) {
                Auth::login($user);
                $request->session()->regenerate();
            } elseif (Auth::user()?->is($user)) {
                Auth::setUser($user->fresh());
            }

            if ($tier === 'direct_plus') {
                $request->session()->forget([
                    'post_activation_sell_standalone',
                    'post_activation_direct_plan',
                    'seller_plan_source',
                    'seller_plan_store_slug',
                ]);

                return redirect()->route('direct-admin.home')
                    ->with('status', 'Your Direct Plus plan is active! Welcome to your Direct Plus Seller Admin.');
            }

            return $this->afterPlanActivation($request, $user, $tier, $transaction);
        } catch (Throwable $exception) {
            report($exception);
            $refreshedSeller = $authenticatedSeller?->fresh();
            if ($refreshedSeller instanceof User && $refreshedSeller->role === 'vendor') {
                if (str_starts_with($reference, 'CS-DPLUS-') && $refreshedSeller->hasActiveDirectPlusPlan() && ! $refreshedSeller->isInDirectGracePeriod()) {
                    return redirect()->route('direct-admin.home')
                        ->with('status', 'Your Direct Plus plan is active! Welcome to your Direct Plus Seller Admin.');
                }
                if (! str_starts_with($reference, 'CS-DPLUS-') && $refreshedSeller->hasActiveShopPlan()) {
                    $activeTier = $refreshedSeller->hasActiveProPlan() ? 'paid' : 'basic';

                    return $this->afterPlanActivation($request, $refreshedSeller, $activeTier);
                }
            }

            return redirect()->route('seller-plan.show', str_starts_with($reference, 'CS-DPLUS-') ? ['mode' => 'direct'] : [])
                ->withErrors(['tier' => 'We could not verify the subscription payment yet. Please refresh or contact support before retrying.']);
        }
    }

    public function handleWebhook(string $event, array $data, PaystackService $paystack): void
    {
        if ($event === 'charge.success') {
            $reference = (string) ($data['reference'] ?? '');
            if ($reference !== '') {
                $user = User::where('paystack_pending_plan_reference', $reference)
                    ->orWhere('direct_paystack_pending_plan_reference', $reference)
                    ->first();
                if ($user) {
                    $transaction = $paystack->verify($reference);
                    $tier = $this->resolvePlanFromTransaction($transaction, $reference);
                    if ($this->validSubscriptionTransaction($transaction, $user, $reference, $tier)) {
                        $this->activateVerifiedTransaction($transaction, $user, $tier);
                        $this->recordTransactionPromoRedemption($transaction, $user, $tier);
                    }

                    return;
                }
            }
        }

        if (! in_array($event, [
            'charge.success',
            'subscription.create',
            'subscription.not_renew',
            'subscription.disable',
            'invoice.payment_failed',
            'invoice.payment_success',
        ], true)) {
            return;
        }

        $matchedTier = $this->webhookMatchedTier($data);
        if ($matchedTier === null) {
            return;
        }

        $user = $this->findSubscriptionUser($data, $matchedTier);
        if (! $user) {
            return;
        }

        $subscriptionCode = $this->subscriptionCode($data);
        $nextPaymentAt = $this->dateValue($data['next_payment_date'] ?? $data['subscription']['next_payment_date'] ?? null);

        if ($matchedTier === 'direct_plus') {
            if ($event === 'subscription.create' || $event === 'invoice.payment_success' || $event === 'charge.success') {
                app(SellerSubscriptionLifecycleService::class)->activateDirectPlusPlan(
                    $user,
                    $subscriptionCode !== '' ? $subscriptionCode : null,
                    $nextPaymentAt ?? now()->addMonth(),
                );

                return;
            }

            if ($event === 'subscription.not_renew') {
                $user->direct_paystack_subscription_status = 'non_renewing';
                if ($nextPaymentAt) {
                    $user->direct_paystack_subscription_next_payment_at = $nextPaymentAt;
                }
                $user->save();

                return;
            }

            if ($event === 'subscription.disable' || $event === 'invoice.payment_failed') {
                if ($subscriptionCode !== '' && filled($user->direct_paystack_subscription_code) && ! hash_equals((string) $user->direct_paystack_subscription_code, $subscriptionCode)) {
                    return;
                }

                if (! $user->isInDirectGracePeriod() && $user->direct_tier === 'plus') {
                    app(SellerSubscriptionLifecycleService::class)->enterDirectGracePeriod($user);
                }
            }

            return;
        }

        if ($event === 'subscription.create' || $event === 'invoice.payment_success' || $event === 'charge.success') {
            app(SellerSubscriptionLifecycleService::class)->activatePlan(
                $user,
                $matchedTier,
                $subscriptionCode !== '' ? $subscriptionCode : null,
                $nextPaymentAt ?? now()->addMonth(),
            );

            return;
        }

        if ($event === 'subscription.not_renew') {
            $user->paystack_subscription_status = 'non_renewing';
            if ($nextPaymentAt) {
                $user->paystack_subscription_next_payment_at = $nextPaymentAt;
            }
            $user->save();

            return;
        }

        if ($event === 'subscription.disable' || $event === 'invoice.payment_failed') {
            if ($subscriptionCode !== '' && filled($user->paystack_subscription_code) && ! hash_equals((string) $user->paystack_subscription_code, $subscriptionCode)) {
                return;
            }

            if (! $user->isInSubscriptionGracePeriod() && in_array($user->seller_tier, ['basic', 'paid'], true)) {
                app(SellerSubscriptionLifecycleService::class)->enterGracePeriod($user);
            }
        }
    }

    public function expireSubscriptions(): int
    {
        $summary = app(SellerSubscriptionLifecycleService::class)->processExpirations();

        return $summary['grace_started']
            + $summary['shops_locked']
            + $summary['direct_grace_started']
            + $summary['direct_reverted'];
    }

    private function resolvePlanFromTransaction(array $transaction, string $reference): string
    {
        $metadataPlan = data_get($transaction, 'metadata.seller_plan');
        if ($metadataPlan === 'direct_plus') {
            return 'direct_plus';
        }
        if ($metadataPlan === 'basic') {
            return 'basic';
        }
        if (in_array($metadataPlan, ['pro', 'paid'], true)) {
            return 'paid';
        }

        $transactionPlanCode = data_get($transaction, 'plan_object.plan_code', data_get($transaction, 'plan'));
        if (is_string($transactionPlanCode) && $transactionPlanCode !== '') {
            $directPlusPlanCode = (string) config('paystack.direct_plus_plan_code');
            $basicPlanCode = (string) config('paystack.basic_plan_code');
            $proPlanCode = (string) config('paystack.pro_plan_code');
            if ($directPlusPlanCode !== '' && hash_equals($directPlusPlanCode, $transactionPlanCode)) {
                return 'direct_plus';
            }
            if ($basicPlanCode !== '' && hash_equals($basicPlanCode, $transactionPlanCode)) {
                return 'basic';
            }
            if ($proPlanCode !== '' && hash_equals($proPlanCode, $transactionPlanCode)) {
                return 'paid';
            }
        }

        if (str_starts_with($reference, 'CS-DPLUS-')) {
            return 'direct_plus';
        }
        if (str_starts_with($reference, 'CS-BASIC-')) {
            return 'basic';
        }

        return 'paid';
    }

    private function validSubscriptionTransaction(array $transaction, User $user, string $reference, string $tier): bool
    {
        $baseAmount = match ($tier) {
            'direct_plus' => (int) config('paystack.direct_plus_plan_price', 3000) * 100,
            'basic' => (int) config('paystack.basic_plan_price', 2500) * 100,
            default => (int) config('paystack.pro_plan_price', 5000) * 100,
        };
        $planKey = $tier === 'paid' ? 'pro' : $tier;
        $userPromoDiscount = $user->nonReferralPromoDiscountPercent($planKey);
        $referralCreditDiscount = ($user->hasReferralDiscountCredits() && (bool) data_get($transaction, 'metadata.referral_credit_used', false))
            ? 50
            : 0;
        $verifiedPromoDiscount = 0;
        $promoTrialId = data_get($transaction, 'metadata.promo_trial_id');
        if (is_numeric($promoTrialId)) {
            $promoTrial = FreeTrial::find((int) $promoTrialId);
            if (
                $promoTrial
                && $promoTrial->target_type === 'campaign'
                && blank($promoTrial->code)
                && ! $promoTrial->isFreeTrial()
                && $promoTrial->supportsPlan($planKey)
            ) {
                $verifiedPromoDiscount = max(0, min(99, (int) $promoTrial->discount_percentage));
            }
        }
        $discountPercent = max($userPromoDiscount, $verifiedPromoDiscount, $referralCreditDiscount);
        $expectedAmount = $discountPercent > 0
            ? max(10000, (int) round($baseAmount * (100 - $discountPercent) / 100))
            : $baseAmount;
        $configuredPlanCode = match ($tier) {
            'direct_plus' => (string) config('paystack.direct_plus_plan_code'),
            'basic' => (string) config('paystack.basic_plan_code'),
            default => (string) config('paystack.pro_plan_code'),
        };

        $transactionAmount = (int) ($transaction['amount'] ?? 0);
        $transactionFee = max(0, (int) ($transaction['fees'] ?? 0));
        $transactionPlanCode = data_get($transaction, 'plan_object.plan_code', data_get($transaction, 'plan'));
        $planMatches = $configuredPlanCode !== ''
            && is_string($transactionPlanCode)
            && $transactionPlanCode !== ''
            && hash_equals($configuredPlanCode, $transactionPlanCode);
        $amountMatches = $transactionAmount === $expectedAmount
            || ($transactionFee > 0 && $transactionAmount === $expectedAmount + $transactionFee)
            || ($planMatches && $transactionAmount > 0);
        $email = data_get($transaction, 'customer.email', data_get($transaction, 'email'));

        return ($transaction['status'] ?? null) === 'success'
            && ($transaction['reference'] ?? null) === $reference
            && strtoupper((string) ($transaction['currency'] ?? '')) === 'NGN'
            && $amountMatches
            && is_string($email)
            && mb_strtolower($email) === mb_strtolower($user->email);
    }

    private function webhookMatchedTier(array $data): ?string
    {
        $planCode = data_get($data, 'plan.plan_code', data_get($data, 'plan_code'));
        if (is_string($planCode) && $planCode !== '') {
            $directPlusPlanCode = (string) config('paystack.direct_plus_plan_code');
            $proPlanCode = (string) config('paystack.pro_plan_code');
            $basicPlanCode = (string) config('paystack.basic_plan_code');
            if ($directPlusPlanCode !== '' && hash_equals($directPlusPlanCode, $planCode)) {
                return 'direct_plus';
            }
            if ($proPlanCode !== '' && hash_equals($proPlanCode, $planCode)) {
                return 'paid';
            }
            if ($basicPlanCode !== '' && hash_equals($basicPlanCode, $planCode)) {
                return 'basic';
            }
        }

        $subscriptionCode = $this->subscriptionCode($data);
        if ($subscriptionCode !== '') {
            if (User::where('direct_paystack_subscription_code', $subscriptionCode)->exists()) {
                return 'direct_plus';
            }
            $user = User::where('paystack_subscription_code', $subscriptionCode)->first();
            if ($user) {
                return $user->seller_tier === 'paid' ? 'paid' : 'basic';
            }
        }

        return null;
    }

    private function findSubscriptionUser(array $data, ?string $matchedTier = null): ?User
    {
        $code = $this->subscriptionCode($data);
        if ($code !== '') {
            if ($matchedTier === 'direct_plus') {
                $byDirectSub = User::where('direct_paystack_subscription_code', $code)->first();
                if ($byDirectSub) {
                    return $byDirectSub;
                }
            }
            $bySubscription = User::where('paystack_subscription_code', $code)->first();
            if ($bySubscription) {
                return $bySubscription;
            }
        }

        $email = data_get($data, 'customer.email', data_get($data, 'email'));
        if (! is_string($email) || $email === '') {
            return null;
        }

        if ($matchedTier === 'direct_plus') {
            return User::where('role', 'vendor')
                ->where('email', $email)
                ->where(function ($query): void {
                    $query->whereNotNull('direct_paystack_pending_plan_reference')
                        ->orWhere('direct_tier', 'plus');
                })
                ->first();
        }

        return User::where('role', 'vendor')
            ->where('email', $email)
            ->where(function ($query): void {
                $query->whereNotNull('paystack_pending_plan_reference')
                    ->orWhereIn('seller_tier', ['basic', 'paid']);
            })
            ->first();
    }

    private function findVerifiedTransactionUser(array $transaction): ?User
    {
        $userId = data_get($transaction, 'metadata.seller_user_id');
        if (is_numeric($userId)) {
            $user = User::query()->whereKey((int) $userId)->where('role', 'vendor')->first();
            if ($user) {
                return $user;
            }
        }

        $email = data_get($transaction, 'customer.email', data_get($transaction, 'email'));
        if (! is_string($email) || $email === '') {
            return null;
        }

        return User::query()->where('role', 'vendor')->where('email', $email)->first();
    }

    private function afterPlanActivation(
        Request $request,
        User $user,
        string $tier,
        ?array $transaction = null,
        ?string $explicitSource = null,
        ?string $explicitStoreSlug = null,
    ): RedirectResponse {
        $metadataSource = data_get($transaction, 'metadata.source');
        $sessionSource = $request->session()->pull('seller_plan_source');
        $source = $explicitSource
            ?? (is_string($metadataSource) && in_array($metadataSource, ['signup', 'seller-admin'], true) ? $metadataSource : null)
            ?? (is_string($sessionSource) && in_array($sessionSource, ['signup', 'seller-admin'], true) ? $sessionSource : null);

        $metadataStoreSlug = data_get($transaction, 'metadata.store_slug');
        $sessionStoreSlug = $request->session()->pull('seller_plan_store_slug');
        $storeSlug = $explicitStoreSlug
            ?? (is_string($metadataStoreSlug) && $metadataStoreSlug !== '' ? $metadataStoreSlug : null)
            ?? (is_string($sessionStoreSlug) && $sessionStoreSlug !== '' ? $sessionStoreSlug : null);

        $request->session()->forget(['post_activation_open_shop', 'post_activation_plan']);

        $planLabel = $tier === 'paid' ? 'Pro' : 'Basic';

        if ($source === 'signup') {
            $request->session()->put('shop_setup_available', true);

            return redirect()->route('stores.create')
                ->with('status', "Your {$planLabel} plan is active. Set up your campus shop.");
        }

        $store = $this->findTargetStore($user, $storeSlug);
        if ($store) {
            return redirect()->route('seller-admin.home', ['store' => $store->slug])
                ->with('status', $tier === 'paid'
                    ? 'Your Pro plan is active. All Pro seller benefits are now unlocked.'
                    : 'Your Basic plan is active. Your shop access is ready.');
        }

        $request->session()->put('shop_setup_available', true);

        return redirect()->route('stores.create')
            ->with('status', "Your {$planLabel} plan is active. Set up your campus shop.");
    }

    private function resolveSource(Request $request, User $user): string
    {
        $from = (string) $request->query('from', '');
        if (in_array($from, ['signup', 'seller-admin', 'sell'], true)) {
            return $from;
        }

        $sessionSource = $request->session()->get('seller_plan_source');
        if (is_string($sessionSource) && in_array($sessionSource, ['signup', 'seller-admin', 'sell'], true)) {
            return $sessionSource;
        }

        return $user->stores()->exists() ? 'seller-admin' : 'signup';
    }

    private function resolveMode(Request $request, string $source): string
    {
        $mode = trim((string) $request->query('mode', ''));
        if (in_array($mode, ['shop', 'direct'], true)) {
            return $mode;
        }

        return $source === 'sell' ? 'direct' : 'shop';
    }

    private function resolveStoreSlug(Request $request, User $user, string $source): ?string
    {
        if ($source !== 'seller-admin') {
            return null;
        }

        $requestedSlug = trim((string) $request->query('store', ''));
        if ($requestedSlug !== '' && $user->stores()->where('slug', $requestedSlug)->exists()) {
            return $requestedSlug;
        }

        $sessionSlug = $request->session()->get('seller_plan_store_slug');
        if (is_string($sessionSlug) && $sessionSlug !== '' && $user->stores()->where('slug', $sessionSlug)->exists()) {
            return $sessionSlug;
        }

        return $this->findTargetStore($user)?->slug;
    }

    private function findTargetStore(User $user, ?string $storeSlug = null): ?Store
    {
        if ($storeSlug !== null && $storeSlug !== '') {
            $matched = $user->stores()->where('slug', $storeSlug)->first();
            if ($matched) {
                return $matched;
            }
        }

        return $user->stores()
            ->where('status', 'active')
            ->where('is_active', true)
            ->latest()
            ->first()
            ?? $user->stores()->latest()->first();
    }

    private function subscriptionCode(array $data): string
    {
        $code = data_get($data, 'subscription_code', data_get($data, 'subscription.subscription_code', data_get($data, 'subscription.code', '')));

        return is_string($code) ? $code : '';
    }

    private function dateValue(mixed $value): ?Carbon
    {
        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }

    private function activatePlan(User $user, string $tier, mixed $subscriptionCode, mixed $nextPaymentDate): void
    {
        app(SellerSubscriptionLifecycleService::class)->activatePlan(
            $user,
            $tier,
            is_string($subscriptionCode) && $subscriptionCode !== '' ? $subscriptionCode : null,
            $this->dateValue($nextPaymentDate) ?? now()->addMonth(),
        );
    }

    private function failPendingPlan(User $user): void
    {
        $user->paystack_pending_plan_reference = null;
        if ($user->isInSubscriptionGracePeriod()) {
            $user->paystack_subscription_status = 'grace_period';
        } elseif (! $user->hasActiveShopPlan()) {
            $user->paystack_subscription_status = 'failed';
            $user->seller_tier = 'none';
            $user->seller_plan_selected = false;
        }
        $user->save();
    }

    private function failPendingDirectPlan(User $user): void
    {
        $user->direct_paystack_pending_plan_reference = null;
        if ($user->isInDirectGracePeriod()) {
            $user->direct_paystack_subscription_status = 'grace_period';
        } elseif (! $user->hasActiveDirectPlusPlan()) {
            $user->direct_paystack_subscription_status = 'failed';
            $user->direct_tier = 'free';
        }
        $user->save();
    }

    private function activateFreeTrialFromPlanChoice(
        Request $request,
        FreeTrialService $trialService,
        FreeTrial $trial,
        User $user,
        string $planKey,
    ): RedirectResponse {
        $targetPlanLabel = $trial->planLabelFor($planKey);
        $alreadyOnPlan = $trialService->isAlreadyOnTrialPlan($trial, $user, $planKey);
        $redemption = $trialService->activateForUser($trial, $user, selectedPlanKey: $planKey);

        if ($alreadyOnPlan) {
            return redirect()->route('subscriptions.show')
                ->with('status', "Applied {$trial->durationLabel()} free credit to your active {$targetPlanLabel} plan! Your next payment is now pushed to {$redemption->ends_at->format('d/m/Y H:i')}.");
        }

        if ($planKey === 'direct_plus') {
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

    private function activateVerifiedTransaction(array $transaction, User $user, string $tier): void
    {
        $subscription = is_array($transaction['subscription'] ?? null) ? $transaction['subscription'] : [];
        $subCode = is_string($subscription['subscription_code'] ?? $subscription['code'] ?? null)
            ? (string) ($subscription['subscription_code'] ?? $subscription['code'])
            : null;
        $nextPayment = $this->dateValue($subscription['next_payment_date'] ?? null) ?? now()->addMonth();

        $auth = is_array($transaction['authorization'] ?? null) ? $transaction['authorization'] : [];
        $authCode = ((bool) ($auth['reusable'] ?? false) && is_string($auth['authorization_code'] ?? null) && trim($auth['authorization_code']) !== '')
            ? trim($auth['authorization_code'])
            : null;

        $consumeReferralCredit = (bool) data_get($transaction, 'metadata.referral_credit_used', false)
            && $user->hasReferralDiscountCredits();
        $consumePromoDiscount = (bool) data_get($transaction, 'metadata.promo_code_discount_used', false);
        $autoRenew = $subCode !== null || $authCode !== null;

        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        if ($tier === 'direct_plus') {
            $lifecycle->activateDirectPlusPlan(
                $user,
                $subCode ?: ($authCode ? 'REF-AUTO-' . $user->id . '-' . now()->timestamp : null),
                $nextPayment,
                consumeReferralCredit: $consumeReferralCredit,
                consumePromoDiscount: $consumePromoDiscount,
                authorizationCode: $authCode,
                autoRenew: $autoRenew,
            );
        } else {
            $lifecycle->activatePlan(
                $user,
                $tier,
                $subCode ?: ($authCode ? 'REF-AUTO-' . $user->id . '-' . now()->timestamp : null),
                $nextPayment,
                consumeReferralCredit: $consumeReferralCredit,
                consumePromoDiscount: $consumePromoDiscount,
                authorizationCode: $authCode,
                autoRenew: $autoRenew,
            );
        }

        $freshUser = $user->fresh() ?? $user;

        // If the user paid full price with a recurring Paystack subscription AND still has queued referral credits,
        // or if they paid a discounted cycle with more credits remaining, ensure auto-renewal uses remaining credits.
        if ($freshUser->hasReferralDiscountCredits()) {
            app(ReferralService::class)->prepareAutoRenewalForReferralCredit($freshUser);
        } elseif ($consumeReferralCredit && $authCode !== null && $subCode === null) {
            // Final referral credit used on manual checkout: re-enable standard Paystack recurring for next month.
            try {
                $paystack = app(PaystackService::class);
                if ($paystack->isConfigured()) {
                    $planKey = $tier === 'paid' ? 'pro' : $tier;
                    $created = $paystack->createSubscription($freshUser, $planKey, $authCode, $nextPayment);
                    $createdCode = is_string($created['subscription_code'] ?? null) ? $created['subscription_code'] : null;
                    if ($createdCode) {
                        $freshUser->forceFill(
                            $tier === 'direct_plus'
                                ? ['direct_paystack_subscription_code' => $createdCode, 'direct_paystack_auto_renew' => true]
                                : ['paystack_subscription_code' => $createdCode, 'paystack_auto_renew' => true]
                        )->save();
                    }
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function recordTransactionPromoRedemption(array $transaction, User $user, string $tier): void
    {
        $promoTrialId = data_get($transaction, 'metadata.promo_trial_id');
        if (! is_numeric($promoTrialId)) {
            return;
        }

        $trial = FreeTrial::find((int) $promoTrialId);
        $planKey = $tier === 'paid' ? 'pro' : $tier;
        if (! $trial || $trial->isFreeTrial() || ! $trial->supportsPlan($planKey)) {
            return;
        }

        app(FreeTrialService::class)->recordPaidPromoRedemption($trial, $user, $planKey);
    }

    private function deactivateSubscription(User $user, string $status): void
    {
        app(SellerSubscriptionLifecycleService::class)->lockSellerShops($user, $status);
    }
}

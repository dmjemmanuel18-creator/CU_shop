<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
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
        abort_unless($user->role === 'vendor', 403);

        $source = $this->resolveSource($request, $user);
        $storeSlug = $this->resolveStoreSlug($request, $user, $source);

        $request->session()->put('seller_plan_source', $source);
        if ($storeSlug !== null) {
            $request->session()->put('seller_plan_store_slug', $storeSlug);
        } else {
            $request->session()->forget('seller_plan_store_slug');
        }

        $requestedSelection = trim((string) $request->query('selected', (string) $request->session()->get('post_activation_plan', '')));
        $preselectedTier = in_array($requestedSelection, ['basic', 'pro'], true) ? $requestedSelection : null;

        $paystack = app(PaystackService::class);
        $benefits = app(PlanBenefitService::class);

        $currentTier = $user->hasActiveProPlan()
            ? 'pro'
            : ($user->hasActiveBasicPlan() ? 'basic' : 'none');

        return Inertia::render('Auth/SellerPlan', [
            'currentTier' => $currentTier,
            'planSelected' => $user->hasActiveShopPlan(),
            'preselectedTier' => $preselectedTier,
            'basicPrice' => (int) config('paystack.basic_plan_price', 3500),
            'proPrice' => (int) config('paystack.pro_plan_price', 5000),
            'basicListingLimit' => $benefits->basicListingLimit(),
            'basicCommissionPercentage' => $paystack->commissionPercentageForTier('basic'),
            'proCommissionPercentage' => $paystack->commissionPercentageForTier('paid'),
            'basicBenefits' => $benefits->summaryBulletsForTier('basic'),
            'proBenefits' => $benefits->summaryBulletsForTier('paid'),
            'basicAvailable' => $paystack->isConfigured() && filled(config('paystack.basic_plan_code')),
            'proAvailable' => $paystack->isConfigured() && filled(config('paystack.pro_plan_code')),
            'source' => $source,
            'storeSlug' => $storeSlug,
        ]);
    }

    public function choose(Request $request, PaystackService $paystack): RedirectResponse|Response
    {
        $user = $request->user();
        abort_unless($user->role === 'vendor', 403);

        $validated = $request->validate([
            'tier' => ['required', Rule::in(['basic', 'pro', 'none'])],
            'source' => ['nullable', Rule::in(['signup', 'seller-admin'])],
            'store_slug' => ['nullable', 'string', 'max:60'],
        ]);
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

            if ($user->hasActiveBasicPlan()) {
                return $this->afterPlanActivation($request, $user, 'basic', null, $source, $storeSlug);
            }

            $reference = 'CS-BASIC-' . strtoupper(Str::random(24));
            $user->forceFill([
                'paystack_pending_plan_reference' => $reference,
                'paystack_subscription_status' => 'pending',
            ])->save();

            try {
                $payment = $paystack->initializeSubscription($user, 'basic', $reference, $source, $storeSlug);
            } catch (Throwable $exception) {
                $user->forceFill([
                    'paystack_pending_plan_reference' => null,
                    'paystack_subscription_status' => null,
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

        $reference = 'CS-PRO-' . strtoupper(Str::random(24));
        $hadActiveBasic = $user->hasActiveBasicPlan();
        $user->forceFill([
            'paystack_pending_plan_reference' => $reference,
            ...(! $hadActiveBasic ? ['paystack_subscription_status' => 'pending'] : []),
        ])->save();

        try {
            $payment = $paystack->initializeSubscription($user, 'pro', $reference, $source, $storeSlug);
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

        if ($authenticatedSeller?->role === 'vendor' && (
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
            $matchedPendingUser = User::where('paystack_pending_plan_reference', $reference)->first();
            $user = $matchedPendingUser
                ?? $this->findVerifiedTransactionUser($transaction)
                ?? ($authenticatedSeller?->role === 'vendor' ? $authenticatedSeller : null);
            if (! $user) {
                return redirect()->route('seller-plan.show')
                    ->withErrors(['tier' => 'We could not match this payment to a seller account.']);
            }

            $tier = $this->resolvePlanFromTransaction($transaction, $reference);

            if (! $this->validSubscriptionTransaction($transaction, $user, $reference, $tier)) {
                if ($user->paystack_pending_plan_reference === $reference) {
                    $this->failPendingPlan($user);
                }

                $planLabel = $tier === 'paid' ? 'Pro' : 'Basic';

                return redirect()->route('seller-plan.show')
                    ->withErrors(['tier' => "The {$planLabel} subscription payment could not be verified. No shop plan access was granted."]);
            }

            $subscription = is_array($transaction['subscription'] ?? null) ? $transaction['subscription'] : [];
            $this->activatePlan(
                $user,
                $tier,
                $subscription['subscription_code'] ?? $subscription['code'] ?? null,
                $subscription['next_payment_date'] ?? null,
            );

            if (! Auth::check() && $matchedPendingUser?->is($user)) {
                Auth::login($user);
                $request->session()->regenerate();
            } elseif (Auth::user()?->is($user)) {
                Auth::setUser($user->fresh());
            }

            return $this->afterPlanActivation($request, $user, $tier, $transaction);
        } catch (Throwable $exception) {
            report($exception);
            $refreshedSeller = $authenticatedSeller?->fresh();
            if ($refreshedSeller instanceof User && $refreshedSeller->role === 'vendor' && $refreshedSeller->hasActiveShopPlan()) {
                $activeTier = $refreshedSeller->hasActiveProPlan() ? 'paid' : 'basic';

                return $this->afterPlanActivation($request, $refreshedSeller, $activeTier);
            }

            return redirect()->route('seller-plan.show')
                ->withErrors(['tier' => 'We could not verify the subscription payment yet. Please refresh or contact support before retrying.']);
        }
    }

    public function handleWebhook(string $event, array $data, PaystackService $paystack): void
    {
        if ($event === 'charge.success') {
            $reference = (string) ($data['reference'] ?? '');
            $user = User::where('paystack_pending_plan_reference', $reference)->first();
            if ($user && $reference !== '') {
                $transaction = $paystack->verify($reference);
                $tier = $this->resolvePlanFromTransaction($transaction, $reference);
                if ($this->validSubscriptionTransaction($transaction, $user, $reference, $tier)) {
                    $subscription = is_array($transaction['subscription'] ?? null) ? $transaction['subscription'] : [];
                    $this->activatePlan(
                        $user,
                        $tier,
                        $subscription['subscription_code'] ?? $subscription['code'] ?? null,
                        $subscription['next_payment_date'] ?? null,
                    );
                }

                return;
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

        $user = $this->findSubscriptionUser($data);
        if (! $user) {
            return;
        }

        $subscriptionCode = $this->subscriptionCode($data);
        $nextPaymentAt = $this->dateValue($data['next_payment_date'] ?? $data['subscription']['next_payment_date'] ?? null);

        if ($event === 'subscription.create' || $event === 'invoice.payment_success' || $event === 'charge.success') {
            if ($event === 'subscription.create' && filled($subscriptionCode)) {
                $user->paystack_subscription_code = $subscriptionCode;
            }
            $user->paystack_subscription_next_payment_at = $nextPaymentAt ?? now()->addMonth();
            $user->paystack_subscription_status = 'active';
            $user->paystack_pending_plan_reference = null;
            $this->applyTier($user, $matchedTier);
            $user->seller_plan_selected = true;
            $user->save();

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

            $this->deactivateSubscription($user, $event === 'invoice.payment_failed' ? 'past_due' : 'disabled');
        }
    }

    public function expireSubscriptions(): int
    {
        $count = 0;
        User::query()
            ->whereIn('seller_tier', ['basic', 'paid'])
            ->whereIn('paystack_subscription_status', ['active', 'non_renewing'])
            ->whereNotNull('paystack_subscription_next_payment_at')
            ->where('paystack_subscription_next_payment_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$count): void {
                foreach ($users as $user) {
                    $this->deactivateSubscription($user, 'expired');
                    $count++;
                }
            });

        return $count;
    }

    private function resolvePlanFromTransaction(array $transaction, string $reference): string
    {
        $metadataPlan = data_get($transaction, 'metadata.seller_plan');
        if ($metadataPlan === 'basic') {
            return 'basic';
        }
        if (in_array($metadataPlan, ['pro', 'paid'], true)) {
            return 'paid';
        }

        $transactionPlanCode = data_get($transaction, 'plan_object.plan_code', data_get($transaction, 'plan'));
        if (is_string($transactionPlanCode) && $transactionPlanCode !== '') {
            $basicPlanCode = (string) config('paystack.basic_plan_code');
            $proPlanCode = (string) config('paystack.pro_plan_code');
            if ($basicPlanCode !== '' && hash_equals($basicPlanCode, $transactionPlanCode)) {
                return 'basic';
            }
            if ($proPlanCode !== '' && hash_equals($proPlanCode, $transactionPlanCode)) {
                return 'paid';
            }
        }

        if (str_starts_with($reference, 'CS-BASIC-')) {
            return 'basic';
        }

        return 'paid';
    }

    private function validSubscriptionTransaction(array $transaction, User $user, string $reference, string $tier): bool
    {
        $expectedAmount = $tier === 'basic'
            ? (int) config('paystack.basic_plan_price', 3500) * 100
            : (int) config('paystack.pro_plan_price', 5000) * 100;
        $configuredPlanCode = $tier === 'basic'
            ? (string) config('paystack.basic_plan_code')
            : (string) config('paystack.pro_plan_code');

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
            $proPlanCode = (string) config('paystack.pro_plan_code');
            $basicPlanCode = (string) config('paystack.basic_plan_code');
            if ($proPlanCode !== '' && hash_equals($proPlanCode, $planCode)) {
                return 'paid';
            }
            if ($basicPlanCode !== '' && hash_equals($basicPlanCode, $planCode)) {
                return 'basic';
            }
        }

        $subscriptionCode = $this->subscriptionCode($data);
        if ($subscriptionCode !== '') {
            $user = User::where('paystack_subscription_code', $subscriptionCode)->first();
            if ($user) {
                return $user->seller_tier === 'paid' ? 'paid' : 'basic';
            }
        }

        return null;
    }

    private function findSubscriptionUser(array $data): ?User
    {
        $code = $this->subscriptionCode($data);
        if ($code !== '') {
            $bySubscription = User::where('paystack_subscription_code', $code)->first();
            if ($bySubscription) {
                return $bySubscription;
            }
        }

        $email = data_get($data, 'customer.email', data_get($data, 'email'));
        if (! is_string($email) || $email === '') {
            return null;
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
        if (in_array($from, ['signup', 'seller-admin'], true)) {
            return $from;
        }

        $sessionSource = $request->session()->get('seller_plan_source');
        if (is_string($sessionSource) && in_array($sessionSource, ['signup', 'seller-admin'], true)) {
            return $sessionSource;
        }

        return $user->stores()->exists() ? 'seller-admin' : 'signup';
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
        if (is_string($subscriptionCode) && $subscriptionCode !== '') {
            $user->paystack_subscription_code = $subscriptionCode;
        }
        $user->paystack_subscription_status = 'active';
        $user->paystack_subscription_next_payment_at = $this->dateValue($nextPaymentDate) ?? now()->addMonth();
        $user->paystack_pending_plan_reference = null;
        $user->seller_plan_selected = true;
        $this->applyTier($user, $tier);
        $user->save();

        if (Auth::user()?->is($user)) {
            Auth::setUser($user->fresh());
        }
    }

    private function failPendingPlan(User $user): void
    {
        $user->paystack_pending_plan_reference = null;
        if (! $user->hasActiveShopPlan()) {
            $user->paystack_subscription_status = 'failed';
            $user->seller_tier = 'none';
            $user->seller_plan_selected = false;
        }
        $user->save();
    }

    private function deactivateSubscription(User $user, string $status): void
    {
        $user->paystack_subscription_status = $status;
        $user->paystack_subscription_next_payment_at = null;
        $user->paystack_pending_plan_reference = null;
        $user->seller_plan_selected = false;
        $this->applyTier($user, 'none');
        $user->save();

        if (Auth::user()?->is($user)) {
            Auth::setUser($user->fresh());
        }
    }

    private function applyTier(User $user, string $tier): void
    {
        $user->seller_tier = $tier;

        $storeChanges = [
            'billing_tier' => $tier === 'paid' ? 'paid' : 'basic',
        ];

        if ($tier === 'none') {
            $storeChanges['is_active'] = false;
        }

        if ($tier !== 'paid') {
            $storeChanges += [
                'background_color' => '#F8FAFC',
                'surface_color' => '#FFFFFF',
                'text_color' => '#0F172A',
                'muted_text_color' => '#64748B',
                'border_color' => '#E2E8F0',
                'banner_style' => 'emerald',
                'layout_style' => 'grid',
                'layout_config' => null,
                'announcement_banner' => null,
                'cover_image_path' => null,
                'landing_card_image_path' => null,
            ];
        }

        $user->stores()->update($storeChanges);

        if ($tier !== 'none') {
            $user->stores()
                ->where('status', 'active')
                ->whereNull('suspended_at')
                ->update(['is_active' => true]);
        }

        if ($tier !== 'paid') {
            $user->stores()->each(fn (Store $store) => $store->products()->update(['promo_tag' => null]));
        }
    }
}

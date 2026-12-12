<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $paystack = app(PaystackService::class);
        $benefits = app(PlanBenefitService::class);

        return Inertia::render('Auth/SellerPlan', [
            'currentTier' => $this->hasActivePro($user) ? 'pro' : 'free',
            'planSelected' => (bool) $user->seller_plan_selected,
            'proPrice' => (int) config('paystack.pro_plan_price', 5000),
            'freeListingLimit' => $benefits->freeListingLimit(),
            'freeCommissionPercentage' => $paystack->commissionPercentageForTier('free'),
            'proCommissionPercentage' => $paystack->commissionPercentageForTier('paid'),
            'freeBenefits' => $benefits->summaryBulletsForTier('free'),
            'proBenefits' => $benefits->summaryBulletsForTier('paid'),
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
            'tier' => ['required', Rule::in(['free', 'pro'])],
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

        if ($tier === 'free') {
            if ($this->hasActivePro($user)) {
                return back()->with('status', 'Your Pro subscription remains active until its paid-through date.');
            }

            $this->applyTier($user, 'free');
            $user->forceFill([
                'seller_plan_selected' => true,
                'paystack_pending_plan_reference' => null,
            ])->save();

            if ($source === 'seller-admin') {
                $store = $this->findTargetStore($user, $storeSlug);
                if ($store) {
                    return redirect()->route('seller-admin.home', ['store' => $store->slug])
                        ->with('status', 'Your Free plan is active.');
                }
            }

            $request->session()->put('shop_setup_available', true);

            return redirect()->route('stores.create')->with('status', 'Your Free plan is ready. Set up your campus shop.');
        }

        if ($this->hasActivePro($user)) {
            return $this->afterPlanActivation($request, $user, null, $source, $storeSlug);
        }

        $reference = 'CS-PRO-' . strtoupper(Str::random(24));
        $user->forceFill([
            'paystack_pending_plan_reference' => $reference,
            'paystack_subscription_status' => 'pending',
        ])->save();

        try {
            $payment = $paystack->initializeProSubscription($user, $reference, $source, $storeSlug);
        } catch (Throwable $exception) {
            $user->forceFill([
                'paystack_pending_plan_reference' => null,
                'paystack_subscription_status' => null,
            ])->save();
            report($exception);

            return back()->withErrors([
                'tier' => 'Pro checkout could not be started. Please try again or choose the Free plan.',
            ]);
        }

        return Inertia::location($payment['authorization_url']);
    }

    public function callback(Request $request, PaystackService $paystack): RedirectResponse
    {
        $reference = (string) $request->query('reference', $request->query('trxref', ''));
        $authenticatedSeller = $request->user();
        if ($authenticatedSeller?->role === 'vendor' && $this->hasActivePro($authenticatedSeller)) {
            $transaction = null;
            if ($reference !== '') {
                try {
                    $transaction = $paystack->verify($reference);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $this->afterPlanActivation($request, $authenticatedSeller, $transaction);
        }

        if ($reference === '') {
            return redirect()->route('seller-plan.show')
                ->withErrors(['tier' => 'We could not match this payment to a pending Pro plan.']);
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

            if (! $this->validProTransaction($transaction, $user, $reference)) {
                if ($user->paystack_pending_plan_reference === $reference) {
                    $this->failPendingPlan($user);
                }

                return redirect()->route('seller-plan.show')
                    ->withErrors(['tier' => 'The Pro subscription payment could not be verified. No Pro access was granted.']);
            }

            $subscription = is_array($transaction['subscription'] ?? null) ? $transaction['subscription'] : [];
            $this->activatePro(
                $user,
                $subscription['subscription_code'] ?? $subscription['code'] ?? null,
                $subscription['next_payment_date'] ?? null,
            );

            if (! Auth::check() && $matchedPendingUser?->is($user)) {
                Auth::login($user);
                $request->session()->regenerate();
            }

            return $this->afterPlanActivation($request, $user, $transaction);
        } catch (Throwable $exception) {
            report($exception);
            $refreshedSeller = $authenticatedSeller?->fresh();
            if ($refreshedSeller instanceof User && $refreshedSeller->role === 'vendor' && $this->hasActivePro($refreshedSeller)) {
                return $this->afterPlanActivation($request, $refreshedSeller);
            }

            return redirect()->route('seller-plan.show')
                ->withErrors(['tier' => 'We could not verify the Pro payment yet. Please refresh or contact support before retrying.']);
        }
    }

    public function handleWebhook(string $event, array $data, PaystackService $paystack): void
    {
        if ($event === 'charge.success') {
            $reference = (string) ($data['reference'] ?? '');
            $user = User::where('paystack_pending_plan_reference', $reference)->first();
            if ($user && $reference !== '') {
                $transaction = $paystack->verify($reference);
                if ($this->validProTransaction($transaction, $user, $reference)) {
                    $subscription = is_array($transaction['subscription'] ?? null) ? $transaction['subscription'] : [];
                    $this->activatePro(
                        $user,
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

        if (! $this->webhookMatchesProPlan($data)) {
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
            if ($nextPaymentAt) {
                $user->paystack_subscription_next_payment_at = $nextPaymentAt;
            } else {
                $user->paystack_subscription_next_payment_at = now()->addMonth();
            }
            $user->paystack_subscription_status = 'active';
            $user->paystack_pending_plan_reference = null;
            $this->applyTier($user, 'paid');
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
            $this->deactivatePro($user, $event === 'invoice.payment_failed' ? 'past_due' : 'disabled');
        }
    }

    public function expireSubscriptions(): int
    {
        $count = 0;
        User::query()
            ->where('seller_tier', 'paid')
            ->whereIn('paystack_subscription_status', ['active', 'non_renewing'])
            ->whereNotNull('paystack_subscription_next_payment_at')
            ->where('paystack_subscription_next_payment_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$count): void {
                foreach ($users as $user) {
                    $this->deactivatePro($user, 'expired');
                    $count++;
                }
            });

        return $count;
    }

    private function validProTransaction(array $transaction, User $user, string $reference): bool
    {
        $expectedAmount = (int) config('paystack.pro_plan_price', 5000) * 100;
        $transactionAmount = (int) ($transaction['amount'] ?? 0);
        $transactionFee = max(0, (int) ($transaction['fees'] ?? 0));
        $configuredPlanCode = (string) config('paystack.pro_plan_code');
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

    private function webhookMatchesProPlan(array $data): bool
    {
        $planCode = data_get($data, 'plan.plan_code', data_get($data, 'plan_code'));
        if (is_string($planCode) && $planCode !== '' && hash_equals((string) config('paystack.pro_plan_code'), $planCode)) {
            return true;
        }

        $subscriptionCode = $this->subscriptionCode($data);

        return $subscriptionCode !== ''
            && User::where('paystack_subscription_code', $subscriptionCode)->exists();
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
                    ->orWhere('seller_tier', 'paid');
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

        if ($source === 'signup') {
            $request->session()->put('shop_setup_available', true);

            return redirect()->route('stores.create')
                ->with('status', 'Your Pro plan is active. Set up your campus shop.');
        }

        $store = $this->findTargetStore($user, $storeSlug);
        if ($store) {
            return redirect()->route('seller-admin.home', ['store' => $store->slug])
                ->with('status', 'Your Pro plan is active. All Pro seller benefits are now unlocked.');
        }

        $request->session()->put('shop_setup_available', true);

        return redirect()->route('stores.create')
            ->with('status', 'Your Pro plan is active. Set up your campus shop.');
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

    private function dateValue(mixed $value): ?\Illuminate\Support\Carbon
    {
        return is_string($value) && $value !== '' ? \Illuminate\Support\Carbon::parse($value) : null;
    }

    private function activatePro(User $user, mixed $subscriptionCode, mixed $nextPaymentDate): void
    {
        if (is_string($subscriptionCode) && $subscriptionCode !== '') {
            $user->paystack_subscription_code = $subscriptionCode;
        }
        $user->paystack_subscription_status = 'active';
        $user->paystack_subscription_next_payment_at = $this->dateValue($nextPaymentDate) ?? now()->addMonth();
        $user->paystack_pending_plan_reference = null;
        $user->seller_plan_selected = true;
        $this->applyTier($user, 'paid');
        $user->save();
    }

    private function failPendingPlan(User $user): void
    {
        $user->paystack_pending_plan_reference = null;
        $user->paystack_subscription_status = 'failed';
        if ($user->seller_tier !== 'paid') {
            $user->seller_tier = 'free';
        }
        $user->save();
    }

    private function deactivatePro(User $user, string $status): void
    {
        $user->paystack_subscription_status = $status;
        $user->paystack_subscription_next_payment_at = null;
        $user->paystack_pending_plan_reference = null;
        $this->applyTier($user, 'free');
        $user->save();
    }

    private function applyTier(User $user, string $tier): void
    {
        $user->seller_tier = $tier;
        $storeChanges = ['billing_tier' => $tier === 'paid' ? 'paid' : 'free'];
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
        if ($tier !== 'paid') {
            $user->stores()->each(fn (Store $store) => $store->products()->update(['promo_tag' => null]));
        }
    }

    private function hasActivePro(User $user): bool
    {
        return $user->seller_tier === 'paid'
            && in_array($user->paystack_subscription_status, ['active', 'non_renewing'], true)
            && $user->paystack_subscription_next_payment_at?->isFuture();
    }
}

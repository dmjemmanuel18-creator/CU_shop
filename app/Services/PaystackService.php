<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaystackService
{
    public function isConfigured(): bool
    {
        return filled(config('paystack.secret_key'));
    }

    public function canCheckoutStore(Store $store): bool
    {
        if (! $store->accepts_online_payment || ! $this->isConfigured()) {
            return false;
        }

        if (filled($store->paystack_subaccount_code)) {
            return true;
        }

        $secretKey = (string) config('paystack.secret_key');

        return (bool) config('paystack.allow_test_checkout_without_subaccount')
            && app()->environment('local', 'testing')
            && str_starts_with($secretKey, 'sk_test_');
    }

    public function checkoutUnavailableReason(Store $store): ?string
    {
        if (! $store->accepts_online_payment || $this->canCheckoutStore($store)) {
            return null;
        }

        if (! $this->isConfigured()) {
            return 'Paystack is enabled for this shop, but the server needs a Paystack test secret key.';
        }

        $secretKey = (string) config('paystack.secret_key');
        if ((bool) config('paystack.allow_test_checkout_without_subaccount')
            && app()->environment('local', 'testing')
            && ! str_starts_with($secretKey, 'sk_test_')) {
            return 'Use a Paystack test secret key beginning with sk_test_ to test without seller payout accounts.';
        }

        return 'This shop needs a verified Paystack seller payout account before online checkout is available.';
    }

    public function banks(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        return Cache::remember('paystack.banks.ng', now()->addDay(), function (): array {
            $data = $this->client()->get('/bank', [
                'country' => 'nigeria',
                'perPage' => 100,
            ])->throw()->json('data', []);

            return collect($data)
                ->filter(fn (array $bank) => ($bank['active'] ?? true) && filled($bank['code'] ?? null))
                ->map(fn (array $bank) => [
                    'name' => (string) ($bank['name'] ?? ''),
                    'code' => (string) $bank['code'],
                ])
                ->values()
                ->all();
        });
    }

    public function resolveAccount(string $accountNumber, string $bankCode): array
    {
        return $this->client()->get('/bank/resolve', [
            'account_number' => $accountNumber,
            'bank_code' => $bankCode,
        ])->throw()->json('data', []);
    }

    public function createSubaccount(Store $store, string $bankCode, string $accountNumber): array
    {
        $owner = $store->user;

        return $this->client()->post('/subaccount', array_filter([
            'business_name' => $store->name,
            'settlement_bank' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => 1,
            'primary_contact_name' => $owner?->name ?? $store->name,
            'primary_contact_email' => $owner?->email,
            'primary_contact_phone' => $owner?->phone,
        ], fn ($value) => $value !== null))->throw()->json('data', []);
    }

    public function updateSubaccount(Store $store, string $subaccountCode, string $bankCode, string $accountNumber): array
    {
        $owner = $store->user;

        return $this->client()->put('/subaccount/' . rawurlencode($subaccountCode), array_filter([
            'business_name' => $store->name,
            'settlement_bank' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => 1,
            'primary_contact_name' => $owner?->name ?? $store->name,
            'primary_contact_email' => $owner?->email,
            'primary_contact_phone' => $owner?->phone,
        ], fn ($value) => $value !== null))->throw()->json('data', []);
    }

    public function checkoutCommissionPercentage(Store|User $target): float
    {
        if ($target instanceof User) {
            return filled($target->effectivePaystackSubaccountCode())
                ? $this->noShopCommissionPercentage($target)
                : 0;
        }

        return filled($target->paystack_subaccount_code)
            ? $this->commissionPercentageForStore($target)
            : 0;
    }

    /**
     * Split commission for direct (no-shop) sellers. Passing a seller resolves their active Free/Plus tier;
     * omitting it returns the Free tier rate.
     */
    public function noShopCommissionPercentage(?User $seller = null): float
    {
        return $this->directCommissionPercentageForTier($seller?->effectiveDirectTier() ?? 'free');
    }

    public function directCommissionPercentageForTier(string $tier): float
    {
        $rate = $tier === 'plus'
            ? (float) config('paystack.direct_plus_commission_percentage', 15)
            : (float) config('paystack.direct_free_commission_percentage', 20);

        return $this->validatedCommissionPercentage($rate);
    }

    public function isDirectPlusCheckoutAvailable(): bool
    {
        return $this->isConfigured()
            && filled(config('paystack.direct_plus_plan_code'))
            && (int) config('paystack.direct_plus_plan_price', 3000) > 0;
    }

    public function canCheckoutStandaloneSeller(User $seller): bool
    {
        if (! ($seller->accepts_online_payment ?? true)) {
            return false;
        }

        if (! $this->isConfigured()) {
            return false;
        }

        if (filled($seller->effectivePaystackSubaccountCode())) {
            return true;
        }

        $secretKey = (string) config('paystack.secret_key');

        return (bool) config('paystack.allow_test_checkout_without_subaccount')
            && app()->environment('local', 'testing')
            && str_starts_with($secretKey, 'sk_test_');
    }

    public function standaloneCheckoutUnavailableReason(User $seller): ?string
    {
        if ($this->canCheckoutStandaloneSeller($seller)) {
            return null;
        }

        if (! ($seller->accepts_online_payment ?? true)) {
            return 'This seller has turned off online payments. Choose a contact method instead.';
        }

        if (! $this->isConfigured()) {
            return 'Paystack checkout needs a Paystack secret key on the server.';
        }

        return 'This seller has not connected a verified Paystack payout account yet. Choose contact checkout instead.';
    }

    public function createSubaccountForUser(User $seller, string $bankCode, string $accountNumber): array
    {
        return $this->client()->post('/subaccount', array_filter([
            'business_name' => $seller->name . ' · Direct Seller',
            'settlement_bank' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => 1,
            'primary_contact_name' => $seller->name,
            'primary_contact_email' => $seller->email,
            'primary_contact_phone' => $seller->phone,
        ], fn ($value) => $value !== null))->throw()->json('data', []);
    }

    public function updateSubaccountForUser(User $seller, string $subaccountCode, string $bankCode, string $accountNumber): array
    {
        return $this->client()->put('/subaccount/' . rawurlencode($subaccountCode), array_filter([
            'business_name' => $seller->name . ' · Direct Seller',
            'settlement_bank' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => 1,
            'primary_contact_name' => $seller->name,
            'primary_contact_email' => $seller->email,
            'primary_contact_phone' => $seller->phone,
        ], fn ($value) => $value !== null))->throw()->json('data', []);
    }

    public function commissionPercentageForStore(Store $store): float
    {
        return $this->validatedCommissionPercentage(app(PlanBenefitService::class)->commissionPercentageForStore($store));
    }

    public function commissionPercentageForTier(string $tier): float
    {
        if (! in_array($tier, Store::BILLING_TIERS, true)) {
            throw new RuntimeException('The shop billing tier is not supported.');
        }

        return $this->validatedCommissionPercentage(app(PlanBenefitService::class)->commissionPercentageForTier($tier));
    }

    public function customerTotal(float $sellerTotal, Store|User $target, ?User $buyer = null): float
    {
        $sellerTotalKobo = (int) round($sellerTotal * 100);
        $commission = $this->checkoutCommissionPercentage($target);

        if ($sellerTotalKobo < 0) {
            throw new RuntimeException('The order total cannot be negative.');
        }

        if ($buyer?->hasActiveCommissionFreeWeek()) {
            return round($sellerTotalKobo / 100, 2);
        }

        $commissionKobo = (int) round($sellerTotalKobo * $commission / 100, 0, PHP_ROUND_HALF_UP);
        $buyerCommissionKobo = (int) round($commissionKobo / 2, 0, PHP_ROUND_HALF_UP);

        return round(($sellerTotalKobo + $buyerCommissionKobo) / 100, 2);
    }

    public function transactionCharge(float $sellerTotal, Store|User $target, ?User $buyer = null): int
    {
        $sellerTotalKobo = (int) round($sellerTotal * 100);
        if ($sellerTotalKobo < 0) {
            throw new RuntimeException('The order total cannot be negative.');
        }

        $fullCommissionKobo = (int) round($sellerTotalKobo * $this->checkoutCommissionPercentage($target) / 100, 0, PHP_ROUND_HALF_UP);
        $buyerHalf = (int) round($fullCommissionKobo / 2, 0, PHP_ROUND_HALF_UP);
        $sellerHalf = max(0, $fullCommissionKobo - $buyerHalf);

        if ($buyer?->hasActiveCommissionFreeWeek()) {
            $buyerHalf = 0;
        }
        if ($target instanceof User && $target->effectiveDirectTier() === 'free' && $target->hasActiveCommissionFreeWeek()) {
            $sellerHalf = 0;
        }

        return $buyerHalf + $sellerHalf;
    }

    public function initialize(Order $order, Store|User $target, string $email): array
    {
        $isStandalone = $target instanceof User;
        if ($isStandalone ? ! $this->canCheckoutStandaloneSeller($target) : ! $this->canCheckoutStore($target)) {
            throw new RuntimeException($isStandalone
                ? 'This seller is not configured for Paystack checkout.'
                : 'This shop is not configured for Paystack checkout.');
        }

        $nameParts = preg_split('/\s+/', trim($order->buyer_name), 2) ?: [];
        $payload = [
            'email' => $email,
            'first_name' => $nameParts[0] ?? $order->buyer_name,
            'phone' => $order->buyer_phone,
            'amount' => (int) round((float) ($order->payment_total ?? $order->total) * 100),
            'currency' => 'NGN',
            'reference' => $order->payment_reference,
            'callback_url' => route('payments.paystack.callback'),
            'channels' => ['card', 'bank', 'bank_transfer', 'ussd'],
            'metadata' => array_filter([
                'order_number' => $order->order_number,
                'store_slug' => $isStandalone ? null : $target->slug,
                'seller_user_id' => $isStandalone ? $target->id : null,
                'custom_fields' => [
                    ['display_name' => 'Campus Store order', 'variable_name' => 'order_number', 'value' => $order->order_number],
                    ['display_name' => 'Payer full name', 'variable_name' => 'buyer_name', 'value' => $order->buyer_name],
                    ['display_name' => 'Payer phone number', 'variable_name' => 'buyer_phone', 'value' => $order->buyer_phone],
                ],
            ], fn ($value) => $value !== null),
        ];

        if (filled($nameParts[1] ?? null)) {
            $payload['last_name'] = $nameParts[1];
        }

        $subaccountCode = $isStandalone
            ? $target->effectivePaystackSubaccountCode()
            : $target->paystack_subaccount_code;

        if (filled($subaccountCode)) {
            $payload['subaccount'] = $subaccountCode;
            $payload['bearer'] = 'subaccount';
            $buyerUser = $order->relationLoaded('user') ? $order->user : $order->user()->first();
            $payload['transaction_charge'] = $this->transactionCharge((float) $order->total, $target, $buyerUser);
        }

        $response = $this->client()->post('/transaction/initialize', $payload)->throw();
        $data = $response->json('data', []);
        if (! $response->json('status') || ! filled($data['authorization_url'] ?? null)) {
            throw new RuntimeException('Paystack did not return an authorization URL.');
        }

        return $data;
    }

    public function initializeSubscription(
        User $user,
        string $plan,
        string $reference,
        string $source = 'signup',
        ?string $storeSlug = null,
        ?int $promoDiscountPercent = null,
        ?int $promoTrialId = null,
        bool $useReferralCredit = false,
    ): array {
        $normalizedPlan = match ($plan) {
            'paid' => 'pro',
            'plus' => 'direct_plus',
            default => $plan,
        };
        if (! in_array($normalizedPlan, ['basic', 'pro', 'direct_plus'], true)) {
            throw new RuntimeException('The selected seller subscription plan is not supported.');
        }

        $planCode = match ($normalizedPlan) {
            'basic' => (string) config('paystack.basic_plan_code'),
            'pro' => (string) config('paystack.pro_plan_code'),
            'direct_plus' => (string) config('paystack.direct_plus_plan_code'),
        };
        $priceNaira = match ($normalizedPlan) {
            'basic' => (int) config('paystack.basic_plan_price', 2500),
            'pro' => (int) config('paystack.pro_plan_price', 5000),
            'direct_plus' => (int) config('paystack.direct_plus_plan_price', 3000),
        };
        $amount = $priceNaira * 100;

        if ($planCode === '' || $amount <= 0) {
            throw new RuntimeException(match ($normalizedPlan) {
                'basic' => 'The Campus Store Basic Paystack plan is not configured.',
                'pro' => 'The Campus Store Pro Paystack plan is not configured.',
                'direct_plus' => 'The Campus Store Direct Plus Paystack plan is not configured.',
            });
        }

        $campaignDiscount = $promoDiscountPercent !== null ? max(0, min(99, $promoDiscountPercent)) : 0;
        $userPromoDiscount = $user->nonReferralPromoDiscountPercent($normalizedPlan);
        $applyReferral = $useReferralCredit && $user->hasReferralDiscountCredits() && $campaignDiscount === 0 && $userPromoDiscount === 0;

        if ($campaignDiscount > 0) {
            $discountPercent = $campaignDiscount;
        } elseif ($userPromoDiscount > 0) {
            $discountPercent = $userPromoDiscount;
        } elseif ($applyReferral) {
            $discountPercent = 50;
        } else {
            $discountPercent = 0;
        }

        $chargedAmount = $discountPercent > 0
            ? max(10000, (int) round($amount * (100 - $discountPercent) / 100))
            : $amount;

        $metadata = array_filter([
            'seller_plan' => $normalizedPlan,
            'seller_user_id' => $user->id,
            'source' => $source,
            'store_slug' => $storeSlug,
            'subscription_discount_percent' => $discountPercent > 0 ? $discountPercent : null,
            'promo_trial_id' => ($campaignDiscount > 0 && $promoTrialId !== null) ? $promoTrialId : null,
            'referral_credit_used' => $applyReferral ? true : null,
            'promo_code_discount_used' => ($campaignDiscount === 0 && $userPromoDiscount > 0) ? true : null,
        ], fn ($value) => $value !== null && $value !== '');

        $payload = [
            'email' => $user->email,
            'amount' => $chargedAmount,
            'reference' => $reference,
            'callback_url' => route('seller-plan.callback'),
            'metadata' => $metadata,
        ];

        // Only attach Paystack recurring plan code when charging full plan price; discounted cycles use custom amount.
        if ($discountPercent === 0) {
            $payload['plan'] = $planCode;
        }

        $response = $this->client()->post('/transaction/initialize', $payload)->throw();
        $data = $response->json('data', []);
        if (! $response->json('status') || ! filled($data['authorization_url'] ?? null)) {
            throw new RuntimeException("Paystack did not return a {$normalizedPlan} subscription authorization URL.");
        }

        return $data;
    }

    /**
     * Charge a seller's saved reusable card authorization for an automated renewal cycle
     * (e.g. 50% off when applying a queued referral reward credit).
     *
     * @param array<string, mixed> $extraMetadata
     */
    public function chargeAuthorization(
        User $user,
        string $plan,
        string $reference,
        int $discountPercent = 0,
        array $extraMetadata = [],
    ): array {
        $normalizedPlan = match ($plan) {
            'paid' => 'pro',
            'plus' => 'direct_plus',
            default => $plan,
        };
        if (! in_array($normalizedPlan, ['basic', 'pro', 'direct_plus'], true)) {
            throw new RuntimeException('The selected seller subscription plan is not supported.');
        }

        $authCode = trim((string) ($user->paystack_authorization_code ?? ''));
        if ($authCode === '') {
            throw new RuntimeException('No reusable Paystack authorization code is saved for this user.');
        }

        $priceNaira = match ($normalizedPlan) {
            'basic' => (int) config('paystack.basic_plan_price', 2500),
            'pro' => (int) config('paystack.pro_plan_price', 5000),
            'direct_plus' => (int) config('paystack.direct_plus_plan_price', 3000),
        };
        $baseAmount = $priceNaira * 100;
        $clampedDiscount = max(0, min(99, $discountPercent));
        $chargedAmount = $clampedDiscount > 0
            ? max(10000, (int) round($baseAmount * (100 - $clampedDiscount) / 100))
            : $baseAmount;

        $metadata = array_merge([
            'seller_plan' => $normalizedPlan,
            'seller_user_id' => $user->id,
            'auto_renewal' => true,
            'subscription_discount_percent' => $clampedDiscount > 0 ? $clampedDiscount : null,
        ], $extraMetadata);

        $response = $this->client()->post('/transaction/charge_authorization', [
            'authorization_code' => $authCode,
            'email' => $user->email,
            'amount' => $chargedAmount,
            'reference' => $reference,
            'metadata' => array_filter($metadata, fn ($v) => $v !== null && $v !== ''),
        ])->throw();

        return $response->json('data', []);
    }

    /**
     * Re-enable standard Paystack recurring billing on a future billing date once queued referral credits finish.
     */
    public function createSubscription(User $user, string $plan, string $authorizationCode, Carbon $startDate): array
    {
        $normalizedPlan = match ($plan) {
            'paid' => 'pro',
            'plus' => 'direct_plus',
            default => $plan,
        };
        $planCode = match ($normalizedPlan) {
            'basic' => (string) config('paystack.basic_plan_code'),
            'pro' => (string) config('paystack.pro_plan_code'),
            'direct_plus' => (string) config('paystack.direct_plus_plan_code'),
            default => '',
        };
        if ($planCode === '' || trim($authorizationCode) === '') {
            throw new RuntimeException('Cannot create recurring Paystack subscription without plan code and authorization.');
        }

        return $this->client()->post('/subscription', [
            'customer' => $user->email,
            'plan' => $planCode,
            'authorization' => trim($authorizationCode),
            'start_date' => $startDate->toIso8601String(),
        ])->throw()->json('data', []);
    }

    public function initializeProSubscription(User $user, string $reference, string $source = 'signup', ?string $storeSlug = null): array
    {
        return $this->initializeSubscription($user, 'pro', $reference, $source, $storeSlug);
    }

    public function verify(string $reference): array
    {
        return $this->client()->get('/transaction/verify/' . rawurlencode($reference))
            ->throw()
            ->json('data', []);
    }

    public function refund(string $reference, ?float $amount = null): array
    {
        $payload = ['transaction' => $reference];
        if ($amount !== null && $amount > 0) {
            $payload['amount'] = (int) round($amount * 100);
        }

        return $this->client()->post('/refund', $payload)->throw()->json('data', []);
    }

    public function listSettlements(?string $subaccount = null, int $perPage = 50): array
    {
        $query = array_filter([
            'perPage' => $perPage,
            'subaccount' => $subaccount,
        ], fn ($value) => $value !== null && $value !== '');

        return $this->client()->get('/settlement', $query)->throw()->json('data', []);
    }

    public function fetchDispute(string $disputeId): array
    {
        return $this->client()->get('/dispute/' . rawurlencode($disputeId))->throw()->json('data', []);
    }

    public function fetchSubscription(string $subscriptionCode): array
    {
        return $this->client()->get('/subscription/' . rawurlencode($subscriptionCode))->throw()->json('data', []);
    }

    public function disableSubscription(string $subscriptionCode, string $emailToken): array
    {
        return $this->client()->post('/subscription/disable', [
            'code' => $subscriptionCode,
            'token' => $emailToken,
        ])->throw()->json('data', []);
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Paystack is not configured. Add PAYSTACK_SECRET_KEY to the environment.');
        }

        return Http::baseUrl(rtrim((string) config('paystack.base_url'), '/'))
            ->withToken((string) config('paystack.secret_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function validatedCommissionPercentage(float $commission): float
    {
        if ($commission < 0 || $commission >= 100) {
            throw new RuntimeException('Tier commission percentages must be at least 0% and below 100%.');
        }

        return $commission;
    }
}

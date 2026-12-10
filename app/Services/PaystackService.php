<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Store;
use Illuminate\Http\Client\PendingRequest;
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
        $commission = (float) config('paystack.platform_commission_percentage', 0);
        if ($commission < 0 || $commission >= 100) {
            throw new RuntimeException('The Paystack platform commission must be at least 0% and below 100%.');
        }

        return $this->client()->post('/subaccount', array_filter([
            'business_name' => $store->name,
            'settlement_bank' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => $commission,
            'primary_contact_name' => $owner?->name ?? $store->name,
            'primary_contact_email' => $owner?->email,
            'primary_contact_phone' => $owner?->phone,
        ], fn ($value) => $value !== null))->throw()->json('data', []);
    }

    public function updateSubaccount(Store $store, string $subaccountCode, string $bankCode, string $accountNumber): array
    {
        $owner = $store->user;
        $commission = (float) config('paystack.platform_commission_percentage', 0);
        if ($commission < 0 || $commission >= 100) {
            throw new RuntimeException('The Paystack platform commission must be at least 0% and below 100%.');
        }

        return $this->client()->put('/subaccount/' . rawurlencode($subaccountCode), array_filter([
            'business_name' => $store->name,
            'settlement_bank' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => $commission,
            'primary_contact_name' => $owner?->name ?? $store->name,
            'primary_contact_email' => $owner?->email,
            'primary_contact_phone' => $owner?->phone,
        ], fn ($value) => $value !== null))->throw()->json('data', []);
    }

    public function initialize(Order $order, Store $store, string $email): array
    {
        if (! $this->canCheckoutStore($store)) {
            throw new RuntimeException('This shop is not configured for Paystack checkout.');
        }

        $payload = [
            'email' => $email,
            'amount' => (int) round((float) $order->total * 100),
            'currency' => 'NGN',
            'reference' => $order->payment_reference,
            'callback_url' => route('payments.paystack.callback'),
            'channels' => ['card', 'bank', 'bank_transfer', 'ussd'],
            'metadata' => [
                'order_number' => $order->order_number,
                'store_slug' => $store->slug,
                'custom_fields' => [
                    ['display_name' => 'Campus Store order', 'variable_name' => 'order_number', 'value' => $order->order_number],
                ],
            ],
        ];

        if (filled($store->paystack_subaccount_code)) {
            $payload['subaccount'] = $store->paystack_subaccount_code;
            $payload['bearer'] = 'subaccount';
        }

        $response = $this->client()->post('/transaction/initialize', $payload)->throw();
        $data = $response->json('data', []);
        if (! $response->json('status') || ! filled($data['authorization_url'] ?? null)) {
            throw new RuntimeException('Paystack did not return an authorization URL.');
        }

        return $data;
    }

    public function verify(string $reference): array
    {
        return $this->client()->get('/transaction/verify/' . rawurlencode($reference))
            ->throw()
            ->json('data', []);
    }

    public function refund(string $reference): array
    {
        return $this->client()->post('/refund', ['transaction' => $reference])->throw()->json('data', []);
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
}

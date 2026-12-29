<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaystackChargeback;
use App\Models\PaystackSettlement;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Models\User;

class PayoutReconciliationService
{
    public function __construct(
        private readonly PaystackService $paystack,
    ) {}

    /**
     * Compute the exact seller-side revenue breakdown after commission and Paystack fees.
     *
     * @return array{grossTotal: float, buyerVat: float, sellerCommission: float, paymentFee: float, commissionRate: float, estimatedNetPayout: float}
     */
    public function orderBreakdown(Order $order, float $commissionRate): array
    {
        $effectiveRate = $order->commission_rate !== null ? (float) $order->commission_rate : $commissionRate;
        $grossTotal = (float) $order->total;
        $sellerTotalKobo = (int) round($grossTotal * 100);
        $fullCommissionKobo = (int) round($sellerTotalKobo * $effectiveRate / 100, 0, PHP_ROUND_HALF_UP);
        $buyerShareKobo = $order->payment_total !== null
            ? max(0, (int) round((float) $order->payment_total * 100) - $sellerTotalKobo)
            : (int) round($fullCommissionKobo / 2, 0, PHP_ROUND_HALF_UP);
        $sellerShareKobo = max(0, $fullCommissionKobo - $buyerShareKobo);

        $buyerVat = round($buyerShareKobo / 100, 2);
        $sellerCommission = round($sellerShareKobo / 100, 2);
        $paymentFee = (float) $order->payment_fee;

        return [
            'grossTotal' => round($grossTotal, 2),
            'buyerVat' => $buyerVat,
            'sellerCommission' => $sellerCommission,
            'paymentFee' => round($paymentFee, 2),
            'commissionRate' => $effectiveRate,
            'estimatedNetPayout' => round(max(0, $grossTotal - $sellerCommission - $paymentFee), 2),
        ];
    }

    public function forStore(Store $store): array
    {
        $orders = $store->orders()
            ->where('payment_method', 'paystack')
            ->whereIn('payment_status', ['paid', 'refund_pending', 'refunded'])
            ->latest()
            ->get(['id', 'order_number', 'payment_status', 'payment_reference', 'total', 'payment_total', 'payment_fee', 'commission_rate', 'paid_at', 'created_at']);

        $paidOrders = $orders->where('payment_status', 'paid');
        $grossSales = round((float) $paidOrders->sum('total'), 2);
        $buyerVatCollected = round((float) $paidOrders->sum(fn (Order $order) => $order->payment_total !== null
            ? max(0, (float) $order->payment_total - (float) $order->total)
            : 0), 2);
        $paystackFees = round((float) $paidOrders->sum('payment_fee'), 2);

        $commissionRate = $this->paystack->checkoutCommissionPercentage($store);
        $fullPlatformCommission = 0.0;
        $sellerCommissionShare = 0.0;

        foreach ($paidOrders as $order) {
            $effectiveRate = $order->commission_rate !== null ? (float) $order->commission_rate : $commissionRate;
            $sellerTotalKobo = (int) round((float) $order->total * 100);
            $fullCommissionKobo = (int) round($sellerTotalKobo * $effectiveRate / 100, 0, PHP_ROUND_HALF_UP);
            $buyerShareKobo = $order->payment_total !== null
                ? max(0, (int) round((float) $order->payment_total * 100) - $sellerTotalKobo)
                : (int) round($fullCommissionKobo / 2, 0, PHP_ROUND_HALF_UP);
            $sellerShareKobo = max(0, $fullCommissionKobo - $buyerShareKobo);

            $fullPlatformCommission += $fullCommissionKobo / 100;
            $sellerCommissionShare += $sellerShareKobo / 100;
        }

        $refundsTotal = round((float) RefundRequest::where('store_id', $store->id)
            ->where('status', 'refunded')
            ->sum('amount'), 2);

        $estimatedNetSellerPayout = round(max(0, $grossSales - $sellerCommissionShare - $paystackFees), 2);

        $settlements = PaystackSettlement::query()
            ->where('store_id', $store->id)
            ->orderByDesc('settlement_date')
            ->latest()
            ->take(20)
            ->get();

        $chargebacks = PaystackChargeback::query()
            ->where('store_id', $store->id)
            ->latest()
            ->take(20)
            ->get();

        $providerAvailable = $settlements->isNotEmpty();

        return [
            'summary' => [
                'grossSales' => $grossSales,
                'buyerVatCollected' => $buyerVatCollected,
                'platformCommission' => round($fullPlatformCommission, 2),
                'sellerCommissionShare' => round($sellerCommissionShare, 2),
                'paystackFees' => $paystackFees,
                'refundsTotal' => $refundsTotal,
                'estimatedNetSellerPayout' => $estimatedNetSellerPayout,
                'commissionRate' => $commissionRate,
                'subaccountConnected' => filled($store->paystack_subaccount_code),
                'bankName' => $store->bank_name,
                'accountLastFour' => $store->account_number ? substr((string) $store->account_number, -4) : null,
                'providerSettlementAvailable' => $providerAvailable,
                'providerSettlementNote' => $providerAvailable
                    ? "Showing {$settlements->count()} synced Paystack settlement batch(es) alongside internal Campus Store order, fee, commission, and refund records."
                    : 'No Paystack bank settlement batches synced yet. Click Sync settlements or run paystack:sync-settlements when settlements exist.',
            ],
            'settlements' => $settlements->map(fn (PaystackSettlement $settlement) => [
                'id' => (int) $settlement->id,
                'settlementId' => $settlement->paystack_settlement_id,
                'status' => $settlement->status,
                'currency' => $settlement->currency,
                'totalAmount' => (float) $settlement->total_amount,
                'totalFees' => (float) $settlement->total_fees,
                'totalProcessed' => (float) $settlement->total_processed,
                'settlementDate' => $settlement->settlement_date?->toIso8601String(),
            ])->values(),
            'chargebacks' => $chargebacks->map(fn (PaystackChargeback $chargeback) => [
                'id' => (int) $chargeback->id,
                'disputeId' => $chargeback->paystack_dispute_id,
                'paymentReference' => $chargeback->payment_reference,
                'amount' => (float) $chargeback->amount,
                'status' => $chargeback->status,
                'reason' => $chargeback->reason,
                'dueAt' => $chargeback->due_at?->toIso8601String(),
                'resolvedAt' => $chargeback->resolved_at?->toIso8601String(),
            ])->values(),
            'ledger' => $orders->take(30)->map(function (Order $order) use ($commissionRate) {
                $breakdown = $this->orderBreakdown($order, $commissionRate);

                return [
                    'id' => (int) $order->id,
                    'orderNumber' => $order->order_number,
                    'paymentStatus' => $order->payment_status,
                    'paymentReference' => $order->payment_reference,
                    'grossTotal' => $breakdown['grossTotal'],
                    'buyerVat' => $breakdown['buyerVat'],
                    'sellerCommission' => $breakdown['sellerCommission'],
                    'paymentFee' => $breakdown['paymentFee'],
                    'estimatedPayout' => $order->payment_status === 'paid'
                        ? $breakdown['estimatedNetPayout']
                        : 0.0,
                    'paidAt' => $order->paid_at?->toIso8601String(),
                ];
            })->values(),
        ];
    }

    public function forStandaloneSeller(User $seller): array
    {
        $orders = $seller->standaloneOrders()
            ->where('payment_method', 'paystack')
            ->whereIn('payment_status', ['paid', 'refund_pending', 'refunded'])
            ->latest()
            ->get(['id', 'order_number', 'payment_status', 'payment_reference', 'total', 'payment_total', 'payment_fee', 'commission_rate', 'paid_at', 'created_at']);

        $paidOrders = $orders->where('payment_status', 'paid');
        $grossSales = round((float) $paidOrders->sum('total'), 2);
        $buyerVatCollected = round((float) $paidOrders->sum(fn (Order $order) => $order->payment_total !== null
            ? max(0, (float) $order->payment_total - (float) $order->total)
            : 0), 2);
        $paystackFees = round((float) $paidOrders->sum('payment_fee'), 2);

        $commissionRate = $this->paystack->noShopCommissionPercentage($seller);
        $fullPlatformCommission = 0.0;
        $sellerCommissionShare = 0.0;

        foreach ($paidOrders as $order) {
            $effectiveRate = $order->commission_rate !== null ? (float) $order->commission_rate : $commissionRate;
            $sellerTotalKobo = (int) round((float) $order->total * 100);
            $fullCommissionKobo = (int) round($sellerTotalKobo * $effectiveRate / 100, 0, PHP_ROUND_HALF_UP);
            $buyerShareKobo = $order->payment_total !== null
                ? max(0, (int) round((float) $order->payment_total * 100) - $sellerTotalKobo)
                : (int) round($fullCommissionKobo / 2, 0, PHP_ROUND_HALF_UP);
            $sellerShareKobo = max(0, $fullCommissionKobo - $buyerShareKobo);

            $fullPlatformCommission += $fullCommissionKobo / 100;
            $sellerCommissionShare += $sellerShareKobo / 100;
        }

        $refundsTotal = round((float) RefundRequest::whereIn('order_id', $orders->pluck('id'))
            ->where('status', 'refunded')
            ->sum('amount'), 2);

        $estimatedNetSellerPayout = round(max(0, $grossSales - $sellerCommissionShare - $paystackFees), 2);

        return [
            'summary' => [
                'grossSales' => $grossSales,
                'buyerVatCollected' => $buyerVatCollected,
                'platformCommission' => round($fullPlatformCommission, 2),
                'sellerCommissionShare' => round($sellerCommissionShare, 2),
                'paystackFees' => $paystackFees,
                'refundsTotal' => $refundsTotal,
                'estimatedNetSellerPayout' => $estimatedNetSellerPayout,
                'commissionRate' => $commissionRate,
                'subaccountConnected' => filled($seller->effectivePaystackSubaccountCode()),
                'bankName' => $seller->bank_name,
                'accountLastFour' => $seller->account_number ? substr((string) $seller->account_number, -4) : null,
            ],
            'ledger' => $orders->take(30)->map(function (Order $order) use ($commissionRate) {
                $breakdown = $this->orderBreakdown($order, $commissionRate);

                return [
                    'id' => (int) $order->id,
                    'orderNumber' => $order->order_number,
                    'total' => $breakdown['grossTotal'],
                    'paymentTotal' => (float) ($order->payment_total ?? $order->total),
                    'buyerVat' => $breakdown['buyerVat'],
                    'sellerCommissionShare' => $breakdown['sellerCommission'],
                    'paymentFee' => $breakdown['paymentFee'],
                    'estimatedPayout' => $order->payment_status === 'paid'
                        ? $breakdown['estimatedNetPayout']
                        : 0.0,
                    'status' => $order->payment_status,
                    'paidAt' => $order->paid_at?->toIso8601String(),
                ];
            })->values(),
        ];
    }

    public function forPlatform(): array
    {
        $paidOrders = Order::with([
            'store:id,billing_tier,paystack_subaccount_code',
            'seller:id,paystack_subaccount_code,direct_tier,direct_paystack_subscription_status,direct_paystack_subscription_next_payment_at,direct_subscription_grace_ends_at',
        ])
            ->where('payment_method', 'paystack')
            ->where('payment_status', 'paid')
            ->get(['id', 'store_id', 'seller_user_id', 'total', 'payment_total', 'payment_fee', 'commission_rate']);

        $grossSales = round((float) $paidOrders->sum('total'), 2);
        $buyerVat = round((float) $paidOrders->sum(fn (Order $order) => $order->payment_total !== null
            ? max(0, (float) $order->payment_total - (float) $order->total)
            : 0), 2);
        $paystackFees = round((float) $paidOrders->sum('payment_fee'), 2);
        $platformCommission = round((float) $paidOrders->sum(function (Order $order) {
            $fallbackRate = 0.0;
            if ($order->store) {
                $fallbackRate = $this->paystack->checkoutCommissionPercentage($order->store);
            } elseif ($order->seller) {
                $fallbackRate = $this->paystack->checkoutCommissionPercentage($order->seller);
            }

            $breakdown = $this->orderBreakdown($order, $fallbackRate);

            return $breakdown['buyerVat'] + $breakdown['sellerCommission'];
        }), 2);
        $refundsTotal = round((float) RefundRequest::where('status', 'refunded')->sum('amount'), 2);

        $settlements = PaystackSettlement::with('store:id,name,slug')
            ->orderByDesc('settlement_date')
            ->latest()
            ->take(20)
            ->get();

        $chargebacks = PaystackChargeback::with('store:id,name,slug')
            ->latest()
            ->take(20)
            ->get();

        return [
            'grossSales' => $grossSales,
            'buyerVatCollected' => $buyerVat,
            'platformCommission' => $platformCommission,
            'paystackFees' => $paystackFees,
            'refundsTotal' => $refundsTotal,
            'paidOrdersCount' => $paidOrders->count(),
            'providerSettlementAvailable' => $settlements->isNotEmpty(),
            'providerSettlementNote' => $settlements->isNotEmpty()
                ? "Synced {$settlements->count()} Paystack settlement batch(es)."
                : 'No Paystack settlement batches synced yet. Run Sync settlements to pull recent batches from Paystack.',
            'settlements' => $settlements->map(fn (PaystackSettlement $settlement) => [
                'id' => (int) $settlement->id,
                'settlementId' => $settlement->paystack_settlement_id,
                'storeName' => $settlement->store?->name ?? ($settlement->subaccount_code ?: 'Platform'),
                'status' => $settlement->status,
                'totalAmount' => (float) $settlement->total_amount,
                'totalFees' => (float) $settlement->total_fees,
                'settlementDate' => $settlement->settlement_date?->toIso8601String(),
            ])->values(),
            'chargebacks' => $chargebacks->map(fn (PaystackChargeback $chargeback) => [
                'id' => (int) $chargeback->id,
                'disputeId' => $chargeback->paystack_dispute_id,
                'storeName' => $chargeback->store?->name ?? 'Unknown',
                'paymentReference' => $chargeback->payment_reference,
                'amount' => (float) $chargeback->amount,
                'status' => $chargeback->status,
                'reason' => $chargeback->reason,
                'dueAt' => $chargeback->due_at?->toIso8601String(),
            ])->values(),
        ];
    }
}

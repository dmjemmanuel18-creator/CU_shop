<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\Store;
use App\Services\PayoutReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function sellerOrdersCsv(Request $request, Store $store): StreamedResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        $orders = $store->orders()->latest()->get();
        $rows = [];
        foreach ($orders as $order) {
            $rows[] = [
                $order->order_number,
                $order->created_at?->toIso8601String() ?? '',
                $order->buyer_name,
                $order->buyer_phone,
                $order->buyer_email ?? '',
                $order->fulfillment_type,
                $order->delivery_zone ?? ($order->pickup_location ?? ''),
                $order->status,
                $order->payment_method,
                $order->payment_status,
                $order->coupon_code ?? '',
                number_format((float) $order->discount_amount, 2, '.', ''),
                number_format((float) $order->delivery_fee, 2, '.', ''),
                number_format((float) $order->total, 2, '.', ''),
            ];
        }

        return $this->csvResponse(
            "orders-{$store->slug}.csv",
            ['Order Number', 'Created At', 'Buyer Name', 'Buyer Phone', 'Buyer Email', 'Fulfillment', 'Location/Zone', 'Status', 'Payment Method', 'Payment Status', 'Coupon', 'Discount (NGN)', 'Delivery Fee (NGN)', 'Total (NGN)'],
            $rows,
        );
    }

    public function sellerPayoutsCsv(Request $request, Store $store, PayoutReconciliationService $reconciliation): StreamedResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        $data = $reconciliation->forStore($store);
        $rows = [];
        foreach ($data['ledger'] as $row) {
            $rows[] = [
                $row['orderNumber'],
                $row['paymentReference'] ?? '',
                $row['paymentStatus'],
                $row['paidAt'] ?? '',
                number_format((float) $row['grossTotal'], 2, '.', ''),
                number_format((float) $row['buyerVat'], 2, '.', ''),
                number_format((float) $row['sellerCommission'], 2, '.', ''),
                number_format((float) $row['paymentFee'], 2, '.', ''),
                number_format((float) $row['estimatedPayout'], 2, '.', ''),
            ];
        }

        return $this->csvResponse(
            "payouts-{$store->slug}.csv",
            ['Order Number', 'Payment Reference', 'Payment Status', 'Paid At', 'Gross Total (NGN)', 'Buyer VAT (NGN)', 'Seller Commission (NGN)', 'Payment Fee (NGN)', 'Estimated Payout (NGN)'],
            $rows,
        );
    }

    public function sellerPayoutStatement(Request $request, Store $store, PayoutReconciliationService $reconciliation): Response
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        $data = $reconciliation->forStore($store);

        return response()->view('exports.payout-statement', [
            'store' => $store,
            'summary' => $data['summary'],
            'ledger' => $data['ledger'],
            'settlements' => $data['settlements'],
            'generatedAt' => now()->timezone('Africa/Lagos')->format('d/m/Y · H:i'),
        ]);
    }

    public function adminOrdersCsv(Request $request): StreamedResponse
    {
        $orders = Order::with(['store:id,name,slug', 'seller:id,name'])->latest()->get();
        $rows = [];
        foreach ($orders as $order) {
            $rows[] = [
                $order->order_number,
                $order->store?->name ?? ($order->seller ? $order->seller->name . ' (Direct)' : ''),
                $order->store?->slug ?? '',
                $order->buyer_name,
                $order->status,
                $order->payment_method,
                $order->payment_status,
                $order->payment_reference ?? '',
                $order->coupon_code ?? '',
                number_format((float) $order->discount_amount, 2, '.', ''),
                number_format((float) $order->total, 2, '.', ''),
                number_format((float) $order->payment_fee, 2, '.', ''),
                $order->created_at?->toIso8601String() ?? '',
            ];
        }

        return $this->csvResponse(
            'platform-orders.csv',
            ['Order Number', 'Store', 'Store Slug', 'Buyer Name', 'Status', 'Payment Method', 'Payment Status', 'Payment Reference', 'Coupon', 'Discount (NGN)', 'Total (NGN)', 'Fee (NGN)', 'Created At'],
            $rows,
        );
    }

    public function adminAuditLogsCsv(): StreamedResponse
    {
        $logs = AdminAuditLog::with('actor:id,name,email')->latest()->get();
        $rows = [];
        foreach ($logs as $log) {
            $rows[] = [
                (string) $log->id,
                $log->created_at?->toIso8601String() ?? '',
                $log->actor?->email ?? 'CLI / System',
                $log->action,
                $log->target_type,
                (string) $log->target_id,
                $log->reason,
                $log->ip_address ?? '',
            ];
        }

        return $this->csvResponse(
            'platform-audit-logs.csv',
            ['ID', 'Timestamp', 'Actor', 'Action', 'Target Type', 'Target ID', 'Reason', 'IP Address'],
            $rows,
        );
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float|null>> $rows
     */
    private function csvResponse(string $filename, array $headers, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            if (! $out) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map([$this, 'sanitizeCell'], $row));
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function sanitizeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $text;
        }

        return $text;
    }
}

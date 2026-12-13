<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Response;

class ReceiptRenderer
{
    public static function renderHtml(Order $order, string $sellerName): Response
    {
        $order->loadMissing('items');

        $vatAmount = $order->payment_total !== null
            ? max(0.0, round((float) $order->payment_total - (float) $order->total, 2))
            : 0.0;
        $deliveryFee = (float) ($order->payment_delivery_fee ?? $order->delivery_fee);
        $paymentFee = (float) $order->payment_fee;
        $amountPaid = round((float) ($order->payment_total ?? $order->total) + $paymentFee, 2);
        $date = ($order->paid_at ?? $order->created_at)?->timezone('Africa/Lagos')->format('M j, Y · g:i A') ?? '';
        $fulfillment = $order->fulfillment_type === 'hostel_delivery'
            ? 'Delivery · ' . ($order->delivery_zone ?: 'Campus')
            : 'Pickup · ' . ($order->pickup_location ?: 'Campus');

        $formatNaira = static fn (float $value): string => '₦' . number_format($value, 2);

        $itemRows = $order->items->map(fn (OrderItem $item) => sprintf(
            '<tr><td>%d &times; %s</td><td class="amt">%s</td></tr>',
            (int) $item->quantity,
            e($item->product_name),
            e($formatNaira((float) $item->line_total)),
        ))->implode('');

        $discountRow = (float) $order->discount_amount > 0
            ? '<tr><td>Discount' . ($order->coupon_code ? ' (' . e($order->coupon_code) . ')' : '') . '</td><td class="amt">−' . e($formatNaira((float) $order->discount_amount)) . '</td></tr>'
            : '';
        $deliveryRow = $deliveryFee > 0
            ? '<tr><td>Delivery fee</td><td class="amt">' . e($formatNaira($deliveryFee)) . '</td></tr>'
            : '';
        $vatRow = $vatAmount > 0
            ? '<tr><td>VAT</td><td class="amt">' . e($formatNaira($vatAmount)) . '</td></tr>'
            : '';
        $feeRow = $paymentFee > 0
            ? '<tr><td>Payment processing fee</td><td class="amt">' . e($formatNaira($paymentFee)) . '</td></tr>'
            : '';
        $referenceRow = filled($order->payment_reference)
            ? '<div class="meta-row"><span>Payment reference</span><strong>' . e($order->payment_reference) . '</strong></div>'
            : '';

        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Receipt ' . e($order->order_number) . ' — ' . e($sellerName) . '</title>'
            . '<style>'
            . 'body{margin:0;padding:32px 16px;background:#f8fafc;color:#0f172a;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;}'
            . '.receipt{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;}'
            . '.kicker{font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#047857;}'
            . 'h1{margin:6px 0 4px;font-size:24px;letter-spacing:-.02em;}'
            . '.sub{margin:0 0 20px;color:#64748b;font-size:13px;}'
            . '.meta{display:grid;gap:8px;padding:14px 0;border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;margin-bottom:16px;font-size:13px;}'
            . '.meta-row{display:flex;justify-content:space-between;gap:12px;}'
            . '.meta-row span{color:#64748b;}'
            . 'table{width:100%;border-collapse:collapse;font-size:14px;}'
            . 'td{padding:8px 0;border-bottom:1px solid #f1f5f9;}'
            . 'td.amt{text-align:right;font-weight:600;white-space:nowrap;}'
            . 'tr.total td{padding-top:14px;border-bottom:0;border-top:2px solid #0f172a;font-size:16px;font-weight:800;}'
            . '.foot{margin-top:22px;font-size:12px;color:#64748b;text-align:center;}'
            . '@media print{body{background:#fff;padding:0;}.receipt{border:0;padding:0;}}'
            . '</style></head><body><main class="receipt">'
            . '<div class="kicker">Campus Store Receipt</div>'
            . '<h1>' . e($sellerName) . '</h1>'
            . '<p class="sub">Order ' . e($order->order_number) . ($date !== '' ? ' · ' . e($date) : '') . '</p>'
            . '<div class="meta">'
            . '<div class="meta-row"><span>Customer</span><strong>' . e($order->buyer_name) . '</strong></div>'
            . '<div class="meta-row"><span>Phone</span><strong>' . e($order->buyer_phone) . '</strong></div>'
            . '<div class="meta-row"><span>Payment status</span><strong>' . e(ucfirst(str_replace('_', ' ', (string) $order->payment_status))) . '</strong></div>'
            . $referenceRow
            . '<div class="meta-row"><span>Fulfillment</span><strong>' . e($fulfillment) . '</strong></div>'
            . '</div>'
            . '<table><tbody>'
            . $itemRows
            . $discountRow
            . $deliveryRow
            . $vatRow
            . $feeRow
            . '<tr class="total"><td>Total paid</td><td class="amt">' . e($formatNaira($amountPaid)) . '</td></tr>'
            . '</tbody></table>'
            . '<p class="foot">Thank you for shopping on Campus Store · Covenant University</p>'
            . '</main></body></html>';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="receipt-' . $order->order_number . '.html"',
        ]);
    }
}


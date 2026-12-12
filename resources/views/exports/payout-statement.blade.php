<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payout Statement — {{ $store->name }}</title>
    <style>
        body { margin: 0; padding: 32px 16px; background: #f8fafc; color: #0f172a; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 28px; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 16px; margin-bottom: 20px; }
        .eyebrow { font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #047857; }
        h1 { margin: 6px 0 4px; font-size: 24px; }
        .muted { color: #64748b; font-size: 13px; margin: 0; }
        .print-btn { border: 1px solid #0f172a; background: #0f172a; color: #fff; border-radius: 8px; padding: 9px 14px; font-weight: 600; cursor: pointer; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 24px; }
        .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
        .card small { display: block; color: #64748b; font-size: 12px; margin-bottom: 4px; }
        .card strong { font-size: 18px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 20px; }
        th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #e2e8f0; }
        th { color: #475569; font-weight: 600; }
        td.num, th.num { text-align: right; }
        @media print { body { background: #fff; padding: 0; } .sheet { border: 0; padding: 0; } .print-btn { display: none; } }
    </style>
</head>
<body>
    <main class="sheet">
        <div class="top">
            <div>
                <div class="eyebrow">Campus Store · Seller Payout Statement</div>
                <h1>{{ $store->name }}</h1>
                <p class="muted">/{{ $store->slug }} · Generated {{ $generatedAt }}</p>
            </div>
            <button class="print-btn" type="button" onclick="window.print()">Print / Save PDF</button>
        </div>

        <section class="grid">
            <div class="card"><small>Gross Online Sales</small><strong>₦{{ number_format((float) $summary['grossSales'], 2) }}</strong></div>
            <div class="card"><small>Buyer VAT Collected</small><strong>₦{{ number_format((float) $summary['buyerVatCollected'], 2) }}</strong></div>
            <div class="card"><small>Seller Commission + Fees</small><strong>₦{{ number_format((float) $summary['sellerCommissionShare'] + (float) $summary['paystackFees'], 2) }}</strong></div>
            <div class="card"><small>Estimated Net Payout</small><strong>₦{{ number_format((float) $summary['estimatedNetSellerPayout'], 2) }}</strong></div>
        </section>

        <h3>Reconciliation Ledger</h3>
        <table>
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Reference</th>
                    <th>Status</th>
                    <th class="num">Gross</th>
                    <th class="num">Commission</th>
                    <th class="num">Fees</th>
                    <th class="num">Est. Payout</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($ledger as $row)
                    <tr>
                        <td>#{{ $row['orderNumber'] }}</td>
                        <td>{{ $row['paymentReference'] ?? '—' }}</td>
                        <td>{{ str_replace('_', ' ', $row['paymentStatus']) }}</td>
                        <td class="num">₦{{ number_format((float) $row['grossTotal'], 2) }}</td>
                        <td class="num">₦{{ number_format((float) $row['sellerCommission'], 2) }}</td>
                        <td class="num">₦{{ number_format((float) $row['paymentFee'], 2) }}</td>
                        <td class="num">₦{{ number_format((float) $row['estimatedPayout'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">No Paystack transactions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if (count($settlements) > 0)
            <h3>Synced Paystack Settlement Batches</h3>
            <table>
                <thead>
                    <tr>
                        <th>Settlement ID</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="num">Total Amount</th>
                        <th class="num">Fees</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($settlements as $batch)
                        <tr>
                            <td>{{ $batch['settlementId'] }}</td>
                            <td>{{ $batch['status'] }}</td>
                            <td>{{ $batch['settlementDate'] ?? '—' }}</td>
                            <td class="num">₦{{ number_format((float) $batch['totalAmount'], 2) }}</td>
                            <td class="num">₦{{ number_format((float) $batch['totalFees'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="muted">{{ $summary['providerSettlementNote'] }}</p>
    </main>
</body>
</html>

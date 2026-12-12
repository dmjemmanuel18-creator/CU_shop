<?php

namespace App\Console\Commands;

use App\Models\PaystackSettlement;
use App\Models\Store;
use App\Services\PaystackService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncPaystackSettlements extends Command
{
    protected $signature = 'paystack:sync-settlements {--subaccount= : Filter by a specific Paystack subaccount code}';

    protected $description = 'Sync settlement batch history from the Paystack API into local records';

    public function handle(PaystackService $paystack): int
    {
        if (! $paystack->isConfigured()) {
            $this->info('Paystack secret key is not configured; skipping settlement sync.');

            return self::SUCCESS;
        }

        $subaccountFilter = $this->option('subaccount') ? trim((string) $this->option('subaccount')) : null;
        $settlements = $paystack->listSettlements($subaccountFilter ?: null);
        $count = 0;

        foreach ($settlements as $row) {
            if (! is_array($row) || blank($row['id'] ?? null)) {
                continue;
            }

            $subaccountCode = is_array($row['subaccount'] ?? null)
                ? ($row['subaccount']['subaccount_code'] ?? null)
                : ($row['subaccount'] ?? null);

            $store = filled($subaccountCode)
                ? Store::where('paystack_subaccount_code', $subaccountCode)->first()
                : null;

            $settledDateRaw = $row['settlement_date'] ?? $row['settled_at'] ?? $row['createdAt'] ?? null;

            PaystackSettlement::updateOrCreate(
                ['paystack_settlement_id' => (string) $row['id']],
                [
                    'store_id' => $store?->id,
                    'subaccount_code' => $subaccountCode ?: null,
                    'status' => strtolower((string) ($row['status'] ?? 'pending')),
                    'currency' => strtoupper((string) ($row['currency'] ?? 'NGN')),
                    'total_amount' => round(((float) ($row['total_amount'] ?? 0)) / 100, 2),
                    'total_fees' => round(((float) ($row['total_fees'] ?? 0)) / 100, 2),
                    'total_processed' => round(((float) ($row['total_processed'] ?? 0)) / 100, 2),
                    'settlement_date' => filled($settledDateRaw) ? Carbon::parse((string) $settledDateRaw) : null,
                    'raw_payload' => $row,
                ],
            );

            $count++;
        }

        $this->info("Synced {$count} Paystack settlement(s).");

        return self::SUCCESS;
    }
}

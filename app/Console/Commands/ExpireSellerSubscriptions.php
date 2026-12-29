<?php

namespace App\Console\Commands;

use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Console\Command;

class ExpireSellerSubscriptions extends Command
{
    protected $signature = 'seller-plans:expire';

    protected $description = 'Transition overdue seller plans into a 7-day Basic grace period and lock shops after grace ends';

    public function handle(SellerSubscriptionLifecycleService $lifecycle): int
    {
        $summary = $lifecycle->processExpirations();
        if (($summary['auto_renewed'] ?? 0) > 0) {
            $this->info("Auto-renewed {$summary['auto_renewed']} subscription(s).");
        }
        $this->info("Started {$summary['grace_started']} grace period(s) and locked {$summary['shops_locked']} expired shop(s).");
        if ($summary['direct_grace_started'] > 0 || $summary['direct_reverted'] > 0) {
            $this->info("Direct Plus: started {$summary['direct_grace_started']} grace period(s) and reverted {$summary['direct_reverted']} expired account(s) to Free.");
        }
        if ($summary['verifications_expired'] > 0 || $summary['direct_verifications_expired'] > 0) {
            $this->info("Expired {$summary['verifications_expired']} shop verification(s) and {$summary['direct_verifications_expired']} direct seller verification(s).");
        }
        if ($summary['verification_reminders_sent'] > 0) {
            $this->info("Sent {$summary['verification_reminders_sent']} verification expiry reminder(s).");
        }

        return self::SUCCESS;
    }
}

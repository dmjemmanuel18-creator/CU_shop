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
        $this->info("Started {$summary['grace_started']} grace period(s) and locked {$summary['shops_locked']} expired shop(s).");

        return self::SUCCESS;
    }
}

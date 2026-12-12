<?php

namespace App\Console\Commands;

use App\Http\Controllers\SellerPlanController;
use Illuminate\Console\Command;

class ExpireSellerSubscriptions extends Command
{
    protected $signature = 'seller-plans:expire';

    protected $description = 'Deactivate seller subscriptions whose paid period has ended';

    public function handle(SellerPlanController $sellerPlans): int
    {
        $count = $sellerPlans->expireSubscriptions();
        $this->info("Deactivated {$count} expired seller subscription(s).");

        return self::SUCCESS;
    }
}

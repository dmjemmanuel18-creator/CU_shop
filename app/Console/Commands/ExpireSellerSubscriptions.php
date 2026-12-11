<?php

namespace App\Console\Commands;

use App\Http\Controllers\SellerPlanController;
use Illuminate\Console\Command;

class ExpireSellerSubscriptions extends Command
{
    protected $signature = 'seller-plans:expire';

    protected $description = 'Downgrade Pro sellers whose paid subscription period has ended';

    public function handle(SellerPlanController $sellerPlans): int
    {
        $count = $sellerPlans->expireSubscriptions();
        $this->info("Downgraded {$count} expired Pro subscription(s).");

        return self::SUCCESS;
    }
}

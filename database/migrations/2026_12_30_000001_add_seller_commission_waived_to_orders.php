<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'seller_commission_waived')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->boolean('seller_commission_waived')->default(false)->after('commission_rate');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'seller_commission_waived')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('seller_commission_waived');
            });
        }
    }
};

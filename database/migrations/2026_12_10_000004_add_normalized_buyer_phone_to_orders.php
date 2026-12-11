<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('buyer_phone_normalized', 32)->nullable()->after('buyer_phone');
            $table->index(['store_id', 'buyer_phone_normalized']);
        });

        DB::table('orders')
            ->select(['id', 'buyer_phone'])
            ->orderBy('id')
            ->chunkById(500, function ($orders): void {
                foreach ($orders as $order) {
                    $normalized = preg_replace('/\D+/', '', (string) $order->buyer_phone) ?: null;
                    DB::table('orders')->where('id', $order->id)->update([
                        'buyer_phone_normalized' => $normalized,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'buyer_phone_normalized']);
            $table->dropColumn('buyer_phone_normalized');
        });
    }
};

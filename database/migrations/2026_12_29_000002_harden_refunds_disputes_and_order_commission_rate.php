<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->makeStoreIdNullable('refund_requests');
        $this->makeStoreIdNullable('order_disputes');

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'commission_rate')) {
                $table->decimal('commission_rate', 5, 2)
                    ->nullable()
                    ->after('payment_fee');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'commission_rate')) {
                $table->dropColumn('commission_rate');
            }
        });

        $this->makeStoreIdNotNullable('refund_requests');
        $this->makeStoreIdNotNullable('order_disputes');
    }

    private function makeStoreIdNullable(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'store_id')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('store_id')->nullable()->change();
            });

            return;
        }

        try {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropForeign(['store_id']);
            });
        } catch (\Throwable) {
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->unsignedBigInteger('store_id')->nullable()->change();
            $table->foreign('store_id')->references('id')->on('stores')->nullOnDelete();
        });
    }

    private function makeStoreIdNotNullable(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'store_id')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('store_id')->nullable(false)->change();
            });

            return;
        }

        try {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropForeign(['store_id']);
            });
        } catch (\Throwable) {
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->unsignedBigInteger('store_id')->nullable(false)->change();
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });
    }
};

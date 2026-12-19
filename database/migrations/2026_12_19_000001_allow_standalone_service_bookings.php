<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_bookings')) {
            return;
        }

        Schema::table('service_bookings', function (Blueprint $table): void {
            if (! Schema::hasColumn('service_bookings', 'seller_user_id')) {
                $table->foreignId('seller_user_id')
                    ->nullable()
                    ->after('store_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            $table->foreignId('store_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('service_bookings')) {
            return;
        }

        Schema::table('service_bookings', function (Blueprint $table): void {
            if (Schema::hasColumn('service_bookings', 'seller_user_id')) {
                $table->dropConstrainedForeignId('seller_user_id');
            }
        });
    }
};

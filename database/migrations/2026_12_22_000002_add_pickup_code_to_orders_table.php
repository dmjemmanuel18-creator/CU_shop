<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'pickup_code')) {
                $table->string('pickup_code', 8)->nullable()->after('pickup_location');
            }
            if (! Schema::hasColumn('orders', 'pickup_verified_at')) {
                $table->timestamp('pickup_verified_at')->nullable()->after('pickup_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $cols = array_values(array_filter([
                Schema::hasColumn('orders', 'pickup_verified_at') ? 'pickup_verified_at' : null,
                Schema::hasColumn('orders', 'pickup_code') ? 'pickup_code' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};

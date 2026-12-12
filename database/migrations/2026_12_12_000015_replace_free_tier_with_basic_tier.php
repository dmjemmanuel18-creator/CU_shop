<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('stores')
            ->where('billing_tier', 'free')
            ->update(['billing_tier' => 'basic']);

        $vendorIdsWithStores = DB::table('stores')->select('user_id');

        DB::table('users')
            ->where('seller_tier', 'free')
            ->whereIn('id', $vendorIdsWithStores)
            ->update(['seller_tier' => 'basic']);

        DB::table('users')
            ->where('seller_tier', 'free')
            ->whereNotIn('id', $vendorIdsWithStores)
            ->update(['seller_tier' => 'none']);

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('stores', function (Blueprint $table): void {
                $table->string('billing_tier', 16)->default('basic')->change();
            });

            Schema::table('users', function (Blueprint $table): void {
                $table->string('seller_tier', 16)->default('none')->change();
            });
        }
    }

    public function down(): void
    {
        DB::table('stores')
            ->where('billing_tier', 'basic')
            ->update(['billing_tier' => 'free']);

        DB::table('users')
            ->whereIn('seller_tier', ['basic', 'none'])
            ->update(['seller_tier' => 'free']);

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('stores', function (Blueprint $table): void {
                $table->string('billing_tier', 16)->default('free')->change();
            });

            Schema::table('users', function (Blueprint $table): void {
                $table->string('seller_tier', 16)->default('free')->change();
            });
        }
    }
};

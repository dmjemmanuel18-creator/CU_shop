<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('subscription_grace_ends_at')->nullable()->after('paystack_subscription_next_payment_at');
            $table->string('previous_seller_tier', 20)->nullable()->after('seller_tier');
            $table->index('subscription_grace_ends_at');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable()->after('is_demo');
            $table->json('archived_pro_design')->nullable()->after('layout_config');
            $table->index('locked_at');
        });

        // Ensure all store products carry their store owner's user_id so they remain resolvable as individual items when a store is locked.
        DB::table('products')
            ->whereNotNull('store_id')
            ->whereNull('user_id')
            ->orderBy('id')
            ->chunkById(200, function ($products): void {
                $storeIds = collect($products)->pluck('store_id')->unique()->filter()->values()->all();
                if ($storeIds === []) {
                    return;
                }
                $owners = DB::table('stores')->whereIn('id', $storeIds)->pluck('user_id', 'id');
                foreach ($products as $product) {
                    $ownerId = $owners[$product->store_id] ?? null;
                    if ($ownerId !== null) {
                        DB::table('products')->where('id', $product->id)->update(['user_id' => $ownerId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropIndex(['locked_at']);
            $table->dropColumn(['locked_at', 'archived_pro_design']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['subscription_grace_ends_at']);
            $table->dropColumn(['subscription_grace_ends_at', 'previous_seller_tier']);
        });
    }
};

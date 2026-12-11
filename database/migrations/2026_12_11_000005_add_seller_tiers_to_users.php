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
            $table->string('seller_tier', 16)->default('free');
            $table->boolean('seller_plan_selected')->default(true);
            $table->string('paystack_subscription_code')->nullable()->unique();
            $table->string('paystack_subscription_status', 24)->nullable();
            $table->timestamp('paystack_subscription_next_payment_at')->nullable();
            $table->string('paystack_pending_plan_reference', 64)->nullable()->unique();
        });

        DB::table('users')->update(['seller_tier' => 'free', 'seller_plan_selected' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'seller_tier',
                'seller_plan_selected',
                'paystack_subscription_code',
                'paystack_subscription_status',
                'paystack_subscription_next_payment_at',
                'paystack_pending_plan_reference',
            ]);
        });
    }
};

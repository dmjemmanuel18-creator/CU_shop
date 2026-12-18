<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('direct_tier', 20)->default('free')->after('previous_seller_tier')->index();
            $table->string('direct_paystack_subscription_code')->nullable()->after('direct_tier');
            $table->string('direct_paystack_subscription_status', 30)->nullable()->after('direct_paystack_subscription_code');
            $table->timestamp('direct_paystack_subscription_next_payment_at')->nullable()->after('direct_paystack_subscription_status');
            $table->string('direct_paystack_pending_plan_reference')->nullable()->after('direct_paystack_subscription_next_payment_at')->index();
            $table->timestamp('direct_subscription_grace_ends_at')->nullable()->after('direct_paystack_pending_plan_reference')->index();
            $table->string('direct_verification_status', 20)->default('unverified')->after('direct_subscription_grace_ends_at');
            $table->text('direct_verification_note')->nullable()->after('direct_verification_status');
            $table->timestamp('direct_verified_at')->nullable()->after('direct_verification_note');
        });

        // Direct (no-shop) Plus sellers verify with the same request pipeline as shops, scoped by user_id instead of store_id.
        Schema::table('store_verification_requests', function (Blueprint $table): void {
            $table->foreignId('store_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('store_verification_requests', function (Blueprint $table): void {
            $table->foreignId('store_id')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['direct_tier']);
            $table->dropIndex(['direct_paystack_pending_plan_reference']);
            $table->dropIndex(['direct_subscription_grace_ends_at']);
            $table->dropColumn([
                'direct_tier',
                'direct_paystack_subscription_code',
                'direct_paystack_subscription_status',
                'direct_paystack_subscription_next_payment_at',
                'direct_paystack_pending_plan_reference',
                'direct_subscription_grace_ends_at',
                'direct_verification_status',
                'direct_verification_note',
                'direct_verified_at',
            ]);
        });
    }
};

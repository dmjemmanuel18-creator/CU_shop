<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'referral_discount_credits')) {
                $table->unsignedTinyInteger('referral_discount_credits')
                    ->default(0)
                    ->after('next_subscription_discount_percent');
            }
            if (! Schema::hasColumn('users', 'paystack_authorization_code')) {
                $table->text('paystack_authorization_code')
                    ->nullable()
                    ->after('paystack_pending_plan_reference');
            }
            if (! Schema::hasColumn('users', 'paystack_auto_renew')) {
                $table->boolean('paystack_auto_renew')
                    ->default(false)
                    ->after('paystack_authorization_code');
            }
            if (! Schema::hasColumn('users', 'direct_paystack_auto_renew')) {
                $table->boolean('direct_paystack_auto_renew')
                    ->default(false)
                    ->after('direct_paystack_pending_plan_reference');
            }
        });

        // Backfill referral_discount_credits for users who already earned a 50% referral discount.
        if (Schema::hasTable('referrals')) {
            $referrerIds = DB::table('referrals')
                ->where('status', 'rewarded')
                ->where('reward_type', 'subscription_50_off')
                ->distinct()
                ->pluck('referrer_id')
                ->all();

            if ($referrerIds !== []) {
                DB::table('users')
                    ->whereIn('id', $referrerIds)
                    ->where('next_subscription_discount_percent', '>=', 50)
                    ->where('referral_discount_credits', 0)
                    ->update(['referral_discount_credits' => 1]);
            }
        }

        // Mark existing active non-trial Paystack subscribers as auto-renewing.
        DB::table('users')
            ->where('paystack_subscription_status', 'active')
            ->whereNotNull('paystack_subscription_code')
            ->where('paystack_subscription_code', 'not like', 'TRIAL-%')
            ->update(['paystack_auto_renew' => true]);

        DB::table('users')
            ->where('direct_paystack_subscription_status', 'active')
            ->whereNotNull('direct_paystack_subscription_code')
            ->where('direct_paystack_subscription_code', 'not like', 'TRIAL-%')
            ->update(['direct_paystack_auto_renew' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            foreach ([
                'referral_discount_credits',
                'paystack_authorization_code',
                'paystack_auto_renew',
                'direct_paystack_auto_renew',
            ] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

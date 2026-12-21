<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('referral_code', 32)->nullable()->unique()->after('seller_slug');
            $table->foreignId('referred_by_user_id')->nullable()->after('referral_code')->constrained('users')->nullOnDelete();
            $table->timestamp('commission_free_until')->nullable()->after('referred_by_user_id');
            $table->unsignedTinyInteger('next_subscription_discount_percent')->default(0)->after('commission_free_until');
        });

        Schema::create('referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('code_used', 32);
            $table->string('status', 24)->default('pending')->index(); // pending | qualified | rewarded
            $table->string('reward_type', 40)->nullable(); // commission_free_week | subscription_50_off
            $table->string('reward_note', 255)->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referred_by_user_id');
            $table->dropUnique(['referral_code']);
            $table->dropColumn([
                'referral_code',
                'commission_free_until',
                'next_subscription_discount_percent',
            ]);
        });
    }
};

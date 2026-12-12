<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_suspended')->default(false)->after('role');
            $table->timestamp('suspended_at')->nullable()->after('is_suspended');
            $table->text('suspension_reason')->nullable()->after('suspended_at');
            $table->boolean('notify_order_updates')->default(true)->after('suspension_reason');
            $table->boolean('notify_seller_orders')->default(true)->after('notify_order_updates');
            $table->boolean('notify_low_stock')->default(true)->after('notify_seller_orders');
            $table->boolean('notify_sms')->default(false)->after('notify_low_stock');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('is_active');
            $table->text('suspension_reason')->nullable()->after('suspended_at');
            $table->text('verification_note')->nullable()->after('verification_status');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('low_stock_threshold')->default(5)->after('stock');
            $table->timestamp('low_stock_alerted_at')->nullable()->after('low_stock_threshold');
            $table->string('moderation_status')->default('approved')->after('is_active');
            $table->text('moderation_reason')->nullable()->after('moderation_status');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'low_stock_threshold',
                'low_stock_alerted_at',
                'moderation_status',
                'moderation_reason',
            ]);
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'suspended_at',
                'suspension_reason',
                'verification_note',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'is_suspended',
                'suspended_at',
                'suspension_reason',
                'notify_order_updates',
                'notify_seller_orders',
                'notify_low_stock',
                'notify_sms',
            ]);
        });
    }
};

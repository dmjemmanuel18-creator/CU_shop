<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('buyer_email')->nullable()->after('buyer_phone');
            $table->string('payment_method')->default('contact')->after('status');
            $table->string('payment_status')->default('contact_pending')->after('payment_method');
            $table->string('payment_reference')->nullable()->unique()->after('payment_status');
            $table->timestamp('paid_at')->nullable()->after('payment_reference');
            $table->timestamp('checkout_expires_at')->nullable()->index()->after('paid_at');
            $table->boolean('stock_reserved')->default(false)->after('checkout_expires_at');
            $table->string('delivery_zone')->nullable()->after('pickup_location');
            $table->decimal('delivery_fee', 10, 2)->default(0)->after('subtotal');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['payment_reference']);
            $table->dropIndex(['checkout_expires_at']);
            $table->dropColumn([
                'buyer_email',
                'payment_method',
                'payment_status',
                'payment_reference',
                'paid_at',
                'checkout_expires_at',
                'stock_reserved',
                'delivery_zone',
                'delivery_fee',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('paystack_settlements')) {
            Schema::create('paystack_settlements', function (Blueprint $table): void {
                $table->id();
                $table->string('paystack_settlement_id')->unique();
                $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
                $table->string('subaccount_code')->nullable()->index();
                $table->string('status', 30);
                $table->string('currency', 10)->default('NGN');
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->decimal('total_fees', 12, 2)->default(0);
                $table->decimal('total_processed', 12, 2)->default(0);
                $table->timestamp('settlement_date')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('paystack_chargebacks')) {
            Schema::create('paystack_chargebacks', function (Blueprint $table): void {
                $table->id();
                $table->string('paystack_dispute_id')->unique();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
                $table->string('payment_reference')->nullable()->index();
                $table->decimal('amount', 12, 2)->default(0);
                $table->string('status', 40);
                $table->string('reason')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('coupons')) {
            Schema::create('coupons', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->string('code', 40);
                $table->string('type', 20);
                $table->decimal('value', 10, 2);
                $table->decimal('min_order_amount', 10, 2)->nullable();
                $table->decimal('max_discount_amount', 10, 2)->nullable();
                $table->unsignedInteger('max_uses')->nullable();
                $table->unsignedInteger('used_count')->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['store_id', 'code']);
            });
        }

        Schema::table('stores', function (Blueprint $table): void {
            if (! Schema::hasColumn('stores', 'free_delivery_threshold')) {
                $table->decimal('free_delivery_threshold', 10, 2)->nullable()->after('delivery_zones');
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'coupon_code')) {
                $table->string('coupon_code', 40)->nullable()->after('notes');
            }
            if (! Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 10, 2)->default(0)->after('coupon_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            foreach (['discount_amount', 'coupon_code'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('stores', function (Blueprint $table): void {
            if (Schema::hasColumn('stores', 'free_delivery_threshold')) {
                $table->dropColumn('free_delivery_threshold');
            }
        });

        Schema::dropIfExists('coupons');
        Schema::dropIfExists('paystack_chargebacks');
        Schema::dropIfExists('paystack_settlements');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_images')) {
            Schema::create('product_images', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('path');
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('alt_text')->nullable();
                $table->boolean('is_primary')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cart_items')) {
            Schema::create('cart_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->timestamps();

                $table->index(['user_id', 'store_id']);
            });
        }

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'checkout_group_id')) {
                $table->string('checkout_group_id', 64)->nullable()->index()->after('order_number');
            }
        });

        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'is_service')) {
                $table->boolean('is_service')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('products', 'service_duration_minutes')) {
                $table->unsignedInteger('service_duration_minutes')->nullable()->after('is_service');
            }
            if (! Schema::hasColumn('products', 'requires_booking_slot')) {
                $table->boolean('requires_booking_slot')->default(false)->after('service_duration_minutes');
            }
        });

        if (! Schema::hasTable('service_bookings')) {
            Schema::create('service_bookings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('buyer_name', 120);
                $table->string('buyer_phone', 30);
                $table->string('buyer_email')->nullable();
                $table->date('scheduled_date');
                $table->string('time_slot', 60);
                $table->string('location_note')->nullable();
                $table->text('custom_requirements')->nullable();
                $table->string('status', 30)->default('requested')->index();
                $table->text('seller_note')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_bookings');

        Schema::table('products', function (Blueprint $table): void {
            foreach (['requires_booking_slot', 'service_duration_minutes', 'is_service'] as $column) {
                if (Schema::hasColumn('products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'checkout_group_id')) {
                $table->dropColumn('checkout_group_id');
            }
        });

        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('product_images');
    }
};

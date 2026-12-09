<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('tagline', 120)->nullable();
            $table->string('business_type')->default('products');
            $table->json('subcategories')->nullable();
            $table->string('accent_color', 7)->default('#059669');
            $table->string('banner_style')->default('emerald');
            $table->string('layout_style')->default('grid');
            $table->string('announcement_banner', 160)->nullable();
            $table->string('instagram_handle')->nullable();
            $table->string('tiktok_handle')->nullable();
            $table->string('campus_zone')->nullable();
            $table->string('pickup_location')->nullable();
            $table->json('delivery_zones')->nullable();
            $table->boolean('offers_pickup')->default(true);
            $table->boolean('offers_delivery')->default(true);
            $table->string('prep_or_delivery_time')->nullable();
            $table->json('operating_hours')->nullable();
            $table->boolean('accepts_whatsapp_orders')->default(true);
            $table->boolean('accepts_online_payment')->default(false);
            $table->string('bank_code')->nullable();
            $table->string('bank_name')->nullable();
            $table->text('account_number')->nullable();
            $table->string('account_name')->nullable();
            $table->string('paystack_subaccount_code')->nullable();
            $table->text('return_policy')->nullable();
            $table->text('order_instructions')->nullable();
            $table->string('matric_number')->nullable();
            $table->string('hall_of_residence')->nullable();
            $table->string('student_id_card_path')->nullable();
            $table->string('status')->default('active')->index();
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn([
                'tagline',
                'business_type',
                'subcategories',
                'accent_color',
                'banner_style',
                'layout_style',
                'announcement_banner',
                'instagram_handle',
                'tiktok_handle',
                'campus_zone',
                'pickup_location',
                'delivery_zones',
                'offers_pickup',
                'offers_delivery',
                'prep_or_delivery_time',
                'operating_hours',
                'accepts_whatsapp_orders',
                'accepts_online_payment',
                'bank_code',
                'bank_name',
                'account_number',
                'account_name',
                'paystack_subaccount_code',
                'return_policy',
                'order_instructions',
                'matric_number',
                'hall_of_residence',
                'student_id_card_path',
                'status',
            ]);
        });
    }
};

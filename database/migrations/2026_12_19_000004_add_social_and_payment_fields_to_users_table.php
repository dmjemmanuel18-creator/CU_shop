<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'telegram_handle')) {
                $table->string('telegram_handle', 60)->nullable()->after('whatsapp_number');
            }
            if (! Schema::hasColumn('users', 'instagram_handle')) {
                $table->string('instagram_handle', 60)->nullable()->after('telegram_handle');
            }
            if (! Schema::hasColumn('users', 'snapchat_handle')) {
                $table->string('snapchat_handle', 60)->nullable()->after('instagram_handle');
            }
            if (! Schema::hasColumn('users', 'accepts_whatsapp_orders')) {
                $table->boolean('accepts_whatsapp_orders')->default(true)->after('snapchat_handle');
            }
            if (! Schema::hasColumn('users', 'accepts_online_payment')) {
                $table->boolean('accepts_online_payment')->default(true)->after('accepts_whatsapp_orders');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            foreach (['accepts_online_payment', 'accepts_whatsapp_orders', 'snapchat_handle', 'instagram_handle', 'telegram_handle'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

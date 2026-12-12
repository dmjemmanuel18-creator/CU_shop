<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'whatsapp_number')) {
                $table->string('whatsapp_number', 30)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'telegram_chat_id')) {
                $table->string('telegram_chat_id', 64)->nullable()->after('whatsapp_number');
            }
            if (! Schema::hasColumn('users', 'notify_whatsapp')) {
                $table->boolean('notify_whatsapp')->default(true)->after('notify_sms');
            }
            if (! Schema::hasColumn('users', 'notify_telegram')) {
                $table->boolean('notify_telegram')->default(true)->after('notify_whatsapp');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            foreach (['notify_telegram', 'notify_whatsapp', 'telegram_chat_id', 'whatsapp_number'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

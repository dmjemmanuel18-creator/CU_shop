<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('whatsapp_number')->nullable()->change();
            $table->string('telegram_handle')->nullable()->after('whatsapp_number');
            $table->string('snapchat_handle')->nullable()->after('telegram_handle');
        });
    }

    public function down(): void
    {
        DB::table('stores')->whereNull('whatsapp_number')->update(['whatsapp_number' => '']);

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['telegram_handle', 'snapchat_handle']);
            $table->string('whatsapp_number')->nullable(false)->change();
        });
    }
};

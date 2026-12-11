<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('background_color', 7)->default('#F8FAFC');
            $table->string('surface_color', 7)->default('#FFFFFF');
            $table->string('text_color', 7)->default('#0F172A');
            $table->string('muted_text_color', 7)->default('#64748B');
            $table->string('border_color', 7)->default('#E2E8F0');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['background_color', 'surface_color', 'text_color', 'muted_text_color', 'border_color']);
        });
    }
};
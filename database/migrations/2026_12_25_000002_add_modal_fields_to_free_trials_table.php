<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('free_trials', function (Blueprint $table) {
            $table->string('modal_badge', 80)->nullable()->after('description');
            $table->string('modal_headline', 160)->nullable()->after('modal_badge');
            $table->string('modal_cta_label', 80)->nullable()->after('modal_headline');
            $table->string('modal_footer_note', 200)->nullable()->after('modal_cta_label');
        });
    }

    public function down(): void
    {
        Schema::table('free_trials', function (Blueprint $table) {
            $table->dropColumn([
                'modal_badge',
                'modal_headline',
                'modal_cta_label',
                'modal_footer_note',
            ]);
        });
    }
};

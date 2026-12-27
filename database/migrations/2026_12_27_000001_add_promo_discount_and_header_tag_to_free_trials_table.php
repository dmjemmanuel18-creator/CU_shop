<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('free_trials', function (Blueprint $table) {
            $table->unsignedTinyInteger('discount_percentage')->default(100)->after('plan_key');
            $table->string('header_tag_label', 60)->nullable()->after('modal_footer_note');
        });

        Schema::table('free_trial_redemptions', function (Blueprint $table) {
            $table->unsignedTinyInteger('discount_percentage')->default(100)->after('plan_key');
        });
    }

    public function down(): void
    {
        Schema::table('free_trials', function (Blueprint $table) {
            $table->dropColumn(['discount_percentage', 'header_tag_label']);
        });

        Schema::table('free_trial_redemptions', function (Blueprint $table) {
            $table->dropColumn('discount_percentage');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('free_trials', function (Blueprint $table) {
            $table->json('applicable_plans')->nullable()->after('plan_key');
        });

        DB::table('free_trials')
            ->whereNull('applicable_plans')
            ->get(['id', 'plan_key'])
            ->each(function ($row): void {
                DB::table('free_trials')
                    ->where('id', $row->id)
                    ->update(['applicable_plans' => json_encode([$row->plan_key])]);
            });
    }

    public function down(): void
    {
        Schema::table('free_trials', function (Blueprint $table) {
            $table->dropColumn('applicable_plans');
        });
    }
};

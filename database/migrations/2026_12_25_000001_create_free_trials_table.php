<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('free_trials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('plan_key', 32); // basic, pro, direct_plus
            $table->string('target_type', 20)->default('campaign'); // user, campaign
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 40)->nullable()->unique();
            $table->string('eligibility', 24)->default('all'); // all, customers, existing_vendors
            $table->unsignedInteger('duration_value')->default(7);
            $table->string('duration_unit', 16)->default('days'); // hours, days, weeks, months
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->string('status', 20)->default('active'); // scheduled, active, paused, ended, expired
            $table->boolean('auto_apply_on_signup')->default(false);
            $table->boolean('notify_user')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['plan_key', 'status']);
            $table->index(['target_type', 'status']);
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('free_trial_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('free_trial_id')->constrained('free_trials')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('plan_key', 32);
            $table->timestamp('started_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('active'); // active, expired, revoked
            $table->timestamps();

            $table->unique(['free_trial_id', 'user_id']);
            $table->index(['user_id', 'status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('free_trial_redemptions');
        Schema::dropIfExists('free_trials');
    }
};

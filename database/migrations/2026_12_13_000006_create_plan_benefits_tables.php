<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plan_benefits')) {
            Schema::create('plan_benefits', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 64)->unique();
                $table->string('name', 120);
                $table->string('description', 500)->nullable();
                $table->string('value_type', 20)->default('boolean');
                $table->string('free_value', 120)->nullable();
                $table->string('paid_value', 120)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_customized')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_benefit_overrides')) {
            Schema::create('store_benefit_overrides', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('plan_benefit_id')->constrained('plan_benefits')->cascadeOnDelete();
                $table->string('value', 120);
                $table->string('note', 500)->nullable();
                $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->unique(['store_id', 'plan_benefit_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_benefit_overrides');
        Schema::dropIfExists('plan_benefits');
    }
};

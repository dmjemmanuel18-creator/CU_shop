<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_alerts')) {
            return;
        }

        Schema::create('stock_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 255);
            $table->timestamp('notified_at')->nullable()->index();
            $table->timestamps();

            $table->index(['product_id', 'product_variant_id', 'notified_at'], 'stock_alerts_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
    }
};

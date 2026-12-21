<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('promo_price', 10, 2)->nullable()->after('price');
            $table->timestamp('promo_starts_at')->nullable()->after('promo_tag');
            $table->timestamp('promo_ends_at')->nullable()->after('promo_starts_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['promo_ends_at']);
            $table->dropColumn(['promo_price', 'promo_starts_at', 'promo_ends_at']);
        });
    }
};

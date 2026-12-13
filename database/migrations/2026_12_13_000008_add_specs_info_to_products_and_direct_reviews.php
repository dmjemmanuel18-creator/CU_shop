<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->json('specifications')->nullable()->after('description');
            $table->text('useful_info')->nullable()->after('specifications');
        });

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('reviews', function (Blueprint $table): void {
                $table->unsignedBigInteger('order_id')->nullable()->change();
            });
        } else {
            Schema::table('reviews', function (Blueprint $table): void {
                $table->dropForeign(['order_id']);
            });
            Schema::table('reviews', function (Blueprint $table): void {
                $table->unsignedBigInteger('order_id')->nullable()->change();
                $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('reviews', function (Blueprint $table): void {
                $table->dropForeign(['order_id']);
                $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            });
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['specifications', 'useful_info']);
        });
    }
};

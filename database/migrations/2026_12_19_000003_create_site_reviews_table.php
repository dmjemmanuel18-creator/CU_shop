<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_reviews')) {
            return;
        }

        Schema::create('site_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reviewer_name', 120)->default('Anonymous');
            $table->string('reviewer_email', 255)->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('message');
            $table->string('page_url', 255)->nullable();
            $table->string('status', 30)->default('published');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_reviews');
    }
};

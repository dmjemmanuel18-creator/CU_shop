<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_section_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('section_key', 48);
            $table->timestamp('last_viewed_at');
            $table->timestamps();

            $table->unique(['user_id', 'section_key']);
        });

        Schema::table('site_reviews', function (Blueprint $table) {
            $table->text('admin_reply')->nullable()->after('status');
            $table->foreignId('replied_by')->nullable()->after('admin_reply')->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable()->after('replied_by');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->text('admin_reply')->nullable()->after('seller_replied_at');
            $table->foreignId('admin_replied_by')->nullable()->after('admin_reply')->constrained('users')->nullOnDelete();
            $table->timestamp('admin_replied_at')->nullable()->after('admin_replied_by');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_replied_by');
            $table->dropColumn(['admin_reply', 'admin_replied_at']);
        });

        Schema::table('site_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replied_by');
            $table->dropColumn(['admin_reply', 'replied_at']);
        });

        Schema::dropIfExists('admin_section_views');
    }
};

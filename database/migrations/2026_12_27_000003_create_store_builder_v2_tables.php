<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            if (! Schema::hasColumn('stores', 'builder_version')) {
                $table->unsignedTinyInteger('builder_version')->default(1)->after('layout_style');
            }
            if (! Schema::hasColumn('stores', 'color_preset')) {
                $table->string('color_preset', 40)->nullable()->after('builder_version');
            }
            if (! Schema::hasColumn('stores', 'heading_font')) {
                $table->string('heading_font', 60)->nullable()->after('border_color');
            }
            if (! Schema::hasColumn('stores', 'body_font')) {
                $table->string('body_font', 60)->nullable()->after('heading_font');
            }
            if (! Schema::hasColumn('stores', 'draft_theme_config')) {
                $table->longText('draft_theme_config')->nullable()->after('layout_config');
            }
            if (! Schema::hasColumn('stores', 'published_theme_config')) {
                $table->longText('published_theme_config')->nullable()->after('draft_theme_config');
            }
            if (! Schema::hasColumn('stores', 'builder_draft_saved_at')) {
                $table->timestamp('builder_draft_saved_at')->nullable()->after('published_theme_config');
            }
            if (! Schema::hasColumn('stores', 'builder_published_at')) {
                $table->timestamp('builder_published_at')->nullable()->after('builder_draft_saved_at');
            }
        });

        if (! Schema::hasTable('store_pages')) {
            Schema::create('store_pages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->string('title', 100);
                $table->string('slug', 60);
                $table->boolean('is_home')->default(false);
                $table->boolean('show_in_nav')->default(true);
                $table->unsignedSmallInteger('nav_order')->default(0);
                $table->string('seo_title', 120)->nullable();
                $table->string('seo_description', 260)->nullable();
                $table->longText('draft_tree')->nullable();
                $table->longText('published_tree')->nullable();
                $table->boolean('is_published')->default(false);
                $table->timestamps();

                $table->unique(['store_id', 'slug']);
                $table->index(['store_id', 'is_home']);
            });
        }

        if (! Schema::hasTable('store_design_revisions')) {
            Schema::create('store_design_revisions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('label', 120)->nullable();
                $table->longText('theme_snapshot');
                $table->longText('pages_snapshot');
                $table->boolean('is_published')->default(false);
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('store_media_assets')) {
            Schema::create('store_media_assets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->string('path', 255);
                $table->string('filename', 160);
                $table->string('folder', 40)->default('general');
                $table->string('mime_type', 60)->default('image/webp');
                $table->unsignedInteger('size_bytes')->default(0);
                $table->unsignedSmallInteger('width')->nullable();
                $table->unsignedSmallInteger('height')->nullable();
                $table->unsignedTinyInteger('focal_x')->default(50);
                $table->unsignedTinyInteger('focal_y')->default(50);
                $table->string('alt_text', 180)->nullable();
                $table->timestamps();

                $table->index(['store_id', 'folder']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_media_assets');
        Schema::dropIfExists('store_design_revisions');
        Schema::dropIfExists('store_pages');

        Schema::table('stores', function (Blueprint $table): void {
            foreach ([
                'builder_published_at',
                'builder_draft_saved_at',
                'published_theme_config',
                'draft_theme_config',
                'body_font',
                'heading_font',
                'color_preset',
                'builder_version',
            ] as $column) {
                if (Schema::hasColumn('stores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

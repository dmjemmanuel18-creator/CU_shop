<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('category_artworks')
            ->where('category', 'Hostel & Essentials')
            ->update(['image_path' => 'images/category-icons/hostel-essentials.webp']);
    }

    public function down(): void
    {
        DB::table('category_artworks')
            ->where('category', 'Hostel & Essentials')
            ->update(['image_path' => 'images/category-icons/dorm-essentials.webp']);
    }
};

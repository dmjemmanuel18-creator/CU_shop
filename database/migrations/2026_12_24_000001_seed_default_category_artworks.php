<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $artworks = [
            'All finds' => 'images/category-icons/all-products.webp',
            'All shops' => 'images/category-icons/all-shops.webp',
            'Apparel' => 'images/category-icons/apparel.webp',
            'Food & Snacks' => 'images/category-icons/food-snacks.webp',
            'Tech & Gadgets' => 'images/category-icons/tech-gadgets.webp',
            'Books & Study' => 'images/category-icons/books-study.webp',
            'Beauty & Care' => 'images/category-icons/beauty-care.webp',
            'Hostel & Essentials' => 'images/category-icons/hostel-essentials.webp',
            'Campus Services' => 'images/category-icons/campus-services.webp',
        ];

        foreach ($artworks as $category => $imagePath) {
            DB::table('category_artworks')->updateOrInsert(
                ['category' => $category],
                [
                    'image_path' => $imagePath,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        // Keep category artwork records on rollback to avoid removing admin-customized icons.
    }
};

<?php

namespace Database\Seeders;

use App\Models\CategoryArtwork;
use Illuminate\Database\Seeder;

class CategoryArtworkSeeder extends Seeder
{
    public function run(): void
    {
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
            CategoryArtwork::updateOrCreate(
                ['category' => $category],
                ['image_path' => $imagePath],
            );
        }
    }
}

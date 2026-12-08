<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $stores = Store::pluck('id', 'slug');

        $products = [
            [
                'store_slug' => 'cu-tees',
                'name' => 'CU Crest Heavyweight Hoodie',
                'slug' => 'cu-crest-heavyweight-hoodie',
                'description' => 'Fleece-lined navy pullover hoodie with embroidered CU crest.',
                'price' => 49.99,
                'stock' => 35,
                'is_active' => true,
            ],
            [
                'store_slug' => 'cu-tees',
                'name' => 'CU Varsity Cotton Tee',
                'slug' => 'cu-varsity-cotton-tee',
                'description' => '100% combed cotton t-shirt with screen-printed campus lettering.',
                'price' => 22.50,
                'stock' => 60,
                'is_active' => true,
            ],
            [
                'store_slug' => 'cu-tees',
                'name' => 'CU Embroidered Dad Cap',
                'slug' => 'cu-embroidered-dad-cap',
                'description' => 'Adjustable cotton twill cap with stitched university monogram.',
                'price' => 18.00,
                'stock' => 42,
                'is_active' => true,
            ],
            [
                'store_slug' => 'study-press',
                'name' => 'Hardcover Dotted Lab Notebook',
                'slug' => 'hardcover-dotted-lab-notebook',
                'description' => '192-page 120gsm dotted notebook with lay-flat binding.',
                'price' => 14.00,
                'stock' => 80,
                'is_active' => true,
            ],
            [
                'store_slug' => 'study-press',
                'name' => 'Engineering Graph Pad (3-Pack)',
                'slug' => 'engineering-graph-pad-3-pack',
                'description' => 'Three 100-sheet green-tint 5x5 engineering computation pads.',
                'price' => 12.75,
                'stock' => 70,
                'is_active' => true,
            ],
            [
                'store_slug' => 'byte-hub',
                'name' => '6-in-1 USB-C Campus Hub',
                'slug' => '6-in-1-usb-c-campus-hub',
                'description' => 'Compact aluminum USB-C adapter with HDMI, SD, and 100W PD.',
                'price' => 34.99,
                'stock' => 20,
                'is_active' => true,
            ],
            [
                'store_slug' => 'byte-hub',
                'name' => 'Braided 100W USB-C Cable (2m)',
                'slug' => 'braided-100w-usb-c-cable-2m',
                'description' => 'Extra-long fast charging cable for lecture hall outlets.',
                'price' => 11.99,
                'stock' => 55,
                'is_active' => true,
            ],
            [
                'store_slug' => 'late-night-bites',
                'name' => 'Finals Week Cold Brew 4-Pack',
                'slug' => 'finals-week-cold-brew-4-pack',
                'description' => 'Smooth house-steeped cold brew bottles delivered chilled.',
                'price' => 16.50,
                'stock' => 25,
                'is_active' => true,
            ],
            [
                'store_slug' => 'late-night-bites',
                'name' => 'Study Fuel Protein Snack Box',
                'slug' => 'study-fuel-protein-snack-box',
                'description' => 'Assorted trail mix, dark chocolate bites, and oat bars.',
                'price' => 13.00,
                'stock' => 30,
                'is_active' => true,
            ],
        ];

        foreach ($products as $product) {
            $storeId = $stores[$product['store_slug']];
            unset($product['store_slug']);

            Product::updateOrCreate(
                [
                    'store_id' => $storeId,
                    'slug' => $product['slug'],
                ],
                array_merge($product, [
                    'store_id' => $storeId,
                ])
            );
        }
    }
}

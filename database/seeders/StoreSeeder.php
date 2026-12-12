<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        $maya = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $daniel = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $sofia = User::where('email', 'sofia.alvarez@cushop.edu')->firstOrFail();

        $stores = [
            [
                'user_id' => $maya->id,
                'name' => 'CU Tees & Hoodies',
                'slug' => 'cu-tees',
                'bio' => 'Student-designed varsity hoodies, tees, and embroidered caps. Same-day Student Union pickup.',
                'whatsapp_number' => '+2348035550142',
                'category' => 'Apparel',
                'billing_tier' => 'basic',
                'verification_status' => 'verified',
                'is_active' => true,
            ],
            [
                'user_id' => $maya->id,
                'name' => 'Study Press',
                'slug' => 'study-press',
                'bio' => 'Dotted lab notebooks, engineering graph pads, and exam prep bundles printed on campus.',
                'whatsapp_number' => '+2348035550142',
                'category' => 'Books & Study',
                'billing_tier' => 'basic',
                'verification_status' => 'verified',
                'is_active' => true,
            ],
            [
                'user_id' => $daniel->id,
                'name' => 'ByteHub Campus Tech',
                'slug' => 'byte-hub',
                'bio' => 'USB-C hubs, braided fast-charge cables, laptop stands, and hostel desk gear.',
                'whatsapp_number' => '+2348028928901',
                'category' => 'Tech & Gadgets',
                'billing_tier' => 'basic',
                'verification_status' => 'verified',
                'is_active' => true,
            ],
            [
                'user_id' => $sofia->id,
                'name' => 'Late Night Bites',
                'slug' => 'late-night-bites',
                'bio' => 'Cold-brew bottles, protein snack boxes, and midnight study fuel delivered to North & South Halls.',
                'whatsapp_number' => '+2348031531531',
                'category' => 'Food & Snacks',
                'billing_tier' => 'basic',
                'verification_status' => 'pending',
                'is_active' => true,
            ],
        ];

        foreach ($stores as $store) {
            Store::updateOrCreate(
                ['slug' => $store['slug']],
                $store
            );
        }
    }
}

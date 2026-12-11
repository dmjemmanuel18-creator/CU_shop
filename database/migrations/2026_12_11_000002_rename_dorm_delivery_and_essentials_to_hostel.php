<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')->where('fulfillment_type', 'dorm_delivery')->update(['fulfillment_type' => 'hostel_delivery']);
        DB::table('stores')->where('category', 'Dorm & Essentials')->update(['category' => 'Hostel & Essentials']);
        DB::table('category_artworks')->where('category', 'Dorm & Essentials')->update(['category' => 'Hostel & Essentials']);
        DB::table('stores')
            ->where('slug', 'byte-hub')
            ->where('bio', 'USB-C hubs, braided fast-charge cables, laptop stands, and dorm desk gear.')
            ->update(['bio' => 'USB-C hubs, braided fast-charge cables, laptop stands, and hostel desk gear.']);
    }

    public function down(): void
    {
        DB::table('orders')->where('fulfillment_type', 'hostel_delivery')->update(['fulfillment_type' => 'dorm_delivery']);
        DB::table('stores')->where('category', 'Hostel & Essentials')->update(['category' => 'Dorm & Essentials']);
        DB::table('category_artworks')->where('category', 'Hostel & Essentials')->update(['category' => 'Dorm & Essentials']);
        DB::table('stores')
            ->where('slug', 'byte-hub')
            ->where('bio', 'USB-C hubs, braided fast-charge cables, laptop stands, and hostel desk gear.')
            ->update(['bio' => 'USB-C hubs, braided fast-charge cables, laptop stands, and dorm desk gear.']);
    }
};

<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminDemoStoreService
{
    public function ensureFor(User $admin): Store
    {
        $existing = Store::query()
            ->where('user_id', $admin->id)
            ->where('is_demo', true)
            ->first();

        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($admin): Store {
            $baseSlug = 'admin-demo-store';
            $slug = $baseSlug;
            $suffix = $admin->id;
            while (Store::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $store = Store::create([
                'user_id' => $admin->id,
                'name' => 'Admin Demo Store',
                'slug' => $slug,
                'tagline' => 'Internal sandbox storefront for testing Seller Admin features',
                'bio' => 'This demo store is hidden from public marketplace pages, search results, and non-admin visitors. Use it to test products, variants, coupons, bookings, and the Pro Store Editor safely.',
                'whatsapp_number' => '+2348000000000',
                'category' => Store::CATEGORIES[0],
                'business_type' => 'hybrid',
                'subcategories' => ['Campus Merch', 'Snacks', 'Services'],
                'banner_style' => 'emerald',
                'accent_color' => '#087451',
                'background_color' => '#f8faf8',
                'surface_color' => '#ffffff',
                'text_color' => '#102b25',
                'muted_text_color' => '#55645c',
                'border_color' => '#dde5df',
                'layout_style' => 'grid',
                'announcement_banner' => 'Demo preview — visible only to Platform Admins.',
                'campus_zone' => Store::CAMPUS_ZONES[0],
                'pickup_location' => 'Daniel Hall Courtyard (Demo)',
                'delivery_zones' => [
                    ['name' => 'Daniel Hall', 'fee' => 300],
                    ['name' => 'Peter Hall', 'fee' => 300],
                    ['name' => 'Lydia Hall', 'fee' => 400],
                ],
                'free_delivery_threshold' => 10000,
                'offers_pickup' => true,
                'offers_delivery' => true,
                'prep_or_delivery_time' => Store::PREP_TIMES[0],
                'accepts_whatsapp_orders' => true,
                'accepts_online_payment' => false,
                'status' => 'active',
                'billing_tier' => 'paid',
                'verification_status' => 'verified',
                'is_active' => true,
                'is_demo' => true,
            ]);

            $merch = Product::create([
                'store_id' => $store->id,
                'user_id' => $admin->id,
                'name' => 'Demo Campus Hoodie',
                'slug' => 'demo-campus-hoodie-' . Str::lower(Str::random(5)),
                'description' => 'Sample physical product with size/color variants for testing catalog, inventory, and store editor previews.',
                'specifications' => [
                    ['label' => 'Material', 'value' => '100% Cotton Fleece'],
                    ['label' => 'Fit', 'value' => 'Relaxed Unisex'],
                ],
                'useful_info' => 'Sample product created for admin sandbox testing.',
                'subcategory' => 'Campus Merch',
                'promo_tag' => 'Demo',
                'price' => 14500,
                'stock' => 12,
                'low_stock_threshold' => 3,
                'is_active' => true,
                'moderation_status' => 'approved',
            ]);

            ProductVariant::create([
                'product_id' => $merch->id,
                'name' => 'Forest Green / M',
                'size' => 'M',
                'color' => 'Forest Green',
                'price' => 14500,
                'stock' => 7,
                'low_stock_threshold' => 2,
                'is_active' => true,
            ]);

            ProductVariant::create([
                'product_id' => $merch->id,
                'name' => 'Charcoal / L',
                'size' => 'L',
                'color' => 'Charcoal',
                'price' => 15000,
                'stock' => 5,
                'low_stock_threshold' => 2,
                'is_active' => true,
            ]);

            Product::create([
                'store_id' => $store->id,
                'user_id' => $admin->id,
                'name' => 'Demo Study Snack Box',
                'slug' => 'demo-study-snack-box-' . Str::lower(Str::random(5)),
                'description' => 'Sample low-stock item for testing inventory alerts and quick product edits.',
                'subcategory' => 'Snacks',
                'price' => 3500,
                'stock' => 2,
                'low_stock_threshold' => 5,
                'is_active' => true,
                'moderation_status' => 'approved',
            ]);

            Product::create([
                'store_id' => $store->id,
                'user_id' => $admin->id,
                'name' => 'Demo Tech Setup Session',
                'slug' => 'demo-tech-setup-session-' . Str::lower(Str::random(5)),
                'description' => 'Sample bookable campus service for testing service bookings and time slots.',
                'subcategory' => 'Services',
                'price' => 5000,
                'stock' => 10,
                'low_stock_threshold' => 2,
                'is_service' => true,
                'service_duration_minutes' => 45,
                'requires_booking_slot' => true,
                'is_active' => true,
                'moderation_status' => 'approved',
            ]);

            return $store;
        });
    }
}

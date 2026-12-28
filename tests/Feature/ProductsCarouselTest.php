<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductsCarouselTest extends TestCase
{
    use RefreshDatabase;

    private function makeVendorAndStore(string $category = 'Apparel', string $billingTier = 'paid'): Store
    {
        $vendor = User::create([
            'name' => 'Vendor ' . Str::random(5),
            'email' => 'vendor-' . Str::random(8) . '@cushop.edu',
            'role' => 'vendor',
            'password' => Hash::make('password123'),
        ]);
        $vendor->forceFill(['email_verified_at' => now()])->save();

        return Store::create([
            'user_id' => $vendor->id,
            'name' => 'Store ' . Str::random(5),
            'slug' => 'store-' . Str::lower(Str::random(7)),
            'category' => $category,
            'billing_tier' => $billingTier,
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function makeProduct(Store $store, array $overrides = []): Product
    {
        $name = (string) ($overrides['name'] ?? ('Product ' . Str::random(5)));

        return Product::create(array_merge([
            'store_id' => $store->id,
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::lower(Str::random(5)),
            'description' => 'Quality campus product.',
            'price' => 10000,
            'stock' => 10,
            'is_active' => true,
            'moderation_status' => 'approved',
        ], $overrides));
    }

    public function test_carousel_returns_zero_items_when_no_products_exist(): void
    {
        $response = $this->getJson('/stores');

        $response->assertOk()
            ->assertJsonCount(0, 'carouselProducts');
    }

    public function test_carousel_returns_exact_product_count_up_to_five_and_prioritizes_highest_discount(): void
    {
        $apparelStore = $this->makeVendorAndStore('Apparel');
        $techStore = $this->makeVendorAndStore('Tech & Gadgets');
        $foodStore = $this->makeVendorAndStore('Food & Snacks');

        $regular = $this->makeProduct($apparelStore, [
            'name' => 'Regular Hoodie',
            'price' => 15000,
        ]);

        $smallDiscount = $this->makeProduct($foodStore, [
            'name' => 'Snack Box',
            'price' => 10000,
            'promo_price' => 8500,
            'promo_tag' => 'Weekend Bite',
            'promo_starts_at' => now()->subHour(),
            'promo_ends_at' => now()->addDays(2),
        ]);

        $bigDiscount = $this->makeProduct($techStore, [
            'name' => 'USB-C Hub',
            'price' => 20000,
            'promo_price' => 12000,
            'promo_tag' => 'Flash Sale',
            'promo_starts_at' => now()->subHour(),
            'promo_ends_at' => now()->addDays(2),
        ]);

        $response = $this->getJson('/stores');

        $response->assertOk()
            ->assertJsonCount(3, 'carouselProducts');

        $carousel = $response->json('carouselProducts');

        $this->assertSame([$bigDiscount->id, $smallDiscount->id, $regular->id], array_column($carousel, 'id'));
        $this->assertTrue($carousel[0]['hasDiscount']);
        $this->assertSame(40, $carousel[0]['discountPercent']);
        $this->assertSame(8000, (int) $carousel[0]['savingsAmount']);
        $this->assertSame('Tech & Gadgets', $carousel[0]['category']);

        $this->assertTrue($carousel[1]['hasDiscount']);
        $this->assertSame(15, $carousel[1]['discountPercent']);
        $this->assertSame('Food & Snacks', $carousel[1]['category']);

        $this->assertFalse($carousel[2]['hasDiscount']);
        $this->assertSame(0, $carousel[2]['discountPercent']);
        $this->assertSame('Apparel', $carousel[2]['category']);
    }

    public function test_carousel_caps_at_five_items_and_ignores_expired_discounts(): void
    {
        $store = $this->makeVendorAndStore('Hostel & Essentials');

        $expiredPromo = $this->makeProduct($store, [
            'name' => 'Expired Deal Lamp',
            'price' => 10000,
            'promo_price' => 5000,
            'promo_starts_at' => now()->subDays(5),
            'promo_ends_at' => now()->subDay(),
        ]);

        $activeDiscount = $this->makeProduct($store, [
            'name' => 'Active Deal Fan',
            'price' => 20000,
            'promo_price' => 14000,
            'promo_starts_at' => now()->subHour(),
            'promo_ends_at' => now()->addDays(3),
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $this->makeProduct($store, [
                'name' => "Regular Item {$i}",
                'price' => 5000 + ($i * 500),
            ]);
        }

        $response = $this->getJson('/stores');

        $response->assertOk()
            ->assertJsonCount(5, 'carouselProducts');

        $carousel = $response->json('carouselProducts');

        $this->assertSame($activeDiscount->id, $carousel[0]['id']);
        $this->assertTrue($carousel[0]['hasDiscount']);
        $this->assertSame(30, $carousel[0]['discountPercent']);

        foreach ($carousel as $item) {
            if ($item['id'] === $expiredPromo->id) {
                $this->assertFalse($item['hasDiscount']);
            }
        }
    }

    public function test_carousel_respects_selected_category_filter(): void
    {
        $techStore = $this->makeVendorAndStore('Tech & Gadgets');
        $careStore = $this->makeVendorAndStore('Beauty & Care');

        $techProduct = $this->makeProduct($techStore, [
            'name' => 'Wireless Mouse',
            'price' => 9000,
            'promo_price' => 7200,
        ]);

        $this->makeProduct($careStore, [
            'name' => 'Shea Butter Balm',
            'price' => 4500,
        ]);

        $techResponse = $this->getJson('/stores?category=' . urlencode('Tech & Gadgets'));
        $techResponse->assertOk()
            ->assertJsonCount(1, 'carouselProducts');
        $this->assertSame($techProduct->id, $techResponse->json('carouselProducts.0.id'));

        $emptyCategoryResponse = $this->getJson('/stores?category=' . urlencode('Books & Study'));
        $emptyCategoryResponse->assertOk()
            ->assertJsonCount(0, 'carouselProducts');
    }
}

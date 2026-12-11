<?php

namespace Tests\Feature;

use App\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_returns_featured_campus_stores_json(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->getJson('/')
            ->assertOk()
            ->assertJsonPath('app', config('app.name'))
            ->assertJsonFragment(['slug' => 'cu-tees']);
    }

    public function test_homepage_prioritizes_pro_shops_and_products_with_random_selection(): void
    {
        $this->seed(DatabaseSeeder::class);

        $proStore = Store::where('slug', 'byte-hub')->firstOrFail();
        $proStore->update(['billing_tier' => 'paid']);

        $proProductCount = $proStore->products()->where('is_active', true)->count();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing')
                ->where('featuredStores.0.slug', 'byte-hub')
                ->where('featuredStores.0.billingTier', 'paid')
                ->has('featuredProducts', 4)
                ->where('featuredProducts', function ($products) use ($proProductCount): bool {
                    $items = collect($products);
                    $expectedProSlots = min(4, $proProductCount);

                    return $items->take($expectedProSlots)->every(fn ($product) => $product['store']['billingTier'] === 'paid');
                }));
    }
}

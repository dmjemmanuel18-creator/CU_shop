<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomepageTest extends TestCase
{
    public function test_homepage_displays_the_campus_shop_and_sample_catalog(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Campus essentials')
            ->assertSee('The daily notebook')
            ->assertSee('Campus crewneck')
            ->assertSee('Morning mug')
            ->assertSee('Study session kit')
            ->assertSee('data-filter', false)
            ->assertSee('data-add-to-cart', false);
    }
}

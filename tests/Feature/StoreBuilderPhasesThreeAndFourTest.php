<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Store;
use App\Models\StorePage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreBuilderPhasesThreeAndFourTest extends TestCase
{
    use RefreshDatabase;

    private function makeSellerWithStore(string $tier = 'paid', array $storeOverrides = []): array
    {
        $user = User::create([
            'name' => 'Phase34 Seller ' . Str::random(4),
            'email' => 'phase34-' . Str::random(8) . '@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => $tier,
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => Hash::make('password123'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $store = Store::create(array_merge([
            'user_id' => $user->id,
            'name' => 'DropLab ' . Str::random(4),
            'slug' => 'droplab-' . Str::lower(Str::random(7)),
            'category' => 'Fashion',
            'billing_tier' => $tier,
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
        ], $storeOverrides));

        return [$user->fresh(), $store->fresh()];
    }

    public function test_phase_three_smart_query_commerce_and_rich_media_blocks_validate_publish_and_hydrate_coupons(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        // Active coupon should appear in activeCoupons; expired coupon should not
        Coupon::create([
            'store_id' => $proStore->id,
            'code' => 'DROP20',
            'type' => 'percentage',
            'value' => 20,
            'min_order_amount' => 4000,
            'expires_at' => now()->addDays(5),
            'is_active' => true,
        ]);
        Coupon::create([
            'store_id' => $proStore->id,
            'code' => 'EXPIRED50',
            'type' => 'percentage',
            'value' => 50,
            'expires_at' => now()->subDay(),
            'is_active' => true,
        ]);

        // Initialize builder home page
        $this->actingAs($proUser)
            ->get("/seller-admin/design?store={$proStore->slug}")
            ->assertOk();

        // Build a tree containing all 12 Phase 3 blocks (using product_showcase instead of legacy catalog to satisfy Home product guard)
        $phase3Tree = [
            'version' => 2,
            'nodes' => [
                [
                    'id' => 'blk_marquee',
                    'type' => 'marquee',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'marqueeItems' => ['NEW CAMPUS DROP', 'SAME-DAY PICKUP'],
                        'separator' => '✦',
                        'speed' => 24,
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_hero_carousel',
                    'type' => 'hero_carousel',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'mode' => 'smart_products',
                        'smartQuery' => 'promo_priority',
                        'maxSlides' => 5,
                        'autoplay' => true,
                        'eyebrow' => 'Top Campus Deals',
                        'buttonLabel' => 'Shop Deal Now',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_trust',
                    'type' => 'trust_bar',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'items' => [
                            ['id' => 't1', 'icon' => 'shield', 'title' => 'Verified CU Seller', 'text' => 'Student ID checked'],
                            ['id' => 't2', 'icon' => 'truck', 'title' => 'Hall Delivery', 'text' => 'Under 45 mins'],
                        ],
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_countdown',
                    'type' => 'flash_countdown',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'eyebrow' => 'Weekend Flash Sale',
                        'heading' => '20% Off Ends Sunday',
                        'targetDate' => now()->addDays(3)->format('Y-m-d\TH:i'),
                        'buttonLabel' => 'Claim Discount',
                        'buttonUrl' => '#shopfront-products',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_coupons',
                    'type' => 'coupon_bar',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'mode' => 'auto',
                        'eyebrow' => 'Student Vouchers',
                        'heading' => 'Tap to copy coupon',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_showcase',
                    'type' => 'product_showcase',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'displayMode' => 'carousel',
                        'smartQuery' => 'promo_priority',
                        'limit' => 6,
                        'eyebrow' => 'Smart Picks',
                        'heading' => 'Discounted & Featured',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_spotlight',
                    'type' => 'product_spotlight',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'smartQuery' => 'on_promo',
                        'eyebrow' => 'Drop of the Week',
                        'buttonLabel' => 'Add to Bag',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_menu',
                    'type' => 'menu_board',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'smartQuery' => 'in_stock',
                        'limit' => 12,
                        'showAddButton' => true,
                        'heading' => 'Quick Menu',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_tiles',
                    'type' => 'category_tiles',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'mode' => 'auto',
                        'heading' => 'Shop by Category',
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_lookbook',
                    'type' => 'lookbook_gallery',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'displayMode' => 'masonry',
                        'columns' => 3,
                        'heading' => 'Campus Lookbook',
                        'images' => [],
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_ba',
                    'type' => 'before_after',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'heading' => 'Sneaker Clean Results',
                        'beforeLabel' => 'Before',
                        'afterLabel' => 'After',
                        'initialPosition' => 45,
                    ],
                    'style' => ['base' => []],
                ],
                [
                    'id' => 'blk_reviews',
                    'type' => 'reviews_showcase',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'displayMode' => 'carousel',
                        'limit' => 6,
                        'heading' => 'Verified Student Reviews',
                    ],
                    'style' => ['base' => []],
                ],
            ],
            'stickers' => [],
        ];

        $customChromeTheme = [
            'accentColor' => '#E11D48',
            'backgroundColor' => '#09090B',
            'surfaceColor' => '#18181B',
            'textColor' => '#FAFAFA',
            'mutedTextColor' => '#A1A1AA',
            'borderColor' => '#27272A',
            'headingFont' => 'Syne',
            'bodyFont' => 'Space Grotesk',
            'buttonRadius' => 'sharp',
            'cardStyle' => 'bordered',
            'containerWidth' => 'wide',
            'header' => [
                'variant' => 'centered',
                'sticky' => false,
                'showSearch' => true,
                'showAllShopsLink' => false,
                'announcementText' => 'Free Hall Delivery Tonight',
                'announcementBg' => '#E11D48',
                'announcementTextColor' => '#FFFFFF',
                'navLinks' => [
                    ['id' => 'nav_1', 'label' => 'Flash Deals', 'url' => '#shopfront-products'],
                ],
            ],
            'footer' => [
                'layout' => 'columns-3',
                'tagline' => 'Limited streetwear drops crafted on campus.',
                'showSocials' => true,
                'showHoursSummary' => true,
                'showPagesNav' => true,
                'backgroundColor' => '#111114',
                'textColor' => '#F4F4F5',
                'columns' => [
                    [
                        'id' => 'fcol_1',
                        'heading' => 'Drop Info',
                        'text' => 'New pieces every Friday 6 PM.',
                        'links' => [
                            ['id' => 'fl_1', 'label' => 'Browse Drops', 'url' => '#shopfront-products'],
                        ],
                    ],
                ],
                'copyrightText' => '© 2026 DropLab Studio',
                'links' => [],
            ],
        ];

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", [
                'page_slug' => 'home',
                'tree' => $phase3Tree,
                'theme' => $customChromeTheme,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->get("/{$proStore->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Show')
                ->where('builderVersion', 2)
                ->has('v2Tree.nodes', 12)
                ->where('v2Tree.nodes.1.type', 'hero_carousel')
                ->where('v2Tree.nodes.1.props.smartQuery', 'promo_priority')
                ->has('activeCoupons', 1)
                ->where('activeCoupons.0.code', 'DROP20')
                ->where('storefrontChrome.header.variant', 'centered')
                ->where('storefrontChrome.header.sticky', false)
                ->where('storefrontChrome.header.showSearch', true)
                ->where('storefrontChrome.header.showAllShopsLink', false)
                ->where('storefrontChrome.header.announcementText', 'Free Hall Delivery Tonight')
                ->where('storefrontChrome.footerConfig.layout', 'columns-3')
                ->has('storefrontChrome.footerConfig.columns', 1)
            );
    }

    public function test_phase_four_multipage_crud_eight_page_quota_draft_privacy_seo_meta_and_revision_restore(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        // Initialize home page (1 / 8 pages)
        $this->actingAs($proUser)
            ->get("/seller-admin/design?store={$proStore->slug}")
            ->assertOk();

        $homePage = StorePage::where('store_id', $proStore->id)->where('is_home', true)->firstOrFail();

        // Home page cannot be deleted
        $this->actingAs($proUser)
            ->deleteJson("/seller-admin/stores/{$proStore->slug}/builder/pages/{$homePage->id}")
            ->assertStatus(422);

        // Create an "About Us" sub-page (2 / 8)
        $createRes = $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/pages", [
                'title' => 'About Us',
                'template' => 'about',
                'show_in_nav' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('page.slug', 'about-us')
            ->assertJsonPath('page.isPublished', false);

        $aboutPageId = (int) $createRes->json('page.id');

        // Sub-pages do NOT require a product catalog block when saving drafts
        $subPageTree = [
            'version' => 2,
            'nodes' => [
                [
                    'id' => 'sec_story',
                    'type' => 'section',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => ['layout' => 'default'],
                    'style' => ['base' => []],
                    'children' => [
                        [
                            'id' => 'hdg_story',
                            'type' => 'heading',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => ['text' => 'Our Covenant University Story', 'level' => 'h1'],
                            'style' => ['base' => []],
                        ],
                    ],
                ],
            ],
            'stickers' => [],
        ];

        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'page_slug' => 'about-us',
                'tree' => $subPageTree,
            ])
            ->assertOk();

        // Unpublished sub-page is 404 to guests
        $this->app['auth']->forgetGuards();
        $this->get("/{$proStore->slug}/p/about-us")->assertNotFound();

        // Store owner can preview unpublished sub-page draft with ?preview_draft=1
        $this->actingAs($proUser)
            ->get("/{$proStore->slug}/p/about-us?preview_draft=1")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Show')
                ->where('currentPage.slug', 'about-us')
                ->where('currentPage.isHome', false)
            );

        // Update sub-page slug and custom per-page SEO metadata
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/pages/{$aboutPageId}", [
                'title' => 'Our Story',
                'slug' => 'our-story',
                'seo_title' => 'Our Story - DropLab Campus Studio',
                'seo_description' => 'Meet the student team behind DropLab at Covenant University.',
            ])
            ->assertOk()
            ->assertJsonPath('page.slug', 'our-story');

        // Publish storefront -> publishes all sub-pages and records multi-page snapshot
        $publishRes = $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", [
                'page_slug' => 'our-story',
                'tree' => $subPageTree,
            ])
            ->assertOk();

        $publishedRevisionId = (int) $publishRes->json('revisions.0.id');

        // Public guest can now visit /{store}/p/our-story and sees custom SEO metadata + nav pages
        $this->app['auth']->forgetGuards();
        $this->get("/{$proStore->slug}/p/our-story")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Storefront/Show')
                ->where('currentPage.slug', 'our-story')
                ->where('socialMeta.title', 'Our Story - DropLab Campus Studio')
                ->where('socialMeta.description', 'Meet the student team behind DropLab at Covenant University.')
                ->has('storefrontChrome.pages', 2)
            );

        // Fill remaining pages up to 8 total (we currently have 2: home + our-story -> create 6 more)
        for ($i = 3; $i <= StorePage::MAX_PAGES_PER_STORE; $i++) {
            $this->actingAs($proUser)
                ->postJson("/seller-admin/stores/{$proStore->slug}/builder/pages", [
                    'title' => "Page {$i}",
                    'template' => 'faq',
                ])
                ->assertCreated();
        }

        $this->assertSame(StorePage::MAX_PAGES_PER_STORE, $proStore->pages()->count());

        // Attempting to create a 9th page fails with 422 quota validation error
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/pages", [
                'title' => 'Ninth Overflow Page',
                'template' => 'blank',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);

        // Delete "our-story", then restore the published revision -> "our-story" is recreated from pages_snapshot!
        $this->actingAs($proUser)
            ->deleteJson("/seller-admin/stores/{$proStore->slug}/builder/pages/{$aboutPageId}")
            ->assertOk();

        $this->assertFalse($proStore->pages()->where('slug', 'our-story')->exists());

        // Delete one extra page so restoring doesn't exceed anything, then restore revision
        $extraPage = $proStore->pages()->where('slug', 'page-8')->firstOrFail();
        $this->actingAs($proUser)
            ->deleteJson("/seller-admin/stores/{$proStore->slug}/builder/pages/{$extraPage->id}")
            ->assertOk();

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/revisions/{$publishedRevisionId}/restore")
            ->assertOk();

        $this->assertTrue($proStore->pages()->where('slug', 'our-story')->exists());
    }

    public function test_apply_multi_page_site_template_creates_all_pages_and_saves_rollback_backup(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        $this->actingAs($proUser)
            ->get("/seller-admin/design?store={$proStore->slug}")
            ->assertOk();

        $response = $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/apply-template", [
                'template_name' => 'Streetwear Drop',
                'theme' => [
                    'colorPreset' => 'midnight_drop',
                    'accentColor' => '#10B981',
                    'backgroundColor' => '#0B1120',
                    'surfaceColor' => '#131C31',
                    'textColor' => '#F8FAFC',
                    'mutedTextColor' => '#94A3B8',
                    'borderColor' => '#1E293B',
                    'headingFont' => 'Syne',
                    'bodyFont' => 'Space Grotesk',
                    'buttonRadius' => 'sharp',
                    'cardStyle' => 'bordered',
                    'header' => ['variant' => 'split', 'sticky' => true, 'showSearch' => false, 'showAllShopsLink' => true, 'announcementText' => '', 'navLinks' => []],
                    'footer' => ['layout' => 'columns-3', 'copyrightText' => '© 2026 DropLab', 'links' => []],
                ],
                'pages' => [
                    [
                        'title' => 'Drop Home',
                        'slug' => 'home',
                        'is_home' => true,
                        'show_in_nav' => true,
                        'tree' => [
                            'version' => 2,
                            'nodes' => [
                                ['id' => 'blk_hc', 'type' => 'hero_carousel', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['mode' => 'smart_products', 'smartQuery' => 'promo_priority'], 'style' => ['base' => []]],
                                ['id' => 'blk_cat', 'type' => 'catalog', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                            ],
                            'stickers' => [],
                        ],
                    ],
                    [
                        'title' => 'Lookbook',
                        'slug' => 'lookbook',
                        'is_home' => false,
                        'show_in_nav' => true,
                        'seo_title' => 'Streetwear Lookbook',
                        'tree' => [
                            'version' => 2,
                            'nodes' => [
                                ['id' => 'blk_lb', 'type' => 'lookbook_gallery', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['displayMode' => 'masonry', 'columns' => 3, 'images' => []], 'style' => ['base' => []]],
                            ],
                            'stickers' => [],
                        ],
                    ],
                    [
                        'title' => 'Sizing & Drops',
                        'slug' => 'sizing',
                        'is_home' => false,
                        'show_in_nav' => true,
                        'tree' => [
                            'version' => 2,
                            'nodes' => [
                                ['id' => 'blk_pol', 'type' => 'policies', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                            ],
                            'stickers' => [],
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(3, 'pages')
            ->assertJsonPath('activePage.slug', 'home')
            ->assertJsonPath('draftTheme.headingFont', 'Syne');

        // Backup checkpoint was created automatically before swapping
        $revisions = $response->json('revisions');
        $this->assertNotEmpty($revisions);
        $this->assertStringContainsString('Backup before Streetwear Drop', $revisions[0]['label']);

        // Sub-pages remain private until Publish
        $this->app['auth']->forgetGuards();
        $this->get("/{$proStore->slug}/p/lookbook")->assertNotFound();

        // Publish makes all 3 pages live immediately
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", ['page_slug' => 'home'])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->get("/{$proStore->slug}/p/lookbook")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('socialMeta.title', 'Streetwear Lookbook')
                ->has('storefrontChrome.pages', 3)
            );
    }
}

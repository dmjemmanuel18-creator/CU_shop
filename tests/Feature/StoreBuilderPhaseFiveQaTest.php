<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreMediaAsset;
use App\Models\User;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreBuilderPhaseFiveQaTest extends TestCase
{
    use RefreshDatabase;

    private function makeSellerWithStore(string $tier = 'paid'): array
    {
        $user = User::create([
            'name' => 'QA Seller ' . Str::random(4),
            'email' => 'qa-' . Str::random(8) . '@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => $tier,
            'seller_plan_selected' => true,
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonth(),
            'password' => Hash::make('password123'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $store = Store::create([
            'user_id' => $user->id,
            'name' => 'Campus Studio ' . Str::random(4),
            'slug' => 'campus-studio-' . Str::lower(Str::random(6)),
            'category' => 'Apparel',
            'billing_tier' => $tier,
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
        ]);

        return [$user->fresh(), $store->fresh()];
    }

    public function test_validator_blocks_xss_urls_css_injection_invalid_colors_excess_depth_and_missing_home_catalog(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        // 1. Unsafe javascript: URL on button and invalid hex color in theme -> 422
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'page_slug' => 'home',
                'tree' => [
                    'version' => 2,
                    'nodes' => [
                        [
                            'id' => 'blk_btn',
                            'type' => 'button',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => ['label' => 'Click', 'href' => 'javascript:alert(1)'],
                            'style' => ['base' => []],
                        ],
                        [
                            'id' => 'blk_cat',
                            'type' => 'catalog',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => [],
                            'style' => ['base' => []],
                        ],
                    ],
                    'stickers' => [],
                ],
                'theme' => [
                    'accentColor' => 'not-a-hex',
                    'headingFont' => 'MaliciousFont; } body { display: none; }',
                ],
            ])
            ->assertStatus(422);

        // 2. Excess nesting deeper than MAX_DEPTH (5) -> 422
        $deepTree = [
            'id' => 'n6', 'type' => 'heading', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['text' => 'Too deep'], 'style' => ['base' => []],
        ];
        foreach (['n5', 'n4', 'n3', 'n2', 'n1'] as $lvl) {
            $deepTree = [
                'id' => $lvl,
                'type' => 'stack',
                'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                'props' => [],
                'style' => ['base' => []],
                'children' => [$deepTree],
            ];
        }

        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'page_slug' => 'home',
                'tree' => [
                    'version' => 2,
                    'nodes' => [
                        $deepTree,
                        ['id' => 'blk_cat', 'type' => 'catalog', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                    ],
                    'stickers' => [],
                ],
            ])
            ->assertStatus(422);

        // 3. Publishing a Home page with zero visible product blocks -> 422 (drafts may be blank/WIP)
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", [
                'page_slug' => 'home',
                'tree' => [
                    'version' => 2,
                    'nodes' => [
                        ['id' => 'blk_h', 'type' => 'hero', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                    ],
                    'stickers' => [],
                ],
            ])
            ->assertStatus(422);

        // 4. Unknown block type -> 422
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'page_slug' => 'home',
                'tree' => [
                    'version' => 2,
                    'nodes' => [
                        ['id' => 'blk_bad', 'type' => 'raw_script_iframe', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                        ['id' => 'blk_cat', 'type' => 'catalog', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                    ],
                    'stickers' => [],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_blank_canvas_draft_and_saves_do_not_overwrite_published_shop_until_publish(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        // Seed an existing published Home layout
        $originalPublished = [
            'version' => 2,
            'nodes' => [
                ['id' => 'orig_hero', 'type' => 'hero', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['heading' => 'Original Live Shop'], 'style' => ['base' => []]],
                ['id' => 'orig_cat', 'type' => 'catalog', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
            ],
            'stickers' => [],
        ];

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", [
                'page_slug' => 'home',
                'tree' => $originalPublished,
            ])
            ->assertOk();

        // Start from blank canvas -> clears ONLY draft_tree and saves a History backup
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/blank-canvas", [
                'page_slug' => 'home',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('hasUnpublishedChanges', true);

        $home = $proStore->pages()->where('is_home', true)->firstOrFail();
        $this->assertSame([], $home->draft_tree['nodes'] ?? null);
        $this->assertSame('orig_hero', $home->published_tree['nodes'][0]['id'] ?? null);
        $this->assertTrue(
            $proStore->designRevisions()->where('label', 'like', 'Backup before Blank Canvas%')->exists(),
        );

        // Saving a work-in-progress draft (even without catalog yet) succeeds without touching published_tree
        $wipDraft = [
            'version' => 2,
            'nodes' => [
                ['id' => 'wip_head', 'type' => 'heading', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['text' => 'New Draft Heading'], 'style' => ['base' => []]],
            ],
            'stickers' => [],
        ];

        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'page_slug' => 'home',
                'tree' => $wipDraft,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('hasUnpublishedChanges', true);

        $home->refresh();
        $this->assertSame('wip_head', $home->draft_tree['nodes'][0]['id'] ?? null);
        $this->assertSame('orig_hero', $home->published_tree['nodes'][0]['id'] ?? null);

        // Live storefront still serves the original published shop
        $this->get("/{$proStore->slug}")
            ->assertOk()
            ->assertSee('Original Live Shop')
            ->assertDontSee('New Draft Heading');

        // Only when the owner publishes (with a visible product block) does published_tree update
        $readyToPublish = [
            'version' => 2,
            'nodes' => [
                ['id' => 'new_head', 'type' => 'heading', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['text' => 'Published New Shop'], 'style' => ['base' => []]],
                ['id' => 'new_cat', 'type' => 'catalog', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
            ],
            'stickers' => [],
        ];

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", [
                'page_slug' => 'home',
                'tree' => $readyToPublish,
            ])
            ->assertOk();

        $home->refresh();
        $this->assertSame('new_head', $home->published_tree['nodes'][0]['id'] ?? null);
    }

    public function test_other_vendor_is_forbidden_from_editing_store_and_cannot_preview_unpublished_drafts(): void
    {
        [$owner, $store] = $this->makeSellerWithStore('paid');
        [$intruder] = $this->makeSellerWithStore('paid');

        $this->actingAs($owner)->get("/seller-admin/design?store={$store->slug}")->assertOk();

        // Intruder cannot save draft, publish, or apply template on owner's store
        $this->actingAs($intruder)
            ->patchJson("/seller-admin/stores/{$store->slug}/builder/draft", ['tree' => ['nodes' => []]])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->postJson("/seller-admin/stores/{$store->slug}/builder/apply-template", ['theme' => [], 'pages' => []])
            ->assertForbidden();

        // Owner creates an unpublished sub-page
        $this->actingAs($owner)
            ->postJson("/seller-admin/stores/{$store->slug}/builder/pages", [
                'title' => 'Secret Launch',
                'slug' => 'secret-launch',
                'template' => 'about',
            ])
            ->assertCreated();

        // Intruder with ?preview_draft=1 STILL gets 404 on unpublished sub-page
        $this->actingAs($intruder)
            ->get("/{$store->slug}/p/secret-launch?preview_draft=1")
            ->assertNotFound();
    }

    public function test_media_library_uploads_updates_metadata_and_cleans_disk_on_delete(): void
    {
        Storage::fake('public');
        config()->set('filesystems.media_disk', 'public');

        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        $upload = $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/media", [
                'image' => UploadedFile::fake()->image('lookbook-shot.png', 640, 480),
                'folder' => 'gallery',
                'alt_text' => 'Initial alt',
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $assetId = (int) $upload->json('asset.id');
        $assetPath = (string) $upload->json('asset.path');
        Storage::disk('public')->assertExists($assetPath);

        // Update focal point & alt text
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/media/{$assetId}", [
                'focal_x' => 30,
                'focal_y' => 70,
                'alt_text' => 'Updated campus lookbook alt',
            ])
            ->assertOk()
            ->assertJsonPath('asset.focalX', 30)
            ->assertJsonPath('asset.focalY', 70)
            ->assertJsonPath('asset.altText', 'Updated campus lookbook alt');

        // Delete removes DB record and file from disk
        $this->actingAs($proUser)
            ->deleteJson("/seller-admin/stores/{$proStore->slug}/builder/media/{$assetId}")
            ->assertOk();

        $this->assertDatabaseMissing('store_media_assets', ['id' => $assetId]);
        Storage::disk('public')->assertMissing($assetPath);
    }

    public function test_multipage_v2_design_archives_safely_on_basic_downgrade_and_restores_intact_on_pro_renewal(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        $this->actingAs($proUser)->get("/seller-admin/design?store={$proStore->slug}")->assertOk();

        // Apply a 3-page site template and publish it
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/apply-template", [
                'template_name' => 'Campus Classic',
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
                    'header' => ['variant' => 'centered', 'sticky' => true, 'showSearch' => true, 'showAllShopsLink' => true, 'announcementText' => 'Pro Launch', 'navLinks' => []],
                    'footer' => ['layout' => 'columns-3', 'copyrightText' => '© 2026 Studio', 'links' => []],
                ],
                'pages' => [
                    [
                        'title' => 'Home',
                        'slug' => 'home',
                        'is_home' => true,
                        'show_in_nav' => true,
                        'tree' => [
                            'version' => 2,
                            'nodes' => [
                                ['id' => 'b1', 'type' => 'hero', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                                ['id' => 'b2', 'type' => 'catalog', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                            ],
                            'stickers' => [],
                        ],
                    ],
                    [
                        'title' => 'About Us',
                        'slug' => 'about',
                        'is_home' => false,
                        'show_in_nav' => true,
                        'tree' => [
                            'version' => 2,
                            'nodes' => [
                                ['id' => 'b3', 'type' => 'trust_bar', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => ['items' => []], 'style' => ['base' => []]],
                            ],
                            'stickers' => [],
                        ],
                    ],
                    [
                        'title' => 'FAQ',
                        'slug' => 'faq',
                        'is_home' => false,
                        'show_in_nav' => true,
                        'tree' => [
                            'version' => 2,
                            'nodes' => [
                                ['id' => 'b4', 'type' => 'policies', 'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true], 'props' => [], 'style' => ['base' => []]],
                            ],
                            'stickers' => [],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", ['page_slug' => 'home'])
            ->assertOk();

        $proStore->refresh();
        $this->assertSame(2, (int) $proStore->builder_version);
        $this->assertSame(3, $proStore->pages()->count());

        // Downgrade to Basic -> archives Pro v2 design without deleting a single page or revision!
        $lifecycle = app(SellerSubscriptionLifecycleService::class);
        $lifecycle->activatePlan($proUser->fresh(), 'basic', null, now()->addMonth(), 'active');

        $proStore->refresh();
        $this->assertSame('basic', $proStore->billing_tier);
        $this->assertIsArray($proStore->archived_pro_design);
        $this->assertSame(3, $proStore->pages()->count());

        // Public storefront renders cleanly in Basic mode (v1)
        $this->app['auth']->forgetGuards();
        $this->get("/{$proStore->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('builderVersion', 1));

        // Renew back to Pro -> restores v2 multi-page storefront intact!
        $lifecycle->activatePlan($proUser->fresh(), 'paid', null, now()->addMonth(), 'active');

        $proStore->refresh();
        $this->assertSame('paid', $proStore->billing_tier);
        $this->assertSame(2, (int) $proStore->builder_version);
        $this->assertSame(3, $proStore->pages()->count());

        $this->get("/{$proStore->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('builderVersion', 2)
                ->has('storefrontChrome.pages', 3)
                ->where('storefrontChrome.header.variant', 'centered')
                ->where('storefrontChrome.footerConfig.layout', 'columns-3')
            );

        $this->get("/{$proStore->slug}/p/about")->assertOk();
    }
}

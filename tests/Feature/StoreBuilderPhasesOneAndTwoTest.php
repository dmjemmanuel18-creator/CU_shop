<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreMediaAsset;
use App\Models\StorePage;
use App\Models\User;
use App\Services\SellerSubscriptionLifecycleService;
use App\Support\StoreThemeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreBuilderPhasesOneAndTwoTest extends TestCase
{
    use RefreshDatabase;

    private function makeSellerWithStore(string $tier = 'paid', array $storeOverrides = []): array
    {
        $user = User::create([
            'name' => 'Builder Seller ' . Str::random(4),
            'email' => 'builder-' . Str::random(8) . '@cushop.edu',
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
            'name' => 'Studio ' . Str::random(4),
            'slug' => 'studio-' . Str::lower(Str::random(7)),
            'category' => 'Apparel',
            'billing_tier' => $tier,
            'status' => 'active',
            'is_active' => true,
            'is_demo' => false,
        ], $storeOverrides));

        return [$user->fresh(), $store->fresh()];
    }

    public function test_basic_store_can_apply_starter_color_presets_and_google_fonts_but_cannot_access_pro_builder_apis(): void
    {
        [$basicUser, $basicStore] = $this->makeSellerWithStore('basic');

        $preset = StoreThemeCatalog::COLOR_PRESETS['warm_terracotta'];

        $this->actingAs($basicUser)
            ->post("/seller-admin/stores/{$basicStore->slug}/design", [
                'color_preset' => 'warm_terracotta',
                'accent_color' => $preset['accent_color'],
                'heading_font' => 'Playfair Display',
                'body_font' => 'Plus Jakarta Sans',
            ])
            ->assertRedirect(route('seller-admin.design', ['store' => $basicStore->slug]));

        $basicStore->refresh();
        $this->assertSame('warm_terracotta', $basicStore->color_preset);
        $this->assertSame($preset['background_color'], $basicStore->background_color);
        $this->assertSame($preset['surface_color'], $basicStore->surface_color);
        $this->assertSame('Playfair Display', $basicStore->heading_font);
        $this->assertSame('Plus Jakarta Sans', $basicStore->body_font);

        $fontsUrl = StoreThemeCatalog::googleFontsUrl([$basicStore->heading_font, $basicStore->body_font]);
        $this->assertNotNull($fontsUrl);
        $this->assertStringContainsString('Playfair+Display', $fontsUrl);
        $this->assertStringContainsString('Plus+Jakarta+Sans', $fontsUrl);

        // Basic seller is blocked from Pro v2 builder endpoints
        $this->actingAs($basicUser)
            ->patchJson("/seller-admin/stores/{$basicStore->slug}/builder/draft", [
                'tree' => ['nodes' => []],
                'theme' => ['accentColor' => '#059669'],
            ])
            ->assertForbidden();

        $this->actingAs($basicUser)
            ->postJson("/seller-admin/stores/{$basicStore->slug}/builder/publish", [])
            ->assertForbidden();
    }

    public function test_v1_layout_upgrades_losslessly_to_v2_and_supports_draft_isolation_publish_and_revision_restore(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid', [
            'layout_config' => [
                'version' => 1,
                'sections' => [
                    [
                        'id' => 'hero',
                        'type' => 'hero',
                        'enabled' => true,
                        'content' => ['eyebrow' => 'Custom Kicker', 'heading' => 'Welcome to Studio'],
                        'style' => ['layout' => 'default', 'alignment' => 'left', 'spacing' => 'normal'],
                    ],
                    [
                        'id' => 'element-heading-abc123',
                        'type' => 'custom',
                        'enabled' => true,
                        'content' => ['heading' => 'Legacy Added Heading'],
                        'style' => ['layout' => 'default', 'alignment' => 'center', 'spacing' => 'compact'],
                    ],
                    [
                        'id' => 'catalog',
                        'type' => 'catalog',
                        'enabled' => true,
                        'content' => ['heading' => 'Shop Drops'],
                        'style' => ['layout' => 'default', 'alignment' => 'left', 'spacing' => 'normal'],
                    ],
                ],
                'footer' => ['copyrightText' => 'Custom Footer 2026', 'links' => []],
                'elements' => [
                    ['target' => 'hero:heading', 'style' => ['fontSize' => 44]],
                ],
                'stickers' => [],
            ],
        ]);

        // Visiting /seller-admin/design initializes the Home StorePage via v1 -> v2 upgrade
        $this->actingAs($proUser)
            ->get("/seller-admin/design?store={$proStore->slug}")
            ->assertOk();

        $homePage = StorePage::where('store_id', $proStore->id)->where('is_home', true)->first();
        $this->assertNotNull($homePage);
        $this->assertSame('home', $homePage->slug);
        $this->assertSame(2, $homePage->draft_tree['version']);
        $this->assertCount(3, $homePage->draft_tree['nodes']);
        $this->assertSame(44, $homePage->draft_tree['nodes'][0]['partStyles']['heading']['base']['fontSize'] ?? null);
        // Legacy custom heading was upgraded to a nested section -> heading block
        $this->assertSame('section', $homePage->draft_tree['nodes'][1]['type']);
        $this->assertSame('heading', $homePage->draft_tree['nodes'][1]['children'][0]['type']);
        $this->assertSame('Legacy Added Heading', $homePage->draft_tree['nodes'][1]['children'][0]['props']['text']);

        // Save a rich nested v2 draft (60/40 columns + card + tabs + accordion + responsive mobile override)
        $draftTree = [
            'version' => 2,
            'nodes' => [
                array_merge($homePage->draft_tree['nodes'][0], [
                    'partStyles' => [
                        'eyebrow' => [
                            'base' => ['hidden' => true],
                        ],
                        'heading' => [
                            'base' => ['position' => 'free', 'x' => 45.5, 'y' => 28.25, 'zIndex' => 25],
                        ],
                    ],
                ]),
                [
                    'id' => 'sec_nested',
                    'type' => 'section',
                    'label' => 'Feature Grid',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => ['layout' => 'wide', 'alignment' => 'left', 'spacing' => 'spacious'],
                    'style' => [
                        'base' => ['backgroundGradient' => 'linear-gradient(135deg, #064E3B 0%, #0F172A 100%)', 'paddingTop' => 48],
                        'mobile' => ['paddingTop' => 24],
                    ],
                    'children' => [
                        [
                            'id' => 'cols_main',
                            'type' => 'columns',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => ['preset' => '60-40', 'mobileLayout' => 'stack'],
                            'style' => ['base' => ['gap' => 28]],
                            'children' => [
                                [
                                    'id' => 'col_left',
                                    'type' => 'column',
                                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                    'props' => [],
                                    'style' => ['base' => []],
                                    'children' => [
                                        [
                                            'id' => 'crd_1',
                                            'type' => 'card',
                                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                            'props' => [],
                                            'style' => ['base' => ['borderRadius' => 20]],
                                            'children' => [
                                                [
                                                    'id' => 'hdg_1',
                                                    'type' => 'heading',
                                                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                                    'props' => ['text' => 'Draft Only Headline', 'level' => 'h2'],
                                                    'style' => ['base' => ['fontSize' => 36], 'mobile' => ['fontSize' => 24]],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'col_right',
                                    'type' => 'column',
                                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                    'props' => [],
                                    'style' => ['base' => []],
                                    'children' => [
                                        [
                                            'id' => 'acc_faq',
                                            'type' => 'accordion',
                                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                            'props' => [],
                                            'style' => ['base' => []],
                                            'children' => [
                                                [
                                                    'id' => 'aci_1',
                                                    'type' => 'accordion_item',
                                                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                                    'props' => ['title' => 'Same-day hall delivery?', 'defaultOpen' => true],
                                                    'style' => ['base' => []],
                                                    'children' => [],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                $homePage->draft_tree['nodes'][2], // catalog
            ],
            'stickers' => [],
        ];

        $draftTheme = [
            'tagline' => 'Draft Tagline',
            'bio' => 'Draft Bio',
            'announcementBanner' => '',
            'colorPreset' => 'midnight_drop',
            'accentColor' => '#10B981',
            'backgroundColor' => '#0B1120',
            'surfaceColor' => '#131C31',
            'textColor' => '#F8FAFC',
            'mutedTextColor' => '#94A3B8',
            'borderColor' => '#1E293B',
            'headingFont' => 'Syne',
            'bodyFont' => 'Space Grotesk',
            'bannerStyle' => 'night',
            'layoutStyle' => 'grid',
            'buttonRadius' => 'rounded',
            'cardStyle' => 'glass',
            'containerWidth' => 'wide',
            'footer' => ['copyrightText' => 'Studio 2026', 'links' => []],
        ];

        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'page_slug' => 'home',
                'tree' => $draftTree,
                'theme' => $draftTheme,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('hasUnpublishedChanges', true);

        // Live store columns are NOT overwritten by draft auto-save!
        $proStore->refresh();
        $this->assertSame(1, (int) $proStore->builder_version);
        $this->assertNotSame('Draft Tagline', $proStore->tagline);

        // Save a checkpoint before publishing
        $checkpointRes = $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/revisions", [
                'label' => 'Midnight Draft v1',
            ])
            ->assertOk();
        $checkpointId = (int) $checkpointRes->json('revision.id');

        // Now publish live!
        $publishTheme = array_merge($draftTheme, ['tagline' => 'Live Published Tagline']);
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish", [
                'page_slug' => 'home',
                'tree' => $draftTree,
                'theme' => $publishTheme,
            ])
            ->assertOk()
            ->assertJsonPath('hasUnpublishedChanges', false);

        $proStore->refresh();
        $homePage->refresh();
        $this->assertSame(2, (int) $proStore->builder_version);
        $this->assertSame('Live Published Tagline', $proStore->tagline);
        $this->assertSame('Syne', $proStore->heading_font);
        $this->assertSame('Space Grotesk', $proStore->body_font);
        $this->assertSame('sec_nested', $homePage->published_tree['nodes'][1]['id']);
        $this->assertTrue((bool) ($homePage->published_tree['nodes'][0]['partStyles']['eyebrow']['base']['hidden'] ?? false));
        $this->assertSame('free', $homePage->published_tree['nodes'][0]['partStyles']['heading']['base']['position'] ?? null);
        $this->assertSame(28.25, $homePage->published_tree['nodes'][0]['partStyles']['heading']['base']['y'] ?? null);

        // Restore the earlier checkpoint into draft
        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/revisions/{$checkpointId}/restore")
            ->assertOk()
            ->assertJsonPath('draftTheme.tagline', 'Draft Tagline');
    }

    public function test_validator_rejects_missing_catalog_unsafe_urls_and_css_injection_in_gradients(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        $baseTheme = [
            'accentColor' => '#059669',
            'backgroundColor' => '#F8FAFC',
            'surfaceColor' => '#FFFFFF',
            'textColor' => '#0F172A',
            'mutedTextColor' => '#64748B',
            'borderColor' => '#E2E8F0',
        ];

        // 1. Draft save allows blank/catalog-less canvas, while publish enforces a visible catalog on Home page -> 422
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'tree' => [
                    'nodes' => [
                        [
                            'id' => 'hero',
                            'type' => 'hero',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => [],
                            'style' => ['base' => []],
                        ],
                    ],
                ],
                'theme' => $baseTheme,
            ])
            ->assertOk();

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/publish")
            ->assertStatus(422)
            ->assertJsonValidationErrors('tree');

        // 2. Unsafe javascript: URL in button -> 422
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'tree' => [
                    'nodes' => [
                        [
                            'id' => 'catalog',
                            'type' => 'catalog',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => [],
                            'style' => ['base' => []],
                        ],
                        [
                            'id' => 'btn_bad',
                            'type' => 'button',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => ['label' => 'Click', 'href' => 'javascript:alert(1)'],
                            'style' => ['base' => []],
                        ],
                    ],
                ],
                'theme' => $baseTheme,
            ])
            ->assertStatus(422);

        // 3. Malicious backgroundGradient is stripped cleanly without injection
        $res = $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/draft", [
                'tree' => [
                    'nodes' => [
                        [
                            'id' => 'catalog',
                            'type' => 'catalog',
                            'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                            'props' => [],
                            'style' => [
                                'base' => [
                                    'backgroundGradient' => 'linear-gradient(#000, #fff); background: url(https://evil.test/x)',
                                ],
                            ],
                        ],
                    ],
                ],
                'theme' => $baseTheme,
            ])
            ->assertOk();

        $this->assertArrayNotHasKey(
            'backgroundGradient',
            $res->json('page.draftTree.nodes.0.style.base') ?? [],
        );
    }

    public function test_media_library_uploads_focal_point_updates_and_enforces_fifty_asset_quota(): void
    {
        Storage::fake('public');
        [$proUser, $proStore] = $this->makeSellerWithStore('paid');

        $uploadRes = $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/media", [
                'image' => UploadedFile::fake()->image('lookbook.jpg', 800, 600),
                'folder' => 'gallery',
                'alt_text' => 'Campus lookbook shot',
            ])
            ->assertCreated();

        $assetId = (int) $uploadRes->json('asset.id');
        $this->assertSame('gallery', $uploadRes->json('asset.folder'));

        // Update focal point
        $this->actingAs($proUser)
            ->patchJson("/seller-admin/stores/{$proStore->slug}/builder/media/{$assetId}", [
                'focal_x' => 32,
                'focal_y' => 68,
                'alt_text' => 'Updated alt text',
            ])
            ->assertOk()
            ->assertJsonPath('asset.focalX', 32)
            ->assertJsonPath('asset.focalY', 68);

        // Fill up to 50 assets and confirm 51st upload is rejected cleanly
        for ($i = 2; $i <= StoreMediaAsset::MAX_ASSETS_PER_STORE; $i++) {
            StoreMediaAsset::create([
                'store_id' => $proStore->id,
                'path' => "stores/media/{$proStore->id}/img-{$i}.webp",
                'filename' => "img-{$i}.webp",
                'folder' => 'general',
                'mime_type' => 'image/webp',
                'size_bytes' => 1024,
            ]);
        }

        $this->actingAs($proUser)
            ->postJson("/seller-admin/stores/{$proStore->slug}/builder/media", [
                'image' => UploadedFile::fake()->image('overflow.jpg', 400, 400),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');
    }

    public function test_v2_builder_store_archives_on_downgrade_while_keeping_starter_preset_and_fonts_then_restores_on_pro(): void
    {
        [$proUser, $proStore] = $this->makeSellerWithStore('paid', [
            'builder_version' => 2,
            'color_preset' => 'midnight_drop',
            'accent_color' => '#10B981',
            'background_color' => '#0B1120',
            'surface_color' => '#131C31',
            'text_color' => '#F8FAFC',
            'muted_text_color' => '#94A3B8',
            'border_color' => '#1E293B',
            'heading_font' => 'Syne',
            'body_font' => 'Space Grotesk',
            'banner_style' => 'night',
            'layout_style' => 'menu',
        ]);

        $homePage = StorePage::create([
            'store_id' => $proStore->id,
            'title' => 'Home',
            'slug' => 'home',
            'is_home' => true,
            'draft_tree' => ['version' => 2, 'nodes' => [['id' => 'catalog', 'type' => 'catalog']], 'stickers' => []],
            'published_tree' => ['version' => 2, 'nodes' => [['id' => 'catalog', 'type' => 'catalog']], 'stickers' => []],
            'is_published' => true,
        ]);

        $lifecycle = app(SellerSubscriptionLifecycleService::class);

        // Downgrade to Basic
        $lifecycle->activatePlan($proUser, 'basic', 'SUB_basic_v2', now()->addMonth());
        $proStore->refresh();

        $this->assertSame('basic', $proStore->billing_tier);
        $this->assertSame(1, (int) $proStore->builder_version);
        // Basic supports starter color presets and Google Fonts -> preserved!
        $this->assertSame('midnight_drop', $proStore->color_preset);
        $this->assertSame('#0B1120', $proStore->background_color);
        $this->assertSame('Syne', $proStore->heading_font);
        $this->assertSame('Space Grotesk', $proStore->body_font);
        // Pro-only layout/banner styles reverted and StorePage untouched in DB
        $this->assertSame('grid', $proStore->layout_style);
        $this->assertNotNull(StorePage::find($homePage->id));

        // Upgrade back to Pro -> builder_version = 2 and Pro layout_style/banner_style restored!
        $lifecycle->activatePlan($proUser->fresh(), 'paid', 'SUB_pro_v2', now()->addMonth());
        $proStore->refresh();

        $this->assertSame('paid', $proStore->billing_tier);
        $this->assertSame(2, (int) $proStore->builder_version);
        $this->assertSame('menu', $proStore->layout_style);
        $this->assertSame('night', $proStore->banner_style);
        $this->assertNull($proStore->archived_pro_design);
    }
}

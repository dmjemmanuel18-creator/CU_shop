<?php

namespace App\Support;

use App\Models\Store;
use App\Models\StoreMediaAsset;
use App\Models\StorePage;
use Illuminate\Support\Str;

class StorefrontLayout
{
    public const VERSION = 1;
    public const V2_VERSION = 2;

    public const SECTION_TYPES = [
        'hero',
        'announcement',
        'shop_details',
        'catalog',
        'contact',
        'campus_details',
        'hours',
        'policies',
        'call_to_action',
        'custom',
    ];

    public const ELEMENT_TARGETS = [
        'header:brand',
        'hero:eyebrow', 'hero:heading', 'hero:description', 'hero:tagline', 'hero:bio', 'hero:logo', 'hero:primary-button', 'hero:secondary-button',
        'announcement:text', 'shop-details:card',
        'catalog:eyebrow', 'catalog:heading', 'catalog:description', 'catalog:product-card', 'catalog:product-image', 'catalog:product-category', 'catalog:product-description', 'catalog:product-name', 'catalog:product-price', 'catalog:product-button',
        'contact:eyebrow', 'contact:heading', 'contact:description',
        'campus-details:eyebrow', 'campus-details:heading',
        'hours:eyebrow', 'hours:heading',
        'policies:eyebrow', 'policies:heading',
        'call-to-action:eyebrow', 'call-to-action:heading', 'call-to-action:description', 'call-to-action:button',
        'custom:eyebrow', 'custom:heading', 'custom:description', 'custom:image', 'custom:button',
        'footer:brand', 'footer:links', 'footer:copyright',
    ];

    public const STICKER_OPTIONS = ['✨', '🎓', '🛍️', '⭐', '💚', '🍔', '📦', '☕', '📚', '🎉', '🧸', '🛒'];

    public static function isElementTarget(string $target): bool
    {
        return in_array($target, self::ELEMENT_TARGETS, true)
            || preg_match('/^dom-[a-z0-9]{4,10}$/D', $target) === 1
            || preg_match('/^catalog:sample-(?:card|image|category|name|description|price|button)-[1-3]$/D', $target) === 1;
    }

    public static function defaults(Store $store): array
    {
        $section = static fn (string $id, string $type, bool $enabled, array $content = []) => [
            'id' => $id,
            'type' => $type,
            'enabled' => $enabled,
            'content' => $content,
            'style' => [
                'layout' => 'default',
                'alignment' => 'left',
                'spacing' => 'normal',
                'backgroundColor' => null,
                'surfaceColor' => null,
                'textColor' => null,
                'accentColor' => null,
                'borderColor' => null,
            ],
        ];

        return [
            'version' => self::VERSION,
            'sections' => [
                $section('hero', 'hero', true, [
                    'eyebrow' => 'Made for campus life',
                    'heading' => '',
                    'description' => '',
                    'primaryButtonLabel' => 'Browse products',
                    'secondaryButtonLabel' => 'Contact seller',
                ]),
                $section('announcement', 'announcement', filled($store->announcement_banner), [
                    'text' => $store->announcement_banner ?? '',
                ]),
                $section('shop-details', 'shop_details', true, [
                    'eyebrow' => 'Shop details',
                    'heading' => '',
                ]),
                $section('catalog', 'catalog', true, [
                    'eyebrow' => 'The collection',
                    'heading' => 'Find your next favourite.',
                    'description' => 'Browse what ' . $store->name . ' has available on campus.',
                ]),
                $section('contact', 'contact', true, [
                    'eyebrow' => 'Say hello',
                    'heading' => 'Talk to the seller.',
                    'description' => 'Questions about a product, order, or pickup? Reach out directly.',
                ]),
                $section('campus-details', 'campus_details', true, [
                    'eyebrow' => 'Campus details',
                    'heading' => 'Close by, on campus.',
                ]),
                $section('hours', 'hours', true, [
                    'eyebrow' => 'Opening hours',
                    'heading' => 'Plan a visit.',
                ]),
                $section('policies', 'policies', filled($store->return_policy) || filled($store->order_instructions), [
                    'eyebrow' => 'Before you order',
                    'heading' => 'Good to know.',
                ]),
                $section('call-to-action', 'call_to_action', true, [
                    'eyebrow' => 'Shop local at CU',
                    'heading' => 'Good finds, closer to home.',
                    'description' => 'Explore more shops and products from the Covenant University community.',
                    'buttonLabel' => 'Explore marketplace',
                    'buttonUrl' => '/explore',
                ]),
            ],
            'footer' => [
                'copyrightText' => '',
                'links' => [],
            ],
            'elements' => [],
            'stickers' => [],
        ];
    }

    public static function forStore(Store $store): array
    {
        $defaults = self::defaults($store);
        $saved = $store->layout_config;
        if (! is_array($saved) || ($saved['version'] ?? null) !== self::VERSION || ! is_array($saved['sections'] ?? null)) {
            return $defaults;
        }

        return [
            'version' => self::VERSION,
            'sections' => array_values(array_map(function (array $section): array {
                $path = $section['content']['imagePath'] ?? null;
                if (is_string($path) && $path !== '') {
                    $section['content']['imageUrl'] = asset('storage/' . ltrim($path, '/'));
                }

                return $section;
            }, $saved['sections'])),
            'footer' => array_merge($defaults['footer'], is_array($saved['footer'] ?? null) ? $saved['footer'] : []),
            'elements' => is_array($saved['elements'] ?? null) ? array_values($saved['elements']) : [],
            'stickers' => is_array($saved['stickers'] ?? null) ? array_values(array_map(static function (array $sticker): array {
                $path = $sticker['imagePath'] ?? null;
                if (is_string($path) && $path !== '') {
                    $sticker['imageUrl'] = asset('storage/' . ltrim($path, '/'));
                }

                return $sticker;
            }, $saved['stickers'])) : [],
        ];
    }

    public static function footerFor(
        Store $store,
        ?array $layout = null,
        ?array $themeConfig = null,
        bool $previewDraft = false,
        ?string $activePageSlug = null,
    ): array {
        $layout ??= self::forStore($store);
        $savedLinks = is_array($themeConfig['footer']['links'] ?? null)
            ? $themeConfig['footer']['links']
            : ($layout['footer']['links'] ?? []);
        $copyright = filled($themeConfig['footer']['copyrightText'] ?? null)
            ? (string) $themeConfig['footer']['copyrightText']
            : ($layout['footer']['copyrightText'] ?? '');
        $socialLinks = [];

        foreach ($store->contactMethods() as $key => $contact) {
            $url = $store->contactUrl($key);
            if (! $url) {
                continue;
            }

            $socialLinks[] = [
                'id' => 'profile-' . $key,
                'type' => 'social',
                'label' => $contact['label'],
                'url' => $url,
            ];
        }

        $existingUrls = array_map(static fn (array $link): string => Str::lower(rtrim($link['url'], '/')), $socialLinks);
        $existingLabels = array_map(static fn (array $link): string => Str::lower(trim($link['label'])), $socialLinks);
        $extraLinks = array_values(array_filter($savedLinks, static function ($link) use ($existingUrls, $existingLabels): bool {
            if (! is_array($link) || ! filled($link['label'] ?? null) || ! filled($link['url'] ?? null)) {
                return false;
            }

            $sameUrl = in_array(Str::lower(rtrim($link['url'], '/')), $existingUrls, true);
            $sameSocial = ($link['type'] ?? null) === 'social'
                && in_array(Str::lower(trim($link['label'])), $existingLabels, true);

            return ! $sameUrl && ! $sameSocial;
        }));

        $navPages = [];
        if ($previewDraft || (int) ($store->builder_version ?? 1) >= 2) {
            $pagesQuery = $store->pages()->where('show_in_nav', true);
            if (! $previewDraft) {
                $pagesQuery->where('is_published', true);
            }
            $navPages = $pagesQuery->get(['title', 'slug', 'is_home'])->map(fn (StorePage $p) => [
                'title' => $p->title,
                'slug' => $p->slug,
                'isHome' => (bool) $p->is_home,
                'url' => $p->is_home
                    ? '/' . $store->slug
                    : '/' . $store->slug . '/p/' . $p->slug,
            ])->values()->all();
        }

        $hours = StoreHours::status($store->operating_hours);
        $footerRaw = is_array($themeConfig['footer'] ?? null) ? $themeConfig['footer'] : [];
        $showSocials = array_key_exists('showSocials', $footerRaw) ? (bool) $footerRaw['showSocials'] : true;

        return [
            'logoUrl' => $themeConfig['logoUrl'] ?? $store->logo_url,
            'shopName' => $store->name,
            'shopSlug' => $store->slug,
            'activePageSlug' => $activePageSlug ?? 'home',
            'pages' => $navPages,
            'header' => is_array($themeConfig['header'] ?? null) ? $themeConfig['header'] : [
                'variant' => 'classic',
                'sticky' => true,
                'showSearch' => false,
                'showAllShopsLink' => true,
                'announcementText' => '',
                'announcementBg' => null,
                'announcementTextColor' => null,
                'navLinks' => [],
            ],
            'footerConfig' => [
                'layout' => (string) ($footerRaw['layout'] ?? 'simple'),
                'tagline' => (string) ($footerRaw['tagline'] ?? ($store->tagline ?? '')),
                'showSocials' => $showSocials,
                'showHoursSummary' => array_key_exists('showHoursSummary', $footerRaw) ? (bool) $footerRaw['showHoursSummary'] : true,
                'showPagesNav' => array_key_exists('showPagesNav', $footerRaw) ? (bool) $footerRaw['showPagesNav'] : true,
                'backgroundColor' => $footerRaw['backgroundColor'] ?? null,
                'textColor' => $footerRaw['textColor'] ?? null,
                'columns' => is_array($footerRaw['columns'] ?? null) ? array_values($footerRaw['columns']) : [],
            ],
            'hoursSummary' => [
                'isOpenNow' => $hours['isOpenNow'],
                'statusLabel' => $hours['statusLabel'],
                'campusZone' => $store->campus_zone,
                'pickupLocation' => $store->offers_pickup ? $store->pickup_location : null,
            ],
            'socialLinks' => $socialLinks,
            'elements' => is_array($layout['elements'] ?? null) ? $layout['elements'] : [],
            'copyrightText' => filled($copyright)
                ? $copyright
                : '© ' . now()->year . ' ' . $store->name,
            'links' => array_values([...($showSocials ? $socialLinks : []), ...$extraLinks]),
        ];
    }

    /**
     * Build the default v2 theme config from a store's live fields (and any v1 footer).
     *
     * @return array<string, mixed>
     */
    public static function themeConfigForStore(Store $store, bool $preferDraft = false): array
    {
        $source = $preferDraft && is_array($store->draft_theme_config)
            ? $store->draft_theme_config
            : (is_array($store->published_theme_config) ? $store->published_theme_config : []);

        $v1 = self::forStore($store);

        return [
            'tagline' => array_key_exists('tagline', $source) ? (string) ($source['tagline'] ?? '') : (string) ($store->tagline ?? ''),
            'bio' => array_key_exists('bio', $source) ? (string) ($source['bio'] ?? '') : (string) ($store->bio ?? ''),
            'announcementBanner' => array_key_exists('announcementBanner', $source)
                ? (string) ($source['announcementBanner'] ?? '')
                : (string) ($store->announcement_banner ?? ''),
            'colorPreset' => $source['colorPreset'] ?? $store->color_preset,
            'accentColor' => strtoupper((string) ($source['accentColor'] ?? $store->accent_color ?: '#059669')),
            'backgroundColor' => strtoupper((string) ($source['backgroundColor'] ?? $store->background_color ?: '#F8FAFC')),
            'surfaceColor' => strtoupper((string) ($source['surfaceColor'] ?? $store->surface_color ?: '#FFFFFF')),
            'textColor' => strtoupper((string) ($source['textColor'] ?? $store->text_color ?: '#0F172A')),
            'mutedTextColor' => strtoupper((string) ($source['mutedTextColor'] ?? $store->muted_text_color ?: '#64748B')),
            'borderColor' => strtoupper((string) ($source['borderColor'] ?? $store->border_color ?: '#E2E8F0')),
            'headingFont' => (string) ($source['headingFont'] ?? $store->heading_font ?: 'Manrope'),
            'bodyFont' => (string) ($source['bodyFont'] ?? $store->body_font ?: 'DM Sans'),
            'bannerStyle' => (string) ($source['bannerStyle'] ?? $store->banner_style ?: 'emerald'),
            'layoutStyle' => (string) ($source['layoutStyle'] ?? $store->layout_style ?: 'grid'),
            'buttonRadius' => (string) ($source['buttonRadius'] ?? 'pill'),
            'cardStyle' => (string) ($source['cardStyle'] ?? 'elevated'),
            'containerWidth' => (string) ($source['containerWidth'] ?? 'standard'),
            'logoPath' => $source['logoPath'] ?? $store->logo_path,
            'logoUrl' => isset($source['logoPath']) && is_string($source['logoPath']) && $source['logoPath'] !== ''
                ? asset('storage/' . ltrim($source['logoPath'], '/'))
                : $store->logo_url,
            'coverImagePath' => $source['coverImagePath'] ?? $store->cover_image_path,
            'coverImageUrl' => isset($source['coverImagePath']) && is_string($source['coverImagePath']) && $source['coverImagePath'] !== ''
                ? asset('storage/' . ltrim($source['coverImagePath'], '/'))
                : $store->cover_image_url,
            'landingCardImagePath' => $source['landingCardImagePath'] ?? $store->landing_card_image_path,
            'landingCardImageUrl' => isset($source['landingCardImagePath']) && is_string($source['landingCardImagePath']) && $source['landingCardImagePath'] !== ''
                ? asset('storage/' . ltrim($source['landingCardImagePath'], '/'))
                : $store->landing_card_image_url,
            'header' => is_array($source['header'] ?? null)
                ? [
                    'variant' => (string) ($source['header']['variant'] ?? 'classic'),
                    'sticky' => array_key_exists('sticky', $source['header']) ? (bool) $source['header']['sticky'] : true,
                    'showSearch' => (bool) ($source['header']['showSearch'] ?? false),
                    'showAllShopsLink' => array_key_exists('showAllShopsLink', $source['header']) ? (bool) $source['header']['showAllShopsLink'] : true,
                    'announcementText' => (string) ($source['header']['announcementText'] ?? ''),
                    'announcementBg' => $source['header']['announcementBg'] ?? null,
                    'announcementTextColor' => $source['header']['announcementTextColor'] ?? null,
                    'navLinks' => is_array($source['header']['navLinks'] ?? null) ? array_values($source['header']['navLinks']) : [],
                ]
                : [
                    'variant' => 'classic',
                    'sticky' => true,
                    'showSearch' => false,
                    'showAllShopsLink' => true,
                    'announcementText' => '',
                    'announcementBg' => null,
                    'announcementTextColor' => null,
                    'navLinks' => [],
                ],
            'footer' => is_array($source['footer'] ?? null)
                ? [
                    'layout' => (string) ($source['footer']['layout'] ?? 'simple'),
                    'tagline' => (string) ($source['footer']['tagline'] ?? ''),
                    'showSocials' => array_key_exists('showSocials', $source['footer']) ? (bool) $source['footer']['showSocials'] : true,
                    'showHoursSummary' => array_key_exists('showHoursSummary', $source['footer']) ? (bool) $source['footer']['showHoursSummary'] : true,
                    'showPagesNav' => array_key_exists('showPagesNav', $source['footer']) ? (bool) $source['footer']['showPagesNav'] : true,
                    'backgroundColor' => $source['footer']['backgroundColor'] ?? null,
                    'textColor' => $source['footer']['textColor'] ?? null,
                    'columns' => is_array($source['footer']['columns'] ?? null) ? array_values($source['footer']['columns']) : [],
                    'copyrightText' => (string) ($source['footer']['copyrightText'] ?? ''),
                    'links' => is_array($source['footer']['links'] ?? null) ? array_values($source['footer']['links']) : [],
                ]
                : [
                    'layout' => 'simple',
                    'tagline' => '',
                    'showSocials' => true,
                    'showHoursSummary' => true,
                    'showPagesNav' => true,
                    'backgroundColor' => null,
                    'textColor' => null,
                    'columns' => [],
                    'copyrightText' => (string) ($v1['footer']['copyrightText'] ?? ''),
                    'links' => is_array($v1['footer']['links'] ?? null) ? array_values($v1['footer']['links']) : [],
                ],
        ];
    }

    /**
     * Losslessly upgrade a v1 layout_config (or store defaults) into a v2 block tree.
     * Any existing section images or sticker images are registered in StoreMediaAsset automatically so they appear in the Media Library!
     *
     * @return array{version: int, nodes: array<int, array<string, mixed>>, stickers: array<int, array<string, mixed>>}
     */
    public static function upgradeV1ToV2(Store $store, ?array $v1Config = null): array
    {
        $v1 = $v1Config ?? self::forStore($store);
        $elementsByTarget = [];
        $sampleOverrides = [];

        foreach (is_array($v1['elements'] ?? null) ? $v1['elements'] : [] as $element) {
            if (! is_array($element) || ! is_string($element['target'] ?? null)) {
                continue;
            }
            $target = $element['target'];
            if (is_array($element['style'] ?? null) && $element['style'] !== []) {
                $elementsByTarget[$target] = array_filter(
                    $element['style'],
                    static fn ($v, $k) => $v !== null && $v !== '' && ! ($k === 'position' && $v === 'flow'),
                    ARRAY_FILTER_USE_BOTH,
                );
            }
            if (is_string($element['content'] ?? null) && str_starts_with($target, 'catalog:sample-')) {
                $sampleOverrides[substr($target, strlen('catalog:'))] = $element['content'];
            }
        }

        $targetPrefixBySectionType = [
            'hero' => 'hero',
            'announcement' => 'announcement',
            'shop_details' => 'shop-details',
            'catalog' => 'catalog',
            'contact' => 'contact',
            'campus_details' => 'campus-details',
            'hours' => 'hours',
            'policies' => 'policies',
            'call_to_action' => 'call-to-action',
        ];

        $nodes = [];
        foreach (is_array($v1['sections'] ?? null) ? $v1['sections'] : [] as $sec) {
            if (! is_array($sec)) {
                continue;
            }
            $id = (string) ($sec['id'] ?? ('blk_' . Str::lower(Str::random(7))));
            $type = (string) ($sec['type'] ?? 'section');
            $enabled = (bool) ($sec['enabled'] ?? true);
            $content = is_array($sec['content'] ?? null) ? $sec['content'] : [];
            $secStyle = is_array($sec['style'] ?? null) ? $sec['style'] : [];

            if (is_string($content['imagePath'] ?? null) && $content['imagePath'] !== '') {
                self::registerExistingMediaPath($store, $content['imagePath'], 'general');
            }

            $visibility = [
                'desktop' => $enabled,
                'tablet' => $enabled,
                'mobile' => $enabled,
            ];

            $baseStyle = array_filter([
                'backgroundColor' => $secStyle['backgroundColor'] ?? null,
                'surfaceColor' => $secStyle['surfaceColor'] ?? null,
                'textColor' => $secStyle['textColor'] ?? null,
                'accentColor' => $secStyle['accentColor'] ?? null,
                'borderColor' => $secStyle['borderColor'] ?? null,
            ], static fn ($v) => is_string($v) && $v !== '');

            if ($type !== 'custom') {
                $props = array_filter([
                    'eyebrow' => $content['eyebrow'] ?? null,
                    'heading' => $content['heading'] ?? null,
                    'description' => $content['description'] ?? null,
                    'text' => $content['text'] ?? null,
                    'primaryButtonLabel' => $content['primaryButtonLabel'] ?? null,
                    'secondaryButtonLabel' => $content['secondaryButtonLabel'] ?? null,
                    'buttonLabel' => $content['buttonLabel'] ?? null,
                    'buttonUrl' => $content['buttonUrl'] ?? null,
                    'layout' => $secStyle['layout'] ?? 'default',
                    'alignment' => $secStyle['alignment'] ?? 'left',
                    'spacing' => $secStyle['spacing'] ?? 'normal',
                ], static fn ($v) => $v !== null);

                if ($type === 'catalog' && $sampleOverrides !== []) {
                    $props['sampleOverrides'] = $sampleOverrides;
                }

                $partStyles = [];
                $prefix = $targetPrefixBySectionType[$type] ?? null;
                if ($prefix !== null) {
                    foreach ($elementsByTarget as $target => $styleMap) {
                        if ($styleMap !== [] && str_starts_with($target, $prefix . ':')) {
                            $partName = substr($target, strlen($prefix) + 1);
                            $partStyles[$partName] = ['base' => $styleMap];
                        }
                    }
                }

                $node = [
                    'id' => $id,
                    'type' => $type,
                    'visibility' => $visibility,
                    'props' => $props,
                    'style' => ['base' => $baseStyle],
                ];
                if ($partStyles !== []) {
                    $node['partStyles'] = $partStyles;
                }
                $nodes[] = $node;
                continue;
            }

            // Convert v1 "custom" / "element-*" sections into genuine v2 nested sections & blocks!
            $addedStyle = $elementsByTarget[self::addedElementHash($id)] ?? [];
            $children = [];

            if (str_starts_with($id, 'element-heading-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'heading',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => ['text' => (string) ($content['heading'] ?? 'New heading'), 'level' => 'h2'],
                    'style' => ['base' => $addedStyle],
                ];
            } elseif (str_starts_with($id, 'element-text-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'text',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => ['text' => (string) ($content['description'] ?? 'Add your text here.')],
                    'style' => ['base' => $addedStyle],
                ];
            } elseif (str_starts_with($id, 'element-button-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'button',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'label' => (string) ($content['buttonLabel'] ?? 'Learn more'),
                        'href' => (string) ($content['buttonUrl'] ?? '/explore'),
                        'variant' => 'primary',
                    ],
                    'style' => ['base' => $addedStyle],
                ];
            } elseif (str_starts_with($id, 'element-image-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'image',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'imagePath' => $content['imagePath'] ?? null,
                        'aspectRatio' => 'auto',
                        'focalX' => 50,
                        'focalY' => 50,
                    ],
                    'style' => ['base' => $addedStyle],
                ];
            } elseif (str_starts_with($id, 'element-callout-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'callout',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => [
                        'eyebrow' => (string) ($content['eyebrow'] ?? 'Featured'),
                        'heading' => (string) ($content['heading'] ?? 'Your message'),
                        'description' => (string) ($content['description'] ?? ''),
                        'buttonLabel' => (string) ($content['buttonLabel'] ?? 'Learn more'),
                        'buttonUrl' => (string) ($content['buttonUrl'] ?? '/explore'),
                    ],
                    'style' => ['base' => $addedStyle],
                ];
            } elseif (str_starts_with($id, 'element-divider-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'divider',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => ['lineStyle' => 'solid'],
                    'style' => ['base' => $addedStyle],
                ];
            } elseif (str_starts_with($id, 'element-spacer-')) {
                $children[] = [
                    'id' => 'blk_' . Str::lower(Str::random(8)),
                    'type' => 'spacer',
                    'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                    'props' => ['height' => 42],
                    'style' => ['base' => $addedStyle],
                ];
            } else {
                // Standard v1 custom section (optional image + copy stack) -> nested columns or stack!
                $copyChildren = [];
                if (filled($content['eyebrow'] ?? null)) {
                    $copyChildren[] = [
                        'id' => 'blk_' . Str::lower(Str::random(8)),
                        'type' => 'badge',
                        'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                        'props' => ['text' => (string) $content['eyebrow']],
                        'style' => ['base' => $elementsByTarget['custom:eyebrow'] ?? []],
                    ];
                }
                if (filled($content['heading'] ?? null)) {
                    $copyChildren[] = [
                        'id' => 'blk_' . Str::lower(Str::random(8)),
                        'type' => 'heading',
                        'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                        'props' => ['text' => (string) $content['heading'], 'level' => 'h2'],
                        'style' => ['base' => $elementsByTarget['custom:heading'] ?? []],
                    ];
                }
                if (filled($content['description'] ?? null)) {
                    $copyChildren[] = [
                        'id' => 'blk_' . Str::lower(Str::random(8)),
                        'type' => 'text',
                        'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                        'props' => ['text' => (string) $content['description']],
                        'style' => ['base' => $elementsByTarget['custom:description'] ?? []],
                    ];
                }
                if (filled($content['buttonLabel'] ?? null) && filled($content['buttonUrl'] ?? null)) {
                    $copyChildren[] = [
                        'id' => 'blk_' . Str::lower(Str::random(8)),
                        'type' => 'button',
                        'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                        'props' => [
                            'label' => (string) $content['buttonLabel'],
                            'href' => (string) $content['buttonUrl'],
                            'variant' => 'primary',
                        ],
                        'style' => ['base' => $elementsByTarget['custom:button'] ?? []],
                    ];
                }

                if (filled($content['imagePath'] ?? null)) {
                    $children[] = [
                        'id' => 'blk_' . Str::lower(Str::random(8)),
                        'type' => 'columns',
                        'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                        'props' => ['preset' => '2-equal', 'mobileLayout' => 'stack'],
                        'style' => ['base' => ['gap' => 28]],
                        'children' => [
                            [
                                'id' => 'blk_' . Str::lower(Str::random(8)),
                                'type' => 'column',
                                'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                'props' => [],
                                'style' => ['base' => []],
                                'children' => [
                                    [
                                        'id' => 'blk_' . Str::lower(Str::random(8)),
                                        'type' => 'image',
                                        'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                        'props' => ['imagePath' => $content['imagePath'], 'aspectRatio' => '4:3', 'focalX' => 50, 'focalY' => 50],
                                        'style' => ['base' => $elementsByTarget['custom:image'] ?? []],
                                    ],
                                ],
                            ],
                            [
                                'id' => 'blk_' . Str::lower(Str::random(8)),
                                'type' => 'column',
                                'visibility' => ['desktop' => true, 'tablet' => true, 'mobile' => true],
                                'props' => [],
                                'style' => ['base' => []],
                                'children' => $copyChildren,
                            ],
                        ],
                    ];
                } else {
                    $children = $copyChildren;
                }
            }

            $nodes[] = [
                'id' => $id,
                'type' => 'section',
                'label' => filled($content['heading'] ?? null) ? Str::limit((string) $content['heading'], 48, '') : 'Custom section',
                'visibility' => $visibility,
                'props' => [
                    'layout' => $secStyle['layout'] ?? 'default',
                    'alignment' => $secStyle['alignment'] ?? 'left',
                    'spacing' => $secStyle['spacing'] ?? 'normal',
                ],
                'style' => ['base' => $baseStyle],
                'children' => $children,
            ];
        }

        $stickers = [];
        foreach (is_array($v1['stickers'] ?? null) ? $v1['stickers'] : [] as $st) {
            if (! is_array($st)) {
                continue;
            }
            $imagePath = isset($st['imagePath']) && is_string($st['imagePath']) && $st['imagePath'] !== '' ? $st['imagePath'] : null;
            if ($imagePath !== null) {
                self::registerExistingMediaPath($store, $imagePath, 'stickers');
            }
            $stickers[] = [
                'id' => (string) ($st['id'] ?? ('sticker_' . Str::lower(Str::random(7)))),
                'emoji' => $st['emoji'] ?? null,
                'imagePath' => $imagePath,
                'sectionId' => null,
                'hideOnMobile' => false,
                'x' => (float) ($st['x'] ?? 50),
                'y' => (float) ($st['y'] ?? 30),
                'size' => (int) ($st['size'] ?? 70),
                'rotation' => (float) ($st['rotation'] ?? 0),
            ];
        }

        return [
            'version' => self::V2_VERSION,
            'nodes' => $nodes,
            'stickers' => $stickers,
        ];
    }

    /**
     * Ensure the store has a Home page row in store_pages (upgraded losslessly from v1 if needed).
     */
    public static function ensureHomePage(Store $store): StorePage
    {
        $home = $store->pages()->where('is_home', true)->first()
            ?? $store->pages()->where('slug', 'home')->first();

        if ($home) {
            if (! $home->is_home) {
                $home->update(['is_home' => true]);
            }

            return $home;
        }

        $v2Tree = self::upgradeV1ToV2($store);
        $theme = self::themeConfigForStore($store);

        if ($store->draft_theme_config === null) {
            $store->forceFill([
                'draft_theme_config' => $theme,
                'published_theme_config' => $store->published_theme_config ?? $theme,
            ])->save();
        }

        return StorePage::create([
            'store_id' => $store->id,
            'title' => 'Home',
            'slug' => 'home',
            'is_home' => true,
            'show_in_nav' => true,
            'nav_order' => 0,
            'draft_tree' => $v2Tree,
            'published_tree' => $v2Tree,
            'is_published' => true,
        ]);
    }

    /**
     * Hydrate storage paths into public URLs across a v2 page tree for rendering on the storefront or in the builder.
     *
     * @param  array<string, mixed>|null  $tree
     * @return array{version: int, nodes: array<int, array<string, mixed>>, stickers: array<int, array<string, mixed>>}|null
     */
    public static function hydrateV2Tree(?array $tree): ?array
    {
        if (! is_array($tree) || ! is_array($tree['nodes'] ?? null)) {
            return null;
        }

        return [
            'version' => self::V2_VERSION,
            'nodes' => array_values(array_map([self::class, 'hydrateV2Node'], $tree['nodes'])),
            'stickers' => array_values(array_map(static function (array $sticker): array {
                $path = $sticker['imagePath'] ?? null;
                if (is_string($path) && $path !== '') {
                    $sticker['imageUrl'] = asset('storage/' . ltrim($path, '/'));
                }

                return $sticker;
            }, is_array($tree['stickers'] ?? null) ? $tree['stickers'] : [])),
        ];
    }

    /**
     * Collect all Google Font names/stacks referenced by a store's theme + page tree.
     *
     * @param  array<string, mixed>|null  $v2Tree
     * @param  array<string, mixed>|null  $themeConfig
     * @return array<int, string>
     */
    public static function collectUsedFonts(Store $store, ?array $v2Tree = null, ?array $themeConfig = null): array
    {
        $fonts = [
            $themeConfig['headingFont'] ?? $store->heading_font,
            $themeConfig['bodyFont'] ?? $store->body_font,
        ];

        if (is_array($v2Tree['nodes'] ?? null)) {
            self::collectNodeFonts($v2Tree['nodes'], $fonts);
        } elseif (is_array($store->layout_config['elements'] ?? null)) {
            foreach ($store->layout_config['elements'] as $el) {
                $ff = data_get($el, 'style.fontFamily');
                if (is_string($ff) && $ff !== '') {
                    $fonts[] = $ff;
                }
            }
        }

        return array_values(array_unique(array_filter($fonts, static fn ($f) => is_string($f) && trim($f) !== '')));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function hydrateV2Node(array $node): array
    {
        foreach ([
            'imagePath' => 'imageUrl',
            'beforeImagePath' => 'beforeImageUrl',
            'afterImagePath' => 'afterImageUrl',
        ] as $pathKey => $urlKey) {
            $imgPath = data_get($node, "props.{$pathKey}");
            if (is_string($imgPath) && $imgPath !== '') {
                $node['props'][$urlKey] = asset('storage/' . ltrim($imgPath, '/'));
            }
        }

        foreach (['slides', 'images', 'tiles'] as $listKey) {
            if (is_array($node['props'][$listKey] ?? null)) {
                $node['props'][$listKey] = array_values(array_map(static function (array $entry): array {
                    $p = $entry['imagePath'] ?? null;
                    if (is_string($p) && $p !== '') {
                        $entry['imageUrl'] = asset('storage/' . ltrim($p, '/'));
                    }

                    return $entry;
                }, $node['props'][$listKey]));
            }
        }

        foreach (['base', 'tablet', 'mobile'] as $layer) {
            $bgPath = data_get($node, "style.{$layer}.backgroundImagePath");
            if (is_string($bgPath) && $bgPath !== '') {
                $node['style'][$layer]['backgroundImageUrl'] = asset('storage/' . ltrim($bgPath, '/'));
            }
        }

        if (is_array($node['children'] ?? null)) {
            $node['children'] = array_values(array_map([self::class, 'hydrateV2Node'], $node['children']));
        }

        return $node;
    }

    /**
     * Build a clean starter v2 block tree for a new custom sub-page (About, Menu, FAQ, Lookbook, or Blank).
     *
     * @return array{version: int, nodes: array<int, array<string, mixed>>, stickers: array<int, array<string, mixed>>}
     */
    public static function starterSubPageTree(Store $store, string $template, string $title): array
    {
        $vis = ['desktop' => true, 'tablet' => true, 'mobile' => true];
        $id = static fn (string $prefix = 'blk') => $prefix . '_' . Str::lower(Str::random(8));

        $headerBanner = [
            'id' => $id('sec'),
            'type' => 'section',
            'label' => $title . ' Header',
            'visibility' => $vis,
            'props' => ['layout' => 'default', 'alignment' => 'left', 'spacing' => 'spacious'],
            'style' => ['base' => ['paddingTop' => 36, 'paddingBottom' => 24]],
            'children' => [
                ['id' => $id(), 'type' => 'badge', 'visibility' => $vis, 'props' => ['text' => strtoupper($store->name)], 'style' => ['base' => []]],
                ['id' => $id(), 'type' => 'heading', 'visibility' => $vis, 'props' => ['text' => $title, 'level' => 'h1'], 'style' => ['base' => ['marginTop' => 8]]],
            ],
        ];

        $nodes = match ($template) {
            'about' => [
                $headerBanner,
                [
                    'id' => $id('sec'),
                    'type' => 'section',
                    'label' => 'Our Story',
                    'visibility' => $vis,
                    'props' => ['layout' => 'default', 'alignment' => 'left', 'spacing' => 'normal'],
                    'style' => ['base' => []],
                    'children' => [
                        [
                            'id' => $id(),
                            'type' => 'text',
                            'visibility' => $vis,
                            'props' => ['text' => $store->bio ?: ('Welcome to ' . $store->name . '. We serve the Covenant University community with quality products, fast hall delivery, and friendly direct service.')],
                            'style' => ['base' => []],
                        ],
                    ],
                ],
                ['id' => $id('trust'), 'type' => 'trust_bar', 'visibility' => $vis, 'props' => ['layout' => 'default', 'spacing' => 'normal'], 'style' => ['base' => []]],
                ['id' => $id('contact'), 'type' => 'contact', 'visibility' => $vis, 'props' => ['layout' => 'default', 'spacing' => 'normal'], 'style' => ['base' => []]],
            ],
            'menu' => [
                $headerBanner,
                [
                    'id' => $id('menu'),
                    'type' => 'menu_board',
                    'label' => 'Menu & Price List',
                    'visibility' => $vis,
                    'props' => [
                        'eyebrow' => 'FRESHLY PREPARED',
                        'heading' => $store->name . ' Menu',
                        'smartQuery' => 'promo_priority',
                        'limit' => 24,
                        'layout' => 'default',
                        'spacing' => 'normal',
                    ],
                    'style' => ['base' => []],
                ],
                ['id' => $id('hours'), 'type' => 'hours', 'visibility' => $vis, 'props' => ['layout' => 'default', 'spacing' => 'normal'], 'style' => ['base' => []]],
            ],
            'faq' => [
                $headerBanner,
                [
                    'id' => $id('sec'),
                    'type' => 'section',
                    'label' => 'Frequently Asked Questions',
                    'visibility' => $vis,
                    'props' => ['layout' => 'default', 'alignment' => 'left', 'spacing' => 'normal'],
                    'style' => ['base' => []],
                    'children' => [
                        [
                            'id' => $id('acc'),
                            'type' => 'accordion',
                            'visibility' => $vis,
                            'props' => [],
                            'style' => ['base' => []],
                            'children' => [
                                [
                                    'id' => $id('aci'),
                                    'type' => 'accordion_item',
                                    'visibility' => $vis,
                                    'props' => ['title' => 'How do campus deliveries and pickups work?', 'defaultOpen' => true],
                                    'style' => ['base' => []],
                                    'children' => [
                                        ['id' => $id(), 'type' => 'text', 'visibility' => $vis, 'props' => ['text' => 'Choose hall delivery or pickup at checkout and track updates directly from your orders page.'], 'style' => ['base' => []]],
                                    ],
                                ],
                                [
                                    'id' => $id('aci'),
                                    'type' => 'accordion_item',
                                    'visibility' => $vis,
                                    'props' => ['title' => 'What payment options do you accept?', 'defaultOpen' => false],
                                    'style' => ['base' => []],
                                    'children' => [
                                        ['id' => $id(), 'type' => 'text', 'visibility' => $vis, 'props' => ['text' => 'We support secure Paystack online checkout and direct seller order chat where enabled.'], 'style' => ['base' => []]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                ['id' => $id('pol'), 'type' => 'policies', 'visibility' => $vis, 'props' => ['layout' => 'default', 'spacing' => 'normal'], 'style' => ['base' => []]],
            ],
            'lookbook' => [
                $headerBanner,
                [
                    'id' => $id('gal'),
                    'type' => 'lookbook_gallery',
                    'label' => 'Lookbook Gallery',
                    'visibility' => $vis,
                    'props' => ['heading' => 'Campus Lookbook', 'displayMode' => 'grid', 'columns' => 3, 'images' => [], 'layout' => 'default', 'spacing' => 'normal'],
                    'style' => ['base' => []],
                ],
                [
                    'id' => $id('sc'),
                    'type' => 'product_showcase',
                    'label' => 'Shop Featured Pieces',
                    'visibility' => $vis,
                    'props' => ['eyebrow' => 'SHOP THE LOOK', 'heading' => 'Featured Drops', 'displayMode' => 'carousel', 'smartQuery' => 'promo_priority', 'limit' => 6, 'layout' => 'default', 'spacing' => 'normal'],
                    'style' => ['base' => []],
                ],
            ],
            default => [
                $headerBanner,
                [
                    'id' => $id('sc'),
                    'type' => 'product_showcase',
                    'label' => 'Featured Products Carousel',
                    'visibility' => $vis,
                    'props' => ['eyebrow' => 'FEATURED', 'heading' => 'Popular Picks', 'displayMode' => 'carousel', 'smartQuery' => 'promo_priority', 'limit' => 6, 'layout' => 'default', 'spacing' => 'normal'],
                    'style' => ['base' => []],
                ],
            ],
        };

        return [
            'version' => self::V2_VERSION,
            'nodes' => $nodes,
            'stickers' => [],
        ];
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  array<int, string|null>  $fonts
     */
    private static function collectNodeFonts(array $nodes, array &$fonts): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            foreach (['base', 'tablet', 'mobile'] as $layer) {
                $ff = data_get($node, "style.{$layer}.fontFamily");
                if (is_string($ff) && $ff !== '') {
                    $fonts[] = $ff;
                }
            }
            if (is_array($node['partStyles'] ?? null)) {
                foreach ($node['partStyles'] as $layers) {
                    if (! is_array($layers)) {
                        continue;
                    }
                    foreach (['base', 'tablet', 'mobile'] as $layer) {
                        $ff = data_get($layers, "{$layer}.fontFamily");
                        if (is_string($ff) && $ff !== '') {
                            $fonts[] = $ff;
                        }
                    }
                }
            }
            if (is_array($node['children'] ?? null)) {
                self::collectNodeFonts($node['children'], $fonts);
            }
        }
    }

    private static function registerExistingMediaPath(Store $store, string $path, string $folder): void
    {
        StoreMediaAsset::firstOrCreate(
            ['store_id' => $store->id, 'path' => $path],
            [
                'filename' => basename($path),
                'folder' => $folder,
                'mime_type' => str_ends_with(strtolower($path), '.webp') ? 'image/webp' : 'image/jpeg',
                'size_bytes' => 0,
            ],
        );
    }

    private static function addedElementHash(string $sectionId): string
    {
        // Matches JS FNV-1a 32-bit hash in addedElementTarget("custom-element-" + sectionId)
        $str = 'custom-element-' . $sectionId;
        $hash = 2166136261;
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $hash ^= ord($str[$i]);
            $hash = ($hash * 16777619) & 0xFFFFFFFF;
        }
        if ($hash < 0) {
            $hash += 4294967296;
        }

        return 'dom-' . base_convert((string) $hash, 10, 36);
    }
}

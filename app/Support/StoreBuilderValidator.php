<?php

namespace App\Support;

use App\Models\Store;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreBuilderValidator
{
    public const MAX_DEPTH = 5;
    public const MAX_BLOCKS_PER_PAGE = 150;
    public const MAX_STICKERS = 30;

    public const BUILTIN_SECTION_TYPES = [
        'hero',
        'announcement',
        'shop_details',
        'catalog',
        'contact',
        'campus_details',
        'hours',
        'policies',
        'call_to_action',
    ];

    public const CONTAINER_TYPES = [
        'section',
        'columns',
        'column',
        'stack',
        'card',
        'tabs',
        'tab_panel',
        'accordion',
        'accordion_item',
        'button_group',
    ];

    public const ATOMIC_TYPES = [
        'badge',
        'heading',
        'text',
        'button',
        'image',
        'callout',
        'icon_list',
        'divider',
        'spacer',
    ];

    public const COMMERCE_AND_MEDIA_TYPES = [
        'hero_carousel',
        'product_showcase',
        'product_spotlight',
        'menu_board',
        'category_tiles',
        'flash_countdown',
        'coupon_bar',
        'reviews_showcase',
        'lookbook_gallery',
        'before_after',
        'marquee',
        'trust_bar',
    ];

    public static function allowedBlockTypes(): array
    {
        return [
            ...self::BUILTIN_SECTION_TYPES,
            ...self::CONTAINER_TYPES,
            ...self::ATOMIC_TYPES,
            ...self::COMMERCE_AND_MEDIA_TYPES,
        ];
    }

    /**
     * Validate and normalize a v2 page tree ({ nodes: [...], stickers?: [...] }).
     *
     * @param  array<string, mixed>  $rawTree
     * @return array{version: int, nodes: array<int, array<string, mixed>>, stickers: array<int, array<string, mixed>>}
     */
    public function validatePageTree(array $rawTree, Store $store, bool $requireVisibleCatalog = true): array
    {
        $nodes = $rawTree['nodes'] ?? null;
        if (! is_array($nodes)) {
            throw ValidationException::withMessages([
                'tree' => 'Page layout must contain a valid list of blocks.',
            ]);
        }

        $knownMediaPaths = $this->knownStoreMediaPaths($store);
        $seenIds = [];
        $blockCount = 0;
        $visibleCatalogCount = 0;
        $errors = [];

        $sanitizedNodes = [];
        foreach (array_values($nodes) as $idx => $rawNode) {
            if (! is_array($rawNode)) {
                $errors["nodes.{$idx}"] = 'Invalid block structure.';
                continue;
            }
            $sanitizedNodes[] = $this->sanitizeNode(
                rawNode: $rawNode,
                depth: 1,
                path: "nodes.{$idx}",
                seenIds: $seenIds,
                blockCount: $blockCount,
                visibleCatalogCount: $visibleCatalogCount,
                knownMediaPaths: $knownMediaPaths,
                errors: $errors,
                parentVisible: true,
            );
        }

        if ($blockCount > self::MAX_BLOCKS_PER_PAGE) {
            $errors['tree'] = 'A page can have up to ' . self::MAX_BLOCKS_PER_PAGE . ' blocks.';
        }

        if ($requireVisibleCatalog && $visibleCatalogCount < 1) {
            $errors['tree'] = 'Keep at least one visible product catalog block on your home page so buyers can shop.';
        }

        $sanitizedStickers = $this->sanitizeStickers(
            is_array($rawTree['stickers'] ?? null) ? $rawTree['stickers'] : [],
            $knownMediaPaths,
            $errors,
        );

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'version' => 2,
            'nodes' => $sanitizedNodes,
            'stickers' => $sanitizedStickers,
        ];
    }

    /**
     * Validate and normalize theme tokens (draft_theme_config / published_theme_config).
     *
     * @param  array<string, mixed>  $rawTheme
     * @return array<string, mixed>
     */
    public function validateThemeConfig(array $rawTheme, Store $store): array
    {
        $errors = [];

        $colorPreset = isset($rawTheme['colorPreset']) && is_string($rawTheme['colorPreset']) && $rawTheme['colorPreset'] !== ''
            ? trim($rawTheme['colorPreset'])
            : null;
        if ($colorPreset !== null && ! isset(StoreThemeCatalog::COLOR_PRESETS[$colorPreset])) {
            $colorPreset = null;
        }

        $colors = [];
        $colorFields = [
            'accentColor' => $store->accent_color ?: '#059669',
            'backgroundColor' => $store->background_color ?: '#F8FAFC',
            'surfaceColor' => $store->surface_color ?: '#FFFFFF',
            'textColor' => $store->text_color ?: '#0F172A',
            'mutedTextColor' => $store->muted_text_color ?: '#64748B',
            'borderColor' => $store->border_color ?: '#E2E8F0',
        ];

        foreach ($colorFields as $key => $fallback) {
            $val = $rawTheme[$key] ?? $fallback;
            if (! is_string($val) || ! preg_match('/^#[0-9A-Fa-f]{6}$/D', $val)) {
                $errors["theme.{$key}"] = "Provide a valid 6-digit hex color for {$key}.";
                $colors[$key] = $fallback;
            } else {
                $colors[$key] = strtoupper($val);
            }
        }

        $allowedFonts = StoreThemeCatalog::allowedFontNames();
        $headingFont = isset($rawTheme['headingFont']) && is_string($rawTheme['headingFont']) && in_array($rawTheme['headingFont'], $allowedFonts, true)
            ? $rawTheme['headingFont']
            : ($store->heading_font ?: 'Manrope');
        $bodyFont = isset($rawTheme['bodyFont']) && is_string($rawTheme['bodyFont']) && in_array($rawTheme['bodyFont'], $allowedFonts, true)
            ? $rawTheme['bodyFont']
            : ($store->body_font ?: 'DM Sans');

        $bannerStyle = isset($rawTheme['bannerStyle']) && is_string($rawTheme['bannerStyle']) && array_key_exists($rawTheme['bannerStyle'], Store::BANNER_STYLES)
            ? $rawTheme['bannerStyle']
            : ($store->banner_style ?: 'emerald');
        $layoutStyle = isset($rawTheme['layoutStyle']) && is_string($rawTheme['layoutStyle']) && array_key_exists($rawTheme['layoutStyle'], Store::LAYOUT_STYLES)
            ? $rawTheme['layoutStyle']
            : ($store->layout_style ?: 'grid');

        $buttonRadius = isset($rawTheme['buttonRadius']) && in_array($rawTheme['buttonRadius'], ['pill', 'rounded', 'sharp'], true)
            ? $rawTheme['buttonRadius']
            : 'pill';
        $cardStyle = isset($rawTheme['cardStyle']) && in_array($rawTheme['cardStyle'], ['elevated', 'bordered', 'flat', 'glass'], true)
            ? $rawTheme['cardStyle']
            : 'elevated';
        $containerWidth = isset($rawTheme['containerWidth']) && in_array($rawTheme['containerWidth'], ['narrow', 'standard', 'wide'], true)
            ? $rawTheme['containerWidth']
            : 'standard';

        $headerRaw = is_array($rawTheme['header'] ?? null) ? $rawTheme['header'] : [];
        $headerVariant = isset($headerRaw['variant']) && in_array($headerRaw['variant'], ['classic', 'centered', 'minimal', 'split'], true)
            ? $headerRaw['variant']
            : 'classic';
        $headerAnnouncementBg = isset($headerRaw['announcementBg']) && is_string($headerRaw['announcementBg']) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $headerRaw['announcementBg'])
            ? strtoupper($headerRaw['announcementBg'])
            : null;
        $headerAnnouncementTextColor = isset($headerRaw['announcementTextColor']) && is_string($headerRaw['announcementTextColor']) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $headerRaw['announcementTextColor'])
            ? strtoupper($headerRaw['announcementTextColor'])
            : null;
        $headerNavLinks = [];
        foreach (array_slice(is_array($headerRaw['navLinks'] ?? null) ? $headerRaw['navLinks'] : [], 0, 8) as $idx => $link) {
            if (! is_array($link)) {
                continue;
            }
            $label = trim((string) ($link['label'] ?? ''));
            $url = trim((string) ($link['url'] ?? ''));
            if ($label === '' && $url === '') {
                continue;
            }
            if ($label === '' || mb_strlen($label) > 48) {
                $errors["theme.header.navLinks.{$idx}.label"] = 'Header link labels must be between 1 and 48 characters.';
                continue;
            }
            if (! self::isSafeStorefrontUrl($url)) {
                $errors["theme.header.navLinks.{$idx}.url"] = 'Header links must use https://, /, or #.';
                continue;
            }
            $headerNavLinks[] = [
                'id' => isset($link['id']) && is_string($link['id']) && preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $link['id'])
                    ? $link['id']
                    : 'hnav-' . Str::lower(Str::random(6)),
                'label' => $label,
                'url' => $url,
            ];
        }

        $footerRaw = is_array($rawTheme['footer'] ?? null) ? $rawTheme['footer'] : [];
        $footerLayout = isset($footerRaw['layout']) && in_array($footerRaw['layout'], ['simple', 'columns-2', 'columns-3', 'columns-4'], true)
            ? $footerRaw['layout']
            : 'simple';
        $footerBg = isset($footerRaw['backgroundColor']) && is_string($footerRaw['backgroundColor']) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $footerRaw['backgroundColor'])
            ? strtoupper($footerRaw['backgroundColor'])
            : null;
        $footerText = isset($footerRaw['textColor']) && is_string($footerRaw['textColor']) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $footerRaw['textColor'])
            ? strtoupper($footerRaw['textColor'])
            : null;
        $footerLinks = [];
        foreach (array_slice(is_array($footerRaw['links'] ?? null) ? $footerRaw['links'] : [], 0, 14) as $idx => $link) {
            if (! is_array($link)) {
                continue;
            }
            $label = trim((string) ($link['label'] ?? ''));
            $url = trim((string) ($link['url'] ?? ''));
            if ($label === '' && $url === '') {
                continue;
            }
            if ($label === '' || mb_strlen($label) > 60) {
                $errors["theme.footer.links.{$idx}.label"] = 'Footer link labels must be between 1 and 60 characters.';
                continue;
            }
            if (! self::isSafeStorefrontUrl($url)) {
                $errors["theme.footer.links.{$idx}.url"] = 'Footer links must use https://, /, or #.';
                continue;
            }
            $type = in_array($link['type'] ?? 'custom', ['social', 'policy', 'custom'], true) ? $link['type'] : 'custom';
            $id = isset($link['id']) && is_string($link['id']) && preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $link['id'])
                ? $link['id']
                : 'link-' . Str::lower(Str::random(7));

            $footerLinks[] = [
                'id' => $id,
                'type' => $type,
                'label' => $label,
                'url' => $url,
            ];
        }

        $footerColumns = [];
        foreach (array_slice(is_array($footerRaw['columns'] ?? null) ? $footerRaw['columns'] : [], 0, 3) as $cIdx => $col) {
            if (! is_array($col)) {
                continue;
            }
            $colLinks = [];
            foreach (array_slice(is_array($col['links'] ?? null) ? $col['links'] : [], 0, 6) as $lIdx => $cl) {
                if (! is_array($cl)) {
                    continue;
                }
                $clLabel = trim((string) ($cl['label'] ?? ''));
                $clUrl = trim((string) ($cl['url'] ?? ''));
                if ($clLabel === '' && $clUrl === '') {
                    continue;
                }
                if ($clLabel === '' || ! self::isSafeStorefrontUrl($clUrl)) {
                    $errors["theme.footer.columns.{$cIdx}.links.{$lIdx}"] = 'Footer column links require a label and safe https://, /, or # URL.';
                    continue;
                }
                $colLinks[] = [
                    'id' => isset($cl['id']) && is_string($cl['id']) && preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $cl['id'])
                        ? $cl['id']
                        : 'fcol-lnk-' . Str::lower(Str::random(6)),
                    'label' => Str::limit($clLabel, 48, ''),
                    'url' => $clUrl,
                ];
            }
            $footerColumns[] = [
                'id' => isset($col['id']) && is_string($col['id']) && preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $col['id'])
                    ? $col['id']
                    : 'fcol-' . Str::lower(Str::random(6)),
                'heading' => Str::limit(trim((string) ($col['heading'] ?? 'Quick Links')), 60, ''),
                'text' => Str::limit(trim((string) ($col['text'] ?? '')), 220, ''),
                'links' => $colLinks,
            ];
        }

        $knownMediaPaths = $this->knownStoreMediaPaths($store);
        $brandPaths = [];
        foreach (['logoPath' => $store->logo_path, 'coverImagePath' => $store->cover_image_path, 'landingCardImagePath' => $store->landing_card_image_path] as $key => $currentPath) {
            if (array_key_exists($key, $rawTheme)) {
                $candidate = $rawTheme[$key];
                if ($candidate === null || $candidate === '') {
                    $brandPaths[$key] = $currentPath;
                } elseif (is_string($candidate) && ($candidate === $currentPath || in_array($candidate, $knownMediaPaths, true))) {
                    $brandPaths[$key] = $candidate;
                } else {
                    $brandPaths[$key] = $currentPath;
                }
            } else {
                $brandPaths[$key] = $currentPath;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_merge($colors, $brandPaths, [
            'tagline' => Str::limit(trim((string) ($rawTheme['tagline'] ?? $store->tagline ?? '')), 100, ''),
            'bio' => Str::limit(trim((string) ($rawTheme['bio'] ?? $store->bio ?? '')), 500, ''),
            'announcementBanner' => Str::limit(trim((string) ($rawTheme['announcementBanner'] ?? $store->announcement_banner ?? '')), 140, ''),
            'colorPreset' => $colorPreset,
            'headingFont' => $headingFont,
            'bodyFont' => $bodyFont,
            'bannerStyle' => $bannerStyle,
            'layoutStyle' => $layoutStyle,
            'buttonRadius' => $buttonRadius,
            'cardStyle' => $cardStyle,
            'containerWidth' => $containerWidth,
            'header' => [
                'variant' => $headerVariant,
                'sticky' => array_key_exists('sticky', $headerRaw) ? (bool) $headerRaw['sticky'] : true,
                'showSearch' => (bool) ($headerRaw['showSearch'] ?? false),
                'showAllShopsLink' => array_key_exists('showAllShopsLink', $headerRaw) ? (bool) $headerRaw['showAllShopsLink'] : true,
                'announcementText' => Str::limit(trim((string) ($headerRaw['announcementText'] ?? '')), 140, ''),
                'announcementBg' => $headerAnnouncementBg,
                'announcementTextColor' => $headerAnnouncementTextColor,
                'navLinks' => $headerNavLinks,
            ],
            'footer' => [
                'layout' => $footerLayout,
                'tagline' => Str::limit(trim((string) ($footerRaw['tagline'] ?? '')), 220, ''),
                'showSocials' => array_key_exists('showSocials', $footerRaw) ? (bool) $footerRaw['showSocials'] : true,
                'showHoursSummary' => array_key_exists('showHoursSummary', $footerRaw) ? (bool) $footerRaw['showHoursSummary'] : true,
                'showPagesNav' => array_key_exists('showPagesNav', $footerRaw) ? (bool) $footerRaw['showPagesNav'] : true,
                'backgroundColor' => $footerBg,
                'textColor' => $footerText,
                'columns' => $footerColumns,
                'copyrightText' => Str::limit(trim((string) ($footerRaw['copyrightText'] ?? '')), 180, ''),
                'links' => $footerLinks,
            ],
        ]);
    }

    public static function isSafeStorefrontUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        if (str_starts_with($url, '#') && preg_match('/^#[a-zA-Z0-9_-]{1,80}$/D', $url)) {
            return true;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return true;
        }

        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && filled($parts['host'] ?? null);
    }

    public static function isSafeGradient(string $value): bool
    {
        $trimmed = trim($value);
        if (mb_strlen($trimmed) > 260) {
            return false;
        }
        if (preg_match('/[;{}<>\\\\]|url\s*\(|expression\s*\(|javascript:/i', $trimmed)) {
            return false;
        }

        return (bool) preg_match('/^(?:linear|radial)-gradient\(\s*[a-zA-Z0-9#%.,\s-]+\)$/D', $trimmed);
    }

    /**
     * @param  array<string, mixed>  $rawNode
     * @param  array<string, bool>  $seenIds
     * @param  array<int, string>  $knownMediaPaths
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private function sanitizeNode(
        array $rawNode,
        int $depth,
        string $path,
        array &$seenIds,
        int &$blockCount,
        int &$visibleCatalogCount,
        array $knownMediaPaths,
        array &$errors,
        bool $parentVisible,
    ): array {
        $blockCount++;

        if ($depth > self::MAX_DEPTH) {
            $errors[$path] = 'Blocks cannot be nested deeper than ' . self::MAX_DEPTH . ' levels.';
        }

        $rawId = trim((string) ($rawNode['id'] ?? ''));
        if ($rawId === '' || ! preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $rawId)) {
            $rawId = 'blk_' . Str::lower(Str::random(8));
        }
        if (isset($seenIds[$rawId])) {
            $rawId = $rawId . '_' . Str::lower(Str::random(4));
        }
        $seenIds[$rawId] = true;

        $type = (string) ($rawNode['type'] ?? '');
        if (! in_array($type, self::allowedBlockTypes(), true)) {
            $errors["{$path}.type"] = "Unsupported block type '{$type}'.";
            $type = 'section';
        }

        $visRaw = is_array($rawNode['visibility'] ?? null) ? $rawNode['visibility'] : [];
        $visibility = [
            'desktop' => array_key_exists('desktop', $visRaw) ? (bool) $visRaw['desktop'] : true,
            'tablet' => array_key_exists('tablet', $visRaw) ? (bool) $visRaw['tablet'] : true,
            'mobile' => array_key_exists('mobile', $visRaw) ? (bool) $visRaw['mobile'] : true,
        ];
        $isNodeVisibleAnywhere = $parentVisible && ($visibility['desktop'] || $visibility['tablet'] || $visibility['mobile']);

        if (in_array($type, ['catalog', 'product_showcase', 'menu_board'], true) && $isNodeVisibleAnywhere) {
            $visibleCatalogCount++;
        }

        $label = isset($rawNode['label']) && is_string($rawNode['label']) && trim($rawNode['label']) !== ''
            ? Str::limit(trim($rawNode['label']), 60, '')
            : null;
        $locked = (bool) ($rawNode['locked'] ?? false);

        $props = $this->sanitizeProps(
            type: $type,
            rawProps: is_array($rawNode['props'] ?? null) ? $rawNode['props'] : [],
            knownMediaPaths: $knownMediaPaths,
            path: "{$path}.props",
            errors: $errors,
        );

        $rawStyle = is_array($rawNode['style'] ?? null) ? $rawNode['style'] : [];
        $style = [
            'base' => $this->sanitizeStyleLayer(is_array($rawStyle['base'] ?? null) ? $rawStyle['base'] : [], $knownMediaPaths),
        ];
        foreach (['tablet', 'mobile', 'hover'] as $layer) {
            if (is_array($rawStyle[$layer] ?? null)) {
                $cleaned = $this->sanitizeStyleLayer($rawStyle[$layer], $knownMediaPaths);
                if ($cleaned !== []) {
                    $style[$layer] = $cleaned;
                }
            }
        }

        $partStyles = [];
        if (is_array($rawNode['partStyles'] ?? null)) {
            foreach ($rawNode['partStyles'] as $partKey => $partLayers) {
                if (! is_string($partKey) || ! preg_match('/^[a-zA-Z0-9:_-]{1,48}$/D', $partKey) || ! is_array($partLayers)) {
                    continue;
                }
                $cleanPart = [];
                foreach (['base', 'tablet', 'mobile', 'hover'] as $layer) {
                    if (is_array($partLayers[$layer] ?? null)) {
                        $cleaned = $this->sanitizeStyleLayer($partLayers[$layer], $knownMediaPaths);
                        if ($cleaned !== []) {
                            $cleanPart[$layer] = $cleaned;
                        }
                    }
                }
                if ($cleanPart !== []) {
                    $partStyles[$partKey] = $cleanPart;
                }
            }
        }

        $children = [];
        if (in_array($type, self::CONTAINER_TYPES, true) && is_array($rawNode['children'] ?? null)) {
            if ($depth >= self::MAX_DEPTH && count($rawNode['children']) > 0) {
                $errors["{$path}.children"] = 'Blocks cannot be nested deeper than ' . self::MAX_DEPTH . ' levels.';
            } else {
                foreach (array_values($rawNode['children']) as $childIdx => $rawChild) {
                    if (! is_array($rawChild)) {
                        continue;
                    }
                    $children[] = $this->sanitizeNode(
                        rawNode: $rawChild,
                        depth: $depth + 1,
                        path: "{$path}.children.{$childIdx}",
                        seenIds: $seenIds,
                        blockCount: $blockCount,
                        visibleCatalogCount: $visibleCatalogCount,
                        knownMediaPaths: $knownMediaPaths,
                        errors: $errors,
                        parentVisible: $isNodeVisibleAnywhere,
                    );
                }
            }
        }

        $result = [
            'id' => $rawId,
            'type' => $type,
            'visibility' => $visibility,
            'props' => $props,
            'style' => $style,
        ];

        if ($label !== null) {
            $result['label'] = $label;
        }
        if ($locked) {
            $result['locked'] = true;
        }
        if ($partStyles !== []) {
            $result['partStyles'] = $partStyles;
        }
        if (in_array($type, self::CONTAINER_TYPES, true)) {
            $result['children'] = $children;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $rawProps
     * @param  array<int, string>  $knownMediaPaths
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private function sanitizeProps(
        string $type,
        array $rawProps,
        array $knownMediaPaths,
        string $path,
        array &$errors,
    ): array {
        $clean = [];

        $textLimits = [
            'eyebrow' => 100,
            'heading' => 180,
            'title' => 160,
            'subtitle' => 240,
            'text' => 2500,
            'description' => 2500,
            'caption' => 200,
            'altText' => 180,
            'primaryButtonLabel' => 60,
            'secondaryButtonLabel' => 60,
            'buttonLabel' => 60,
            'label' => 80,
            'icon' => 32,
            'subcategory' => 80,
            'couponCode' => 40,
            'discountLabel' => 80,
            'targetDate' => 40,
            'beforeLabel' => 40,
            'afterLabel' => 40,
            'separator' => 16,
        ];

        foreach ($textLimits as $key => $maxLen) {
            if (array_key_exists($key, $rawProps) && ($rawProps[$key] === null || is_scalar($rawProps[$key]))) {
                $clean[$key] = $rawProps[$key] === null ? '' : Str::limit((string) $rawProps[$key], $maxLen, '');
            }
        }

        foreach (['buttonUrl', 'primaryButtonUrl', 'secondaryButtonUrl', 'linkUrl', 'href'] as $urlKey) {
            if (array_key_exists($urlKey, $rawProps) && is_string($rawProps[$urlKey])) {
                $trimmed = trim($rawProps[$urlKey]);
                if ($trimmed === '') {
                    $clean[$urlKey] = '';
                } elseif (self::isSafeStorefrontUrl($trimmed)) {
                    $clean[$urlKey] = Str::limit($trimmed, 500, '');
                } else {
                    $errors["{$path}.{$urlKey}"] = 'Links must start with https://, /, or #.';
                }
            }
        }

        foreach (['imagePath', 'beforeImagePath', 'afterImagePath'] as $imgKey) {
            if (array_key_exists($imgKey, $rawProps)) {
                $imgPath = $rawProps[$imgKey];
                if ($imgPath === null || $imgPath === '') {
                    $clean[$imgKey] = null;
                } elseif (is_string($imgPath) && in_array($imgPath, $knownMediaPaths, true)) {
                    $clean[$imgKey] = $imgPath;
                }
            }
        }

        if (isset($rawProps['focalX']) && is_numeric($rawProps['focalX'])) {
            $clean['focalX'] = max(0, min(100, (int) round((float) $rawProps['focalX'])));
        }
        if (isset($rawProps['focalY']) && is_numeric($rawProps['focalY'])) {
            $clean['focalY'] = max(0, min(100, (int) round((float) $rawProps['focalY'])));
        }

        $enumProps = [
            'level' => ['h1', 'h2', 'h3', 'h4'],
            'variant' => ['primary', 'secondary', 'outline', 'ghost', 'soft', 'card', 'banner'],
            'layout' => ['default', 'wide', 'full', 'split', 'card', 'narrow'],
            'preset' => ['1-col', '2-equal', '3-equal', '4-equal', '60-40', '40-60', '70-30', '30-70', 'bento-3'],
            'mobileLayout' => ['stack', '2-col', 'reverse'],
            'tabletLayout' => ['keep', '2-col', 'stack'],
            'direction' => ['vertical', 'horizontal'],
            'aspectRatio' => ['auto', '1:1', '4:5', '4:3', '16:9', '21:9'],
            'lineStyle' => ['solid', 'dashed', 'dotted', 'gradient'],
            'spacing' => ['compact', 'normal', 'spacious'],
            'alignment' => ['left', 'center', 'right'],
            'smartQuery' => ['promo_priority', 'on_promo', 'newest', 'in_stock', 'preorders', 'subcategory', 'price_asc', 'price_desc'],
            'mode' => ['smart_products', 'custom_slides', 'auto', 'custom'],
            'displayMode' => ['carousel', 'grid', 'masonry', 'summary'],
        ];

        foreach ($enumProps as $propKey => $allowedValues) {
            if (isset($rawProps[$propKey]) && is_string($rawProps[$propKey]) && in_array($rawProps[$propKey], $allowedValues, true)) {
                $clean[$propKey] = $rawProps[$propKey];
            }
        }

        foreach (['defaultOpen', 'openInNewTab', 'wrap', 'fullWidth', 'showSearch', 'showSort', 'autoplay', 'pauseOnHover', 'showPrices', 'showAddButton'] as $boolKey) {
            if (array_key_exists($boolKey, $rawProps)) {
                $clean[$boolKey] = (bool) $rawProps[$boolKey];
            }
        }

        foreach (['height', 'columns', 'perPage', 'limit', 'maxSlides', 'speed', 'initialPosition'] as $intKey) {
            if (isset($rawProps[$intKey]) && is_numeric($rawProps[$intKey])) {
                $clean[$intKey] = max(1, min(600, (int) $rawProps[$intKey]));
            }
        }
        if (isset($rawProps['productId']) && is_numeric($rawProps['productId'])) {
            $clean['productId'] = max(0, (int) $rawProps['productId']);
        }

        if (in_array($type, ['icon_list', 'trust_bar'], true) && is_array($rawProps['items'] ?? null)) {
            $items = [];
            foreach (array_slice($rawProps['items'], 0, 16) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $items[] = [
                    'id' => isset($item['id']) && is_string($item['id']) && preg_match('/^[a-zA-Z0-9_-]{2,36}$/D', $item['id'])
                        ? $item['id']
                        : 'item_' . Str::lower(Str::random(6)),
                    'icon' => Str::limit(trim((string) ($item['icon'] ?? 'check')), 30, ''),
                    'title' => Str::limit(trim((string) ($item['title'] ?? '')), 100, ''),
                    'text' => Str::limit(trim((string) ($item['text'] ?? '')), 220, ''),
                ];
            }
            $clean['items'] = $items;
        }

        if ($type === 'tabs' && is_array($rawProps['tabs'] ?? null)) {
            $tabs = [];
            foreach (array_slice($rawProps['tabs'], 0, 8) as $tab) {
                if (! is_array($tab)) {
                    continue;
                }
                $tabs[] = [
                    'id' => isset($tab['id']) && is_string($tab['id']) && preg_match('/^[a-zA-Z0-9_-]{2,36}$/D', $tab['id'])
                        ? $tab['id']
                        : 'tab_' . Str::lower(Str::random(6)),
                    'label' => Str::limit(trim((string) ($tab['label'] ?? 'Tab')), 50, ''),
                ];
            }
            $clean['tabs'] = $tabs;
        }

        if ($type === 'catalog' && is_array($rawProps['sampleOverrides'] ?? null)) {
            $overrides = [];
            foreach ($rawProps['sampleOverrides'] as $sampleKey => $sampleVal) {
                if (is_string($sampleKey) && is_string($sampleVal) && preg_match('/^sample-(?:category|name|description|price|button)-[1-3]$/D', $sampleKey)) {
                    $overrides[$sampleKey] = Str::limit($sampleVal, 240, '');
                }
            }
            if ($overrides !== []) {
                $clean['sampleOverrides'] = $overrides;
            }
        }

        if ($type === 'hero_carousel' && is_array($rawProps['slides'] ?? null)) {
            $slides = [];
            foreach (array_slice($rawProps['slides'], 0, 6) as $sIdx => $slide) {
                if (! is_array($slide)) {
                    continue;
                }
                $slideUrl = trim((string) ($slide['buttonUrl'] ?? '#shopfront-products'));
                if ($slideUrl !== '' && ! self::isSafeStorefrontUrl($slideUrl)) {
                    $errors["{$path}.slides.{$sIdx}.buttonUrl"] = 'Slide button URL must use https://, /, or #.';
                    $slideUrl = '#shopfront-products';
                }
                $slideImg = $slide['imagePath'] ?? null;
                $slides[] = [
                    'id' => isset($slide['id']) && is_string($slide['id']) && preg_match('/^[a-zA-Z0-9_-]{2,36}$/D', $slide['id'])
                        ? $slide['id']
                        : 'sld_' . Str::lower(Str::random(6)),
                    'eyebrow' => Str::limit(trim((string) ($slide['eyebrow'] ?? '')), 80, ''),
                    'heading' => Str::limit(trim((string) ($slide['heading'] ?? '')), 140, ''),
                    'description' => Str::limit(trim((string) ($slide['description'] ?? '')), 320, ''),
                    'buttonLabel' => Str::limit(trim((string) ($slide['buttonLabel'] ?? 'Shop now')), 50, ''),
                    'buttonUrl' => $slideUrl,
                    'imagePath' => is_string($slideImg) && in_array($slideImg, $knownMediaPaths, true) ? $slideImg : null,
                ];
            }
            $clean['slides'] = $slides;
        }

        if ($type === 'lookbook_gallery' && is_array($rawProps['images'] ?? null)) {
            $galleryImages = [];
            foreach (array_slice($rawProps['images'], 0, 16) as $img) {
                if (! is_array($img)) {
                    continue;
                }
                $p = $img['imagePath'] ?? null;
                if (! is_string($p) || ! in_array($p, $knownMediaPaths, true)) {
                    continue;
                }
                $galleryImages[] = [
                    'id' => isset($img['id']) && is_string($img['id']) && preg_match('/^[a-zA-Z0-9_-]{2,36}$/D', $img['id'])
                        ? $img['id']
                        : 'gal_' . Str::lower(Str::random(6)),
                    'imagePath' => $p,
                    'caption' => Str::limit(trim((string) ($img['caption'] ?? '')), 160, ''),
                    'altText' => Str::limit(trim((string) ($img['altText'] ?? '')), 160, ''),
                    'focalX' => isset($img['focalX']) && is_numeric($img['focalX']) ? max(0, min(100, (int) $img['focalX'])) : 50,
                    'focalY' => isset($img['focalY']) && is_numeric($img['focalY']) ? max(0, min(100, (int) $img['focalY'])) : 50,
                ];
            }
            $clean['images'] = $galleryImages;
        }

        if ($type === 'category_tiles' && is_array($rawProps['tiles'] ?? null)) {
            $tiles = [];
            foreach (array_slice($rawProps['tiles'], 0, 12) as $tIdx => $tile) {
                if (! is_array($tile)) {
                    continue;
                }
                $tileUrl = trim((string) ($tile['url'] ?? ''));
                if ($tileUrl !== '' && ! self::isSafeStorefrontUrl($tileUrl)) {
                    $errors["{$path}.tiles.{$tIdx}.url"] = 'Tile URL must use https://, /, or #.';
                    $tileUrl = '';
                }
                $tileImg = $tile['imagePath'] ?? null;
                $tiles[] = [
                    'id' => isset($tile['id']) && is_string($tile['id']) && preg_match('/^[a-zA-Z0-9_-]{2,36}$/D', $tile['id'])
                        ? $tile['id']
                        : 'til_' . Str::lower(Str::random(6)),
                    'label' => Str::limit(trim((string) ($tile['label'] ?? 'Collection')), 80, ''),
                    'subtitle' => Str::limit(trim((string) ($tile['subtitle'] ?? '')), 120, ''),
                    'url' => $tileUrl,
                    'imagePath' => is_string($tileImg) && in_array($tileImg, $knownMediaPaths, true) ? $tileImg : null,
                ];
            }
            $clean['tiles'] = $tiles;
        }

        if ($type === 'marquee' && is_array($rawProps['marqueeItems'] ?? null)) {
            $mItems = [];
            foreach (array_slice($rawProps['marqueeItems'], 0, 16) as $rawItem) {
                if (is_string($rawItem) && trim($rawItem) !== '') {
                    $mItems[] = Str::limit(trim($rawItem), 120, '');
                }
            }
            $clean['marqueeItems'] = $mItems;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $rawLayer
     * @param  array<int, string>  $knownMediaPaths
     * @return array<string, mixed>
     */
    private function sanitizeStyleLayer(array $rawLayer, array $knownMediaPaths): array
    {
        $clean = [];

        $colorKeys = [
            'color',
            'backgroundColor',
            'surfaceColor',
            'textColor',
            'accentColor',
            'borderColor',
            'backgroundOverlayColor',
            'hoverBackgroundColor',
            'hoverTextColor',
        ];

        foreach ($colorKeys as $key) {
            $val = $rawLayer[$key] ?? null;
            if (is_string($val) && preg_match('/^#[0-9A-Fa-f]{6}(?:[0-9A-Fa-f]{2})?$/D', $val)) {
                $clean[$key] = strtoupper($val);
            }
        }

        if (isset($rawLayer['backgroundGradient']) && is_string($rawLayer['backgroundGradient']) && self::isSafeGradient($rawLayer['backgroundGradient'])) {
            $clean['backgroundGradient'] = trim($rawLayer['backgroundGradient']);
        }

        if (isset($rawLayer['backgroundImagePath']) && is_string($rawLayer['backgroundImagePath']) && in_array($rawLayer['backgroundImagePath'], $knownMediaPaths, true)) {
            $clean['backgroundImagePath'] = $rawLayer['backgroundImagePath'];
        }

        $numericBounds = [
            'fontSize' => [10, 140],
            'fontWeight' => [300, 900],
            'lineHeight' => [0.8, 3.5],
            'letterSpacing' => [-5, 30],
            'wordSpacing' => [-5, 50],
            'borderRadius' => [0, 160],
            'borderWidth' => [0, 20],
            'paddingTop' => [0, 240],
            'paddingRight' => [0, 240],
            'paddingBottom' => [0, 240],
            'paddingLeft' => [0, 240],
            'paddingX' => [0, 240],
            'paddingY' => [0, 240],
            'marginTop' => [-240, 240],
            'marginBottom' => [-240, 240],
            'marginX' => [-240, 240],
            'marginY' => [-240, 240],
            'gap' => [0, 140],
            'columnGap' => [0, 140],
            'rowGap' => [0, 140],
            'width' => [1, 2000],
            'height' => [1, 2000],
            'minWidth' => [1, 2000],
            'maxWidth' => [1, 2000],
            'minHeight' => [1, 2000],
            'maxHeight' => [1, 2000],
            'opacity' => [5, 100],
            'backgroundOverlayOpacity' => [0, 95],
            'backgroundFocalX' => [0, 100],
            'backgroundFocalY' => [0, 100],
            'rotation' => [-180, 180],
            'x' => [0, 100],
            'y' => [0, 100],
            'zIndex' => [0, 1000],
        ];

        foreach ($numericBounds as $key => [$min, $max]) {
            if (isset($rawLayer[$key]) && is_numeric($rawLayer[$key])) {
                $num = (float) $rawLayer[$key];
                $clamped = max($min, min($max, $num));
                $clean[$key] = floor($clamped) === $clamped ? (int) $clamped : round($clamped, 2);
            }
        }

        if (isset($rawLayer['fontFamily']) && is_string($rawLayer['fontFamily']) && in_array($rawLayer['fontFamily'], StoreThemeCatalog::allowedElementFontFamilies(), true)) {
            $clean['fontFamily'] = $rawLayer['fontFamily'];
        }

        $enumStyles = [
            'textAlign' => ['left', 'center', 'right', 'justify'],
            'textTransform' => ['none', 'uppercase', 'lowercase', 'capitalize'],
            'textDecoration' => ['none', 'underline', 'line-through'],
            'textShadow' => ['none', 'soft', 'strong'],
            'borderStyle' => ['none', 'solid', 'dashed', 'dotted', 'double'],
            'boxShadow' => ['none', 'soft', 'medium', 'strong'],
            'overflow' => ['visible', 'hidden', 'auto', 'scroll'],
            'objectFit' => ['cover', 'contain', 'fill', 'none'],
            'display' => ['block', 'inline-block', 'flex', 'grid'],
            'boxSizing' => ['border-box', 'content-box'],
            'flexDirection' => ['row', 'column', 'row-reverse', 'column-reverse'],
            'justifyContent' => ['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly'],
            'alignItems' => ['stretch', 'flex-start', 'center', 'flex-end', 'baseline'],
            'verticalAlign' => ['baseline', 'top', 'middle', 'bottom'],
            'whiteSpace' => ['normal', 'nowrap', 'pre-wrap', 'pre'],
            'wordBreak' => ['normal', 'break-word', 'keep-all'],
            'textOverflow' => ['clip', 'ellipsis'],
            'filter' => ['none', 'bright', 'muted', 'grayscale'],
            'position' => ['flow', 'free'],
            'hoverLift' => ['none', 'subtle', 'lift'],
        ];

        foreach ($enumStyles as $key => $allowed) {
            if (isset($rawLayer[$key]) && is_string($rawLayer[$key]) && in_array($rawLayer[$key], $allowed, true)) {
                $clean[$key] = $rawLayer[$key];
            }
        }

        if (array_key_exists('hidden', $rawLayer) && $rawLayer['hidden'] !== null) {
            $clean['hidden'] = (bool) $rawLayer['hidden'];
        }

        return $clean;
    }

    /**
     * @param  array<int, mixed>  $rawStickers
     * @param  array<int, string>  $knownMediaPaths
     * @param  array<string, string>  $errors
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeStickers(array $rawStickers, array $knownMediaPaths, array &$errors): array
    {
        $stickers = [];
        $seenIds = [];

        foreach (array_slice(array_values($rawStickers), 0, self::MAX_STICKERS) as $idx => $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $id = isset($raw['id']) && is_string($raw['id']) && preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $raw['id'])
                ? $raw['id']
                : 'sticker_' . Str::lower(Str::random(7));
            if (isset($seenIds[$id])) {
                $id .= '_' . Str::lower(Str::random(4));
            }
            $seenIds[$id] = true;

            $emoji = isset($raw['emoji']) && is_string($raw['emoji']) && in_array($raw['emoji'], StorefrontLayout::STICKER_OPTIONS, true)
                ? $raw['emoji']
                : null;
            $imagePath = isset($raw['imagePath']) && is_string($raw['imagePath']) && in_array($raw['imagePath'], $knownMediaPaths, true)
                ? $raw['imagePath']
                : null;

            if ($emoji === null && $imagePath === null) {
                $errors["stickers.{$idx}"] = 'Sticker must have an emoji or uploaded Media Library image.';
                continue;
            }

            $sectionId = isset($raw['sectionId']) && is_string($raw['sectionId']) && preg_match('/^[a-zA-Z0-9_-]{2,48}$/D', $raw['sectionId'])
                ? $raw['sectionId']
                : null;

            $stickers[] = [
                'id' => $id,
                'emoji' => $imagePath !== null ? null : $emoji,
                'imagePath' => $imagePath,
                'sectionId' => $sectionId,
                'hideOnMobile' => (bool) ($raw['hideOnMobile'] ?? false),
                'x' => isset($raw['x']) && is_numeric($raw['x']) ? round(max(0, min(100, (float) $raw['x'])), 2) : 50.0,
                'y' => isset($raw['y']) && is_numeric($raw['y']) ? round(max(0, min(100, (float) $raw['y'])), 2) : 30.0,
                'size' => isset($raw['size']) && is_numeric($raw['size']) ? max(24, min(280, (int) $raw['size'])) : 72,
                'rotation' => isset($raw['rotation']) && is_numeric($raw['rotation']) ? round(max(-180, min(180, (float) $raw['rotation'])), 1) : 0.0,
            ];
        }

        return $stickers;
    }

    /**
     * Collect all valid image storage paths belonging to this store (Media Library + legacy layout_config + brand images + existing StorePage trees).
     *
     * @return array<int, string>
     */
    public function knownStoreMediaPaths(Store $store): array
    {
        $paths = $store->mediaAssets()->pluck('path')->all();

        foreach ([$store->logo_path, $store->cover_image_path, $store->landing_card_image_path] as $brandPath) {
            if (is_string($brandPath) && $brandPath !== '') {
                $paths[] = $brandPath;
            }
        }

        $v1 = $store->layout_config;
        if (is_array($v1)) {
            foreach ($v1['sections'] ?? [] as $sec) {
                $p = data_get($sec, 'content.imagePath');
                if (is_string($p) && $p !== '') {
                    $paths[] = $p;
                }
            }
            foreach ($v1['stickers'] ?? [] as $st) {
                $p = data_get($st, 'imagePath');
                if (is_string($p) && $p !== '') {
                    $paths[] = $p;
                }
            }
        }

        foreach ($store->pages()->get(['draft_tree', 'published_tree']) as $page) {
            foreach ([$page->draft_tree, $page->published_tree] as $tree) {
                if (is_array($tree)) {
                    $this->collectPathsFromTree($tree['nodes'] ?? [], $paths);
                    foreach ($tree['stickers'] ?? [] as $st) {
                        $p = data_get($st, 'imagePath');
                        if (is_string($p) && $p !== '') {
                            $paths[] = $p;
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($paths, static fn ($p) => is_string($p) && $p !== '')));
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  array<int, string>  $paths
     */
    private function collectPathsFromTree(array $nodes, array &$paths): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            foreach (['imagePath', 'beforeImagePath', 'afterImagePath'] as $propKey) {
                $img = data_get($node, "props.{$propKey}");
                if (is_string($img) && $img !== '') {
                    $paths[] = $img;
                }
            }
            foreach (['slides', 'images', 'tiles'] as $listKey) {
                foreach (is_array(data_get($node, "props.{$listKey}")) ? data_get($node, "props.{$listKey}") : [] as $entry) {
                    $ep = data_get($entry, 'imagePath');
                    if (is_string($ep) && $ep !== '') {
                        $paths[] = $ep;
                    }
                }
            }
            foreach (['base', 'tablet', 'mobile'] as $layer) {
                $bg = data_get($node, "style.{$layer}.backgroundImagePath");
                if (is_string($bg) && $bg !== '') {
                    $paths[] = $bg;
                }
            }
            if (is_array($node['children'] ?? null)) {
                $this->collectPathsFromTree($node['children'], $paths);
            }
        }
    }
}

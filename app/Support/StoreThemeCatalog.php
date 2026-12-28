<?php

namespace App\Support;

class StoreThemeCatalog
{
    /**
     * Starter color presets available to BOTH Shop Basic and Shop Pro plans.
     *
     * @var array<string, array{
     *   key: string,
     *   label: string,
     *   description: string,
     *   accent_color: string,
     *   background_color: string,
     *   surface_color: string,
     *   text_color: string,
     *   muted_text_color: string,
     *   border_color: string
     * }>
     */
    public const COLOR_PRESETS = [
        'campus_emerald' => [
            'key' => 'campus_emerald',
            'label' => 'Campus Emerald',
            'description' => 'Clean emerald and crisp slate default',
            'accent_color' => '#059669',
            'background_color' => '#F8FAFC',
            'surface_color' => '#FFFFFF',
            'text_color' => '#0F172A',
            'muted_text_color' => '#64748B',
            'border_color' => '#E2E8F0',
        ],
        'sage_boutique' => [
            'key' => 'sage_boutique',
            'label' => 'Sage Boutique',
            'description' => 'Soft botanical greens on warm cream',
            'accent_color' => '#2F6F55',
            'background_color' => '#F5F7F4',
            'surface_color' => '#FFFFFF',
            'text_color' => '#1B2E25',
            'muted_text_color' => '#5C7066',
            'border_color' => '#DCE6DF',
        ],
        'warm_terracotta' => [
            'key' => 'warm_terracotta',
            'label' => 'Warm Terracotta',
            'description' => 'Appetizing spice and warm cream tones',
            'accent_color' => '#C2410C',
            'background_color' => '#FFFBF6',
            'surface_color' => '#FFFFFF',
            'text_color' => '#291811',
            'muted_text_color' => '#785B4A',
            'border_color' => '#F0E4D7',
        ],
        'coffee_cream' => [
            'key' => 'coffee_cream',
            'label' => 'Coffee & Cream',
            'description' => 'Cozy espresso accents on oat paper',
            'accent_color' => '#854D0E',
            'background_color' => '#FAF7F2',
            'surface_color' => '#FFFFFF',
            'text_color' => '#271C12',
            'muted_text_color' => '#706050',
            'border_color' => '#EAE0D5',
        ],
        'royal_indigo' => [
            'key' => 'royal_indigo',
            'label' => 'Royal Indigo',
            'description' => 'Sharp academic indigo and cool ice',
            'accent_color' => '#4338CA',
            'background_color' => '#F8FAFF',
            'surface_color' => '#FFFFFF',
            'text_color' => '#1E1B4B',
            'muted_text_color' => '#5B5E80',
            'border_color' => '#E0E7FF',
        ],
        'blush_studio' => [
            'key' => 'blush_studio',
            'label' => 'Blush Studio',
            'description' => 'Editorial berry rose on soft pearl',
            'accent_color' => '#BE185D',
            'background_color' => '#FFF8FB',
            'surface_color' => '#FFFFFF',
            'text_color' => '#3B0D24',
            'muted_text_color' => '#7A5065',
            'border_color' => '#F7DFEA',
        ],
        'sunset_gold' => [
            'key' => 'sunset_gold',
            'label' => 'Sunset Gold',
            'description' => 'Rich amber gold on ivory',
            'accent_color' => '#B45309',
            'background_color' => '#FFFDF7',
            'surface_color' => '#FFFFFF',
            'text_color' => '#291E0B',
            'muted_text_color' => '#75664B',
            'border_color' => '#EFE5CE',
        ],
        'monochrome_ink' => [
            'key' => 'monochrome_ink',
            'label' => 'Monochrome Ink',
            'description' => 'Minimalist editorial black and white',
            'accent_color' => '#111827',
            'background_color' => '#FAFAFA',
            'surface_color' => '#FFFFFF',
            'text_color' => '#090D16',
            'muted_text_color' => '#6B7280',
            'border_color' => '#E5E7EB',
        ],
        'midnight_drop' => [
            'key' => 'midnight_drop',
            'label' => 'Midnight Drop',
            'description' => 'Sleek dark mode with electric emerald',
            'accent_color' => '#10B981',
            'background_color' => '#0B1120',
            'surface_color' => '#131C31',
            'text_color' => '#F8FAFC',
            'muted_text_color' => '#94A3B8',
            'border_color' => '#1E293B',
        ],
        'cyber_ocean' => [
            'key' => 'cyber_ocean',
            'label' => 'Cyber Ocean',
            'description' => 'High-contrast deep navy and sky cyan',
            'accent_color' => '#0284C7',
            'background_color' => '#09131F',
            'surface_color' => '#102033',
            'text_color' => '#F0F9FF',
            'muted_text_color' => '#93B3CC',
            'border_color' => '#1D3552',
        ],
    ];

    /**
     * Curated Google Fonts available to BOTH Shop Basic and Shop Pro plans.
     *
     * @var array<string, array{name: string, category: string, stack: string, googleParam: string|null}>
     */
    public const GOOGLE_FONTS = [
        'Manrope' => [
            'name' => 'Manrope',
            'category' => 'Sans-serif',
            'stack' => "'Manrope', sans-serif",
            'googleParam' => null, // Already bundled globally in app.css
        ],
        'DM Sans' => [
            'name' => 'DM Sans',
            'category' => 'Sans-serif',
            'stack' => "'DM Sans', sans-serif",
            'googleParam' => null, // Already bundled globally in app.css
        ],
        'Inter' => [
            'name' => 'Inter',
            'category' => 'Sans-serif',
            'stack' => "'Inter', sans-serif",
            'googleParam' => 'Inter:wght@400;500;600;700;800',
        ],
        'Plus Jakarta Sans' => [
            'name' => 'Plus Jakarta Sans',
            'category' => 'Sans-serif',
            'stack' => "'Plus Jakarta Sans', sans-serif",
            'googleParam' => 'Plus+Jakarta+Sans:wght@400;500;600;700;800',
        ],
        'Outfit' => [
            'name' => 'Outfit',
            'category' => 'Display Sans',
            'stack' => "'Outfit', sans-serif",
            'googleParam' => 'Outfit:wght@400;500;600;700;800',
        ],
        'Space Grotesk' => [
            'name' => 'Space Grotesk',
            'category' => 'Tech Display',
            'stack' => "'Space Grotesk', sans-serif",
            'googleParam' => 'Space+Grotesk:wght@400;500;600;700',
        ],
        'Syne' => [
            'name' => 'Syne',
            'category' => 'Editorial Display',
            'stack' => "'Syne', sans-serif",
            'googleParam' => 'Syne:wght@500;600;700;800',
        ],
        'Sora' => [
            'name' => 'Sora',
            'category' => 'Modern Sans',
            'stack' => "'Sora', sans-serif",
            'googleParam' => 'Sora:wght@400;500;600;700;800',
        ],
        'Poppins' => [
            'name' => 'Poppins',
            'category' => 'Geometric Sans',
            'stack' => "'Poppins', sans-serif",
            'googleParam' => 'Poppins:wght@400;500;600;700;800',
        ],
        'Montserrat' => [
            'name' => 'Montserrat',
            'category' => 'Geometric Sans',
            'stack' => "'Montserrat', sans-serif",
            'googleParam' => 'Montserrat:wght@400;500;600;700;800',
        ],
        'Rubik' => [
            'name' => 'Rubik',
            'category' => 'Friendly Sans',
            'stack' => "'Rubik', sans-serif",
            'googleParam' => 'Rubik:wght@400;500;600;700;800',
        ],
        'Playfair Display' => [
            'name' => 'Playfair Display',
            'category' => 'Editorial Serif',
            'stack' => "'Playfair Display', Georgia, serif",
            'googleParam' => 'Playfair+Display:wght@500;600;700;800',
        ],
        'Fraunces' => [
            'name' => 'Fraunces',
            'category' => 'Warm Serif',
            'stack' => "'Fraunces', Georgia, serif",
            'googleParam' => 'Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700;9..144,800',
        ],
        'Cormorant Garamond' => [
            'name' => 'Cormorant Garamond',
            'category' => 'Luxury Serif',
            'stack' => "'Cormorant Garamond', Georgia, serif",
            'googleParam' => 'Cormorant+Garamond:wght@500;600;700',
        ],
        'Lora' => [
            'name' => 'Lora',
            'category' => 'Readable Serif',
            'stack' => "'Lora', Georgia, serif",
            'googleParam' => 'Lora:wght@400;500;600;700',
        ],
        'Libre Baskerville' => [
            'name' => 'Libre Baskerville',
            'category' => 'Classic Serif',
            'stack' => "'Libre Baskerville', Georgia, serif",
            'googleParam' => 'Libre+Baskerville:wght@400;700',
        ],
    ];

    /**
     * One-click curated Display + Body font pairings.
     *
     * @var array<int, array{key: string, label: string, vibe: string, headingFont: string, bodyFont: string}>
     */
    public const FONT_PAIRINGS = [
        ['key' => 'campus_default', 'label' => 'Campus Clean', 'vibe' => 'Modern & balanced', 'headingFont' => 'Manrope', 'bodyFont' => 'DM Sans'],
        ['key' => 'editorial_luxe', 'label' => 'Editorial Luxe', 'vibe' => 'Fashion & beauty', 'headingFont' => 'Playfair Display', 'bodyFont' => 'Plus Jakarta Sans'],
        ['key' => 'streetwear_bold', 'label' => 'Streetwear Drop', 'vibe' => 'Bold & expressive', 'headingFont' => 'Syne', 'bodyFont' => 'Space Grotesk'],
        ['key' => 'tech_precision', 'label' => 'Tech Precision', 'vibe' => 'Gadgets & digital', 'headingFont' => 'Space Grotesk', 'bodyFont' => 'Inter'],
        ['key' => 'warm_artisan', 'label' => 'Warm Artisan', 'vibe' => 'Food, crafts & cafe', 'headingFont' => 'Fraunces', 'bodyFont' => 'DM Sans'],
        ['key' => 'studio_minimal', 'label' => 'Studio Minimal', 'vibe' => 'Clean & airy', 'headingFont' => 'Outfit', 'bodyFont' => 'Inter'],
        ['key' => 'classic_scholar', 'label' => 'Classic Scholar', 'vibe' => 'Books & stationery', 'headingFont' => 'Libre Baskerville', 'bodyFont' => 'Lora'],
        ['key' => 'boutique_grace', 'label' => 'Boutique Grace', 'vibe' => 'Jewelry & skincare', 'headingFont' => 'Cormorant Garamond', 'bodyFont' => 'Montserrat'],
        ['key' => 'friendly_pop', 'label' => 'Friendly Pop', 'vibe' => 'Snacks & essentials', 'headingFont' => 'Poppins', 'bodyFont' => 'Rubik'],
        ['key' => 'startup_crisp', 'label' => 'Startup Crisp', 'vibe' => 'Services & bookings', 'headingFont' => 'Sora', 'bodyFont' => 'Plus Jakarta Sans'],
    ];

    /** @return array<int, array<string, string>> */
    public static function colorPresetsList(): array
    {
        return array_values(self::COLOR_PRESETS);
    }

    /** @return array<int, array<string, string|null>> */
    public static function googleFontsList(): array
    {
        return array_values(self::GOOGLE_FONTS);
    }

    /** @return array<int, string> */
    public static function allowedFontNames(): array
    {
        return array_keys(self::GOOGLE_FONTS);
    }

    /**
     * All allowed CSS font-family strings (both curated Google Font names/stacks and legacy v1 stacks).
     *
     * @return array<int, string>
     */
    public static function allowedElementFontFamilies(): array
    {
        $stacks = array_map(
            static fn (array $font): string => $font['stack'],
            array_values(self::GOOGLE_FONTS),
        );

        return array_values(array_unique([
            ...array_keys(self::GOOGLE_FONTS),
            ...$stacks,
            'Inter, sans-serif',
            'Arial, sans-serif',
            'Georgia, serif',
            'system-ui, sans-serif',
        ]));
    }

    public static function fontStackFor(?string $fontName, string $defaultStack): string
    {
        if (! is_string($fontName) || $fontName === '') {
            return $defaultStack;
        }

        if (isset(self::GOOGLE_FONTS[$fontName])) {
            return self::GOOGLE_FONTS[$fontName]['stack'];
        }

        foreach (self::GOOGLE_FONTS as $meta) {
            if ($meta['stack'] === $fontName) {
                return $meta['stack'];
            }
        }

        return $defaultStack;
    }

    /**
     * Build a dynamic Google Fonts CSS2 URL for only the non-default Google Fonts used by a storefront.
     *
     * @param  array<int, string|null>  $fontNamesOrStacks
     */
    public static function googleFontsUrl(array $fontNamesOrStacks): ?string
    {
        $params = [];

        foreach ($fontNamesOrStacks as $candidate) {
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }
            $trimmed = trim($candidate);

            if (isset(self::GOOGLE_FONTS[$trimmed])) {
                $param = self::GOOGLE_FONTS[$trimmed]['googleParam'];
                if ($param !== null) {
                    $params[$param] = true;
                }
                continue;
            }

            foreach (self::GOOGLE_FONTS as $meta) {
                if ($meta['stack'] === $trimmed || str_contains($trimmed, $meta['name'])) {
                    if ($meta['googleParam'] !== null) {
                        $params[$meta['googleParam']] = true;
                    }
                }
            }
        }

        if ($params === []) {
            return null;
        }

        $familyQuery = implode('&', array_map(
            static fn (string $family): string => 'family=' . $family,
            array_keys($params),
        ));

        return 'https://fonts.googleapis.com/css2?' . $familyQuery . '&display=swap';
    }
}

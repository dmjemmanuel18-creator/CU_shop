<?php

namespace App\Support;

use App\Models\Store;
use Illuminate\Support\Str;

class StorefrontLayout
{
    public const VERSION = 1;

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

        $config = [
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

        return $config;
    }

    public static function footerFor(Store $store, ?array $layout = null): array
    {
        $layout ??= self::forStore($store);
        $savedLinks = $layout['footer']['links'] ?? [];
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

        return [
            'logoUrl' => $store->logo_url,
            'shopName' => $store->name,
            'shopSlug' => $store->slug,
            'elements' => is_array($layout['elements'] ?? null) ? $layout['elements'] : [],
            'copyrightText' => filled($layout['footer']['copyrightText'] ?? null)
                ? $layout['footer']['copyrightText']
                : '© ' . now()->year . ' ' . $store->name,
            'links' => array_values([...$socialLinks, ...$extraLinks]),
        ];
    }
}

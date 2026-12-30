<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreDesignRevision;
use App\Models\StoreMediaAsset;
use App\Models\StorePage;
use App\Services\ImageUploadService;
use App\Services\PlanBenefitService;
use App\Support\StoreBuilderValidator;
use App\Support\StorefrontLayout;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreBuilderController extends Controller
{
    public function saveDraft(Request $request, Store $store, StoreBuilderValidator $validator): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $data = $request->validate([
            'page_slug' => ['nullable', 'string', 'max:60'],
            'tree' => ['required', 'array'],
            'theme' => ['sometimes', 'array'],
        ]);

        $page = $this->resolvePage($store, $data['page_slug'] ?? 'home');
        $themeInput = is_array($data['theme'] ?? null)
            ? $data['theme']
            : ($store->draft_theme_config ?? StorefrontLayout::themeConfigForStore($store, true));
        // Draft saves allow a blank or work-in-progress canvas without overwriting the live published shop.
        // The visible catalog requirement on the Home page is enforced on publish().
        $cleanTree = $validator->validatePageTree($data['tree'], $store, false);
        $cleanTheme = $validator->validateThemeConfig($themeInput, $store);

        DB::transaction(function () use ($store, $page, $cleanTree, $cleanTheme): void {
            $page->update([
                'draft_tree' => $cleanTree,
            ]);

            $store->forceFill([
                'draft_theme_config' => $cleanTheme,
                'builder_draft_saved_at' => now(),
            ])->save();
        });

        $store->refresh();
        $page->refresh();

        return response()->json([
            'ok' => true,
            'draftSavedAt' => $store->builder_draft_saved_at?->toIso8601String(),
            'hasUnpublishedChanges' => $this->hasUnpublishedChanges($store, $page),
            'page' => $this->formatPagePayload($page),
            'draftTheme' => StorefrontLayout::themeConfigForStore($store, true),
        ]);
    }

    public function applyTemplate(Request $request, Store $store, StoreBuilderValidator $validator): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $validated = $request->validate([
            'template_name' => ['nullable', 'string', 'max:80'],
            'theme' => ['required', 'array'],
            'pages' => ['required', 'array', 'min:1', 'max:' . StorePage::MAX_PAGES_PER_STORE],
            'pages.*.title' => ['required', 'string', 'max:100'],
            'pages.*.slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'pages.*.is_home' => ['sometimes', 'boolean'],
            'pages.*.show_in_nav' => ['sometimes', 'boolean'],
            'pages.*.seo_title' => ['nullable', 'string', 'max:120'],
            'pages.*.seo_description' => ['nullable', 'string', 'max:260'],
            'pages.*.tree' => ['required', 'array'],
        ]);

        $cleanTheme = $validator->validateThemeConfig($validated['theme'], $store);

        // Validate every page tree before writing anything
        $preparedPages = [];
        $hasHome = false;
        foreach (array_values($validated['pages']) as $index => $rawPage) {
            $slug = strtolower(trim((string) $rawPage['slug']));
            $isHome = (bool) ($rawPage['is_home'] ?? ($slug === 'home' || $index === 0));
            if ($isHome) {
                $slug = 'home';
                $hasHome = true;
            }
            $preparedPages[] = [
                'title' => trim((string) $rawPage['title']),
                'slug' => $slug,
                'is_home' => $isHome,
                'show_in_nav' => array_key_exists('show_in_nav', $rawPage) ? (bool) $rawPage['show_in_nav'] : true,
                'nav_order' => $index,
                'seo_title' => filled($rawPage['seo_title'] ?? null) ? trim((string) $rawPage['seo_title']) : null,
                'seo_description' => filled($rawPage['seo_description'] ?? null) ? trim((string) $rawPage['seo_description']) : null,
                'tree' => $validator->validatePageTree($rawPage['tree'], $store, $isHome),
            ];
        }

        if (! $hasHome) {
            throw ValidationException::withMessages([
                'pages' => 'A site template must include a Home page.',
            ]);
        }

        $homePage = DB::transaction(function () use ($request, $store, $cleanTheme, $preparedPages, $validated): StorePage {
            $home = StorefrontLayout::ensureHomePage($store);

            // Snapshot current draft into History before swapping multi-page site
            $previousPagesSnapshot = $store->pages()->get()->map(fn (StorePage $p) => [
                'slug' => $p->slug,
                'title' => $p->title,
                'is_home' => $p->is_home,
                'show_in_nav' => $p->show_in_nav,
                'nav_order' => $p->nav_order,
                'seo_title' => $p->seo_title,
                'seo_description' => $p->seo_description,
                'tree' => $p->draft_tree ?? $p->published_tree,
                'is_published' => $p->is_published,
            ])->values()->all();

            $tplName = trim((string) ($validated['template_name'] ?? 'Site Template'));
            StoreDesignRevision::create([
                'store_id' => $store->id,
                'created_by' => $request->user()?->id,
                'label' => 'Backup before ' . ($tplName !== '' ? $tplName : 'Template'),
                'theme_snapshot' => StorefrontLayout::themeConfigForStore($store, true),
                'pages_snapshot' => $previousPagesSnapshot,
                'is_published' => false,
            ]);
            $this->pruneOldAutoRevisions($store);

            $templateSlugs = array_map(fn (array $p) => $p['slug'], $preparedPages);

            // Clean up old sub-pages not in the new template (rollback snapshot above preserves them)
            $store->pages()
                ->where('is_home', false)
                ->whereNotIn('slug', $templateSlugs)
                ->delete();

            foreach ($preparedPages as $entry) {
                if ($entry['is_home']) {
                    $home->update([
                        'title' => $entry['title'],
                        'show_in_nav' => $entry['show_in_nav'],
                        'nav_order' => 0,
                        'seo_title' => $entry['seo_title'],
                        'seo_description' => $entry['seo_description'],
                        'draft_tree' => $entry['tree'],
                    ]);
                    continue;
                }

                $existing = $store->pages()->where('slug', $entry['slug'])->first();
                if ($existing) {
                    $existing->update([
                        'title' => $entry['title'],
                        'show_in_nav' => $entry['show_in_nav'],
                        'nav_order' => $entry['nav_order'],
                        'seo_title' => $entry['seo_title'],
                        'seo_description' => $entry['seo_description'],
                        'draft_tree' => $entry['tree'],
                    ]);
                } else {
                    StorePage::create([
                        'store_id' => $store->id,
                        'title' => $entry['title'],
                        'slug' => $entry['slug'],
                        'is_home' => false,
                        'show_in_nav' => $entry['show_in_nav'],
                        'nav_order' => $entry['nav_order'],
                        'seo_title' => $entry['seo_title'],
                        'seo_description' => $entry['seo_description'],
                        'draft_tree' => $entry['tree'],
                        'published_tree' => $entry['tree'],
                        'is_published' => false,
                    ]);
                }
            }

            $store->forceFill([
                'draft_theme_config' => $cleanTheme,
                'builder_draft_saved_at' => now(),
            ])->save();

            return $home->fresh();
        });

        $store->refresh();

        return response()->json([
            'ok' => true,
            'draftSavedAt' => $store->builder_draft_saved_at?->toIso8601String(),
            'hasUnpublishedChanges' => true,
            'pages' => $store->pages()->get()->map(fn (StorePage $p) => $this->formatPagePayload($p))->values(),
            'activePage' => $this->formatPagePayload($homePage),
            'draftTheme' => StorefrontLayout::themeConfigForStore($store, true),
            'revisions' => $store->designRevisions()->take(25)->get()->map(fn (StoreDesignRevision $r) => self::formatRevisionForBuilder($r))->values(),
        ]);
    }

    public function startBlankCanvas(Request $request, Store $store): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $data = $request->validate([
            'page_slug' => ['nullable', 'string', 'max:60'],
        ]);

        $page = $this->resolvePage($store, $data['page_slug'] ?? 'home');
        $blankTree = [
            'version' => 2,
            'nodes' => [],
            'stickers' => [],
        ];

        DB::transaction(function () use ($request, $store, $page, $blankTree): void {
            $previousPagesSnapshot = $store->pages()->get()->map(fn (StorePage $p) => [
                'slug' => $p->slug,
                'title' => $p->title,
                'is_home' => $p->is_home,
                'show_in_nav' => $p->show_in_nav,
                'nav_order' => $p->nav_order,
                'seo_title' => $p->seo_title,
                'seo_description' => $p->seo_description,
                'tree' => $p->draft_tree ?? $p->published_tree,
                'is_published' => $p->is_published,
            ])->values()->all();

            StoreDesignRevision::create([
                'store_id' => $store->id,
                'created_by' => $request->user()?->id,
                'label' => 'Backup before Blank Canvas (' . $page->title . ')',
                'theme_snapshot' => StorefrontLayout::themeConfigForStore($store, true),
                'pages_snapshot' => $previousPagesSnapshot,
                'is_published' => false,
            ]);
            $this->pruneOldAutoRevisions($store);

            // Only update draft_tree; published_tree and live storefront stay untouched until Publish
            $page->update([
                'draft_tree' => $blankTree,
            ]);

            $store->forceFill([
                'builder_draft_saved_at' => now(),
            ])->save();
        });

        $store->refresh();
        $page->refresh();

        return response()->json([
            'ok' => true,
            'draftSavedAt' => $store->builder_draft_saved_at?->toIso8601String(),
            'hasUnpublishedChanges' => $this->hasUnpublishedChanges($store, $page),
            'page' => $this->formatPagePayload($page),
            'revisions' => $store->designRevisions()->take(25)->get()->map(fn (StoreDesignRevision $r) => self::formatRevisionForBuilder($r))->values(),
        ]);
    }

    public function publish(Request $request, Store $store, StoreBuilderValidator $validator, ImageUploadService $images): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $rawTree = $request->input('tree');
        if (is_string($rawTree)) {
            $rawTree = json_decode($rawTree, true);
        }
        $rawTheme = $request->input('theme');
        if (is_string($rawTheme)) {
            $rawTheme = json_decode($rawTheme, true);
        }

        $request->validate([
            'page_slug' => ['nullable', 'string', 'max:60'],
            'label' => ['nullable', 'string', 'max:120'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'landing_card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $page = $this->resolvePage($store, (string) $request->input('page_slug', 'home'));

        $treeInput = is_array($rawTree) ? $rawTree : ($page->draft_tree ?? StorefrontLayout::upgradeV1ToV2($store));
        $themeInput = is_array($rawTheme) ? $rawTheme : ($store->draft_theme_config ?? StorefrontLayout::themeConfigForStore($store, true));

        $cleanTree = $validator->validatePageTree($treeInput, $store, $page->is_home);
        $cleanTheme = $validator->validateThemeConfig($themeInput, $store);

        foreach ([
            'logo' => ['logoPath', 'logo_path', 'stores/logos', 512, 'logos'],
            'cover_image' => ['coverImagePath', 'cover_image_path', 'stores/covers', 1600, 'banners'],
            'landing_card_image' => ['landingCardImagePath', 'landing_card_image_path', 'stores/landing-cards', 1200, 'banners'],
        ] as $fileField => [$themeKey, $storeCol, $dir, $maxWidth, $folder]) {
            if ($request->hasFile($fileField)) {
                $uploadedFile = $request->file($fileField);
                $storedPath = $images->store($uploadedFile, $dir, $maxWidth);
                $cleanTheme[$themeKey] = $storedPath;
                $this->registerMediaAssetFromStoredPath($store, $storedPath, $uploadedFile->getClientOriginalName(), $folder);
            }
        }

        $revision = DB::transaction(function () use ($request, $store, $page, $cleanTree, $cleanTheme): StoreDesignRevision {
            $page->update([
                'draft_tree' => $cleanTree,
                'published_tree' => $cleanTree,
                'is_published' => true,
            ]);

            // Publish any other draft pages too so the whole site stays coherent
            foreach ($store->pages()->whereKeyNot($page->id)->get() as $otherPage) {
                if (is_array($otherPage->draft_tree)) {
                    $otherPage->update([
                        'published_tree' => $otherPage->draft_tree,
                        'is_published' => true,
                    ]);
                }
            }

            $now = now();
            $store->forceFill([
                'builder_version' => 2,
                'tagline' => $cleanTheme['tagline'] !== '' ? $cleanTheme['tagline'] : null,
                'bio' => $cleanTheme['bio'] !== '' ? $cleanTheme['bio'] : null,
                'announcement_banner' => $cleanTheme['announcementBanner'] !== '' ? $cleanTheme['announcementBanner'] : null,
                'color_preset' => $cleanTheme['colorPreset'],
                'accent_color' => $cleanTheme['accentColor'],
                'background_color' => $cleanTheme['backgroundColor'],
                'surface_color' => $cleanTheme['surfaceColor'],
                'text_color' => $cleanTheme['textColor'],
                'muted_text_color' => $cleanTheme['mutedTextColor'],
                'border_color' => $cleanTheme['borderColor'],
                'heading_font' => $cleanTheme['headingFont'],
                'body_font' => $cleanTheme['bodyFont'],
                'banner_style' => $cleanTheme['bannerStyle'],
                'layout_style' => $cleanTheme['layoutStyle'],
                'logo_path' => array_key_exists('logoPath', $cleanTheme) ? $cleanTheme['logoPath'] : $store->logo_path,
                'cover_image_path' => array_key_exists('coverImagePath', $cleanTheme) ? $cleanTheme['coverImagePath'] : $store->cover_image_path,
                'landing_card_image_path' => array_key_exists('landingCardImagePath', $cleanTheme) ? $cleanTheme['landingCardImagePath'] : $store->landing_card_image_path,
                'draft_theme_config' => $cleanTheme,
                'published_theme_config' => $cleanTheme,
                'builder_draft_saved_at' => $now,
                'builder_published_at' => $now,
            ])->save();

            $pagesSnapshot = $store->pages()->get()->map(fn (StorePage $p) => [
                'slug' => $p->slug,
                'title' => $p->title,
                'is_home' => $p->is_home,
                'show_in_nav' => $p->show_in_nav,
                'nav_order' => $p->nav_order,
                'seo_title' => $p->seo_title,
                'seo_description' => $p->seo_description,
                'tree' => $p->published_tree ?? $p->draft_tree,
                'is_published' => $p->is_published,
            ])->values()->all();

            $label = trim((string) $request->input('label', ''));
            $rev = StoreDesignRevision::create([
                'store_id' => $store->id,
                'created_by' => $request->user()?->id,
                'label' => $label !== '' ? $label : 'Published storefront',
                'theme_snapshot' => $cleanTheme,
                'pages_snapshot' => $pagesSnapshot,
                'is_published' => true,
            ]);

            $this->pruneOldAutoRevisions($store);

            return $rev;
        });

        $store->refresh();
        $page->refresh();

        return response()->json([
            'ok' => true,
            'publishedAt' => $store->builder_published_at?->toIso8601String(),
            'draftSavedAt' => $store->builder_draft_saved_at?->toIso8601String(),
            'hasUnpublishedChanges' => false,
            'page' => $this->formatPagePayload($page),
            'draftTheme' => StorefrontLayout::themeConfigForStore($store, true),
            'revision' => $this->formatRevisionPayload($revision),
            'revisions' => $store->designRevisions()->take(25)->get()->map(fn (StoreDesignRevision $r) => $this->formatRevisionPayload($r))->values(),
            'mediaAssets' => $store->mediaAssets()->get()->map(fn (StoreMediaAsset $a) => $a->toBuilderPayload())->values(),
        ]);
    }

    public function discardDraft(Request $request, Store $store): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $page = $this->resolvePage($store, (string) $request->input('page_slug', 'home'));
        $publishedTheme = is_array($store->published_theme_config)
            ? $store->published_theme_config
            : StorefrontLayout::themeConfigForStore($store, false);

        DB::transaction(function () use ($store, $page, $publishedTheme): void {
            if (is_array($page->published_tree)) {
                $page->update(['draft_tree' => $page->published_tree]);
            }
            $store->forceFill([
                'draft_theme_config' => $publishedTheme,
                'builder_draft_saved_at' => now(),
            ])->save();
        });

        $store->refresh();
        $page->refresh();

        return response()->json([
            'ok' => true,
            'hasUnpublishedChanges' => false,
            'page' => $this->formatPagePayload($page),
            'draftTheme' => StorefrontLayout::themeConfigForStore($store, true),
        ]);
    }

    public function storeRevision(Request $request, Store $store, StoreBuilderValidator $validator): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'page_slug' => ['nullable', 'string', 'max:60'],
            'tree' => ['nullable', 'array'],
            'theme' => ['nullable', 'array'],
        ]);

        $page = $this->resolvePage($store, $validated['page_slug'] ?? 'home');
        if (is_array($validated['tree'] ?? null)) {
            $cleanTree = $validator->validatePageTree($validated['tree'], $store, $page->is_home);
            $page->update(['draft_tree' => $cleanTree]);
        }
        if (is_array($validated['theme'] ?? null)) {
            $cleanTheme = $validator->validateThemeConfig($validated['theme'], $store);
            $store->forceFill([
                'draft_theme_config' => $cleanTheme,
                'builder_draft_saved_at' => now(),
            ])->save();
        }

        $store->refresh();
        $pagesSnapshot = $store->pages()->get()->map(fn (StorePage $p) => [
            'slug' => $p->slug,
            'title' => $p->title,
            'is_home' => $p->is_home,
            'show_in_nav' => $p->show_in_nav,
            'nav_order' => $p->nav_order,
            'seo_title' => $p->seo_title,
            'seo_description' => $p->seo_description,
            'tree' => $p->draft_tree ?? $p->published_tree,
            'is_published' => $p->is_published,
        ])->values()->all();

        $revision = StoreDesignRevision::create([
            'store_id' => $store->id,
            'created_by' => $request->user()?->id,
            'label' => trim($validated['label']),
            'theme_snapshot' => $store->draft_theme_config ?? StorefrontLayout::themeConfigForStore($store, true),
            'pages_snapshot' => $pagesSnapshot,
            'is_published' => false,
        ]);

        return response()->json([
            'ok' => true,
            'revision' => $this->formatRevisionPayload($revision),
            'revisions' => $store->designRevisions()->take(25)->get()->map(fn (StoreDesignRevision $r) => $this->formatRevisionPayload($r))->values(),
        ]);
    }

    public function restoreRevision(Request $request, Store $store, StoreDesignRevision $revision): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        abort_unless((int) $revision->store_id === (int) $store->id, 404);

        DB::transaction(function () use ($store, $revision): void {
            $theme = is_array($revision->theme_snapshot)
                ? $revision->theme_snapshot
                : StorefrontLayout::themeConfigForStore($store, true);

            $store->forceFill([
                'draft_theme_config' => $theme,
                'builder_draft_saved_at' => now(),
            ])->save();

            foreach (is_array($revision->pages_snapshot) ? $revision->pages_snapshot : [] as $snap) {
                if (! is_array($snap) || ! is_string($snap['slug'] ?? null)) {
                    continue;
                }
                $targetPage = $store->pages()->where('slug', $snap['slug'])->first();
                if ($targetPage && is_array($snap['tree'] ?? null)) {
                    $targetPage->update([
                        'title' => (string) ($snap['title'] ?? $targetPage->title),
                        'show_in_nav' => array_key_exists('show_in_nav', $snap) ? (bool) $snap['show_in_nav'] : $targetPage->show_in_nav,
                        'nav_order' => isset($snap['nav_order']) ? (int) $snap['nav_order'] : $targetPage->nav_order,
                        'seo_title' => $snap['seo_title'] ?? $targetPage->seo_title,
                        'seo_description' => $snap['seo_description'] ?? $targetPage->seo_description,
                        'draft_tree' => $snap['tree'],
                    ]);
                } elseif (! $targetPage && is_array($snap['tree'] ?? null) && $store->pages()->count() < StorePage::MAX_PAGES_PER_STORE) {
                    StorePage::create([
                        'store_id' => $store->id,
                        'title' => (string) ($snap['title'] ?? ucfirst($snap['slug'])),
                        'slug' => $snap['slug'],
                        'is_home' => (bool) ($snap['is_home'] ?? false),
                        'show_in_nav' => (bool) ($snap['show_in_nav'] ?? true),
                        'nav_order' => (int) ($snap['nav_order'] ?? 0),
                        'seo_title' => $snap['seo_title'] ?? null,
                        'seo_description' => $snap['seo_description'] ?? null,
                        'draft_tree' => $snap['tree'],
                        'published_tree' => $snap['tree'],
                        'is_published' => (bool) ($snap['is_published'] ?? false),
                    ]);
                }
            }
        });

        $store->refresh();
        $home = StorefrontLayout::ensureHomePage($store);

        return response()->json([
            'ok' => true,
            'draftSavedAt' => $store->builder_draft_saved_at?->toIso8601String(),
            'hasUnpublishedChanges' => true,
            'pages' => $store->pages()->get()->map(fn (StorePage $p) => $this->formatPagePayload($p))->values(),
            'page' => $this->formatPagePayload($home),
            'draftTheme' => StorefrontLayout::themeConfigForStore($store, true),
        ]);
    }

    public function uploadMedia(Request $request, Store $store, ImageUploadService $images): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        UploadLimits::guardIncomingPostSize($request, 'image', 5 * 1024 * 1024);

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:5120'],
            'folder' => ['nullable', 'string', Rule::in(array_keys(StoreMediaAsset::FOLDERS))],
            'alt_text' => ['nullable', 'string', 'max:180'],
        ]);

        $file = $request->file('image');
        $estimatedBytes = (int) $file->getSize();
        $folder = $validated['folder'] ?? 'general';
        $storedPath = null;

        try {
            $asset = DB::transaction(function () use ($store, $images, $file, $estimatedBytes, $folder, $validated, &$storedPath): StoreMediaAsset {
                $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();

                $currentCount = $lockedStore->mediaAssets()->count();
                if ($currentCount >= StoreMediaAsset::MAX_ASSETS_PER_STORE) {
                    throw ValidationException::withMessages([
                        'image' => 'Media library limit reached (' . StoreMediaAsset::MAX_ASSETS_PER_STORE . ' images). Delete an unused image before uploading a new one.',
                    ]);
                }

                $currentBytes = (int) $lockedStore->mediaAssets()->sum('size_bytes');
                if ($currentBytes + $estimatedBytes > StoreMediaAsset::MAX_BYTES_PER_STORE) {
                    throw ValidationException::withMessages([
                        'image' => 'Your 50 MB shop media storage quota is full. Delete unused files to free up space.',
                    ]);
                }

                $storedPath = $images->store($file, "stores/media/{$lockedStore->id}/{$folder}", 1800);

                return $this->registerMediaAssetFromStoredPath(
                    $lockedStore,
                    $storedPath,
                    $file->getClientOriginalName(),
                    $folder,
                    $validated['alt_text'] ?? null,
                );
            });
        } catch (\Throwable $exception) {
            if ($storedPath) {
                $images->delete($storedPath);
            }
            throw $exception;
        }

        return response()->json([
            'ok' => true,
            'asset' => $asset->toBuilderPayload(),
            'quota' => $this->mediaQuotaPayload($store),
        ], 201);
    }

    public function updateMedia(Request $request, Store $store, StoreMediaAsset $asset): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        abort_unless((int) $asset->store_id === (int) $store->id, 404);

        $validated = $request->validate([
            'folder' => ['sometimes', 'string', Rule::in(array_keys(StoreMediaAsset::FOLDERS))],
            'alt_text' => ['nullable', 'string', 'max:180'],
            'focal_x' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'focal_y' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ]);

        $asset->update($validated);

        return response()->json([
            'ok' => true,
            'asset' => $asset->fresh()->toBuilderPayload(),
        ]);
    }

    public function destroyMedia(Request $request, Store $store, StoreMediaAsset $asset, ImageUploadService $images): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        abort_unless((int) $asset->store_id === (int) $store->id, 404);

        $path = $asset->path;
        $isBrandImage = in_array($path, array_filter([
            $store->logo_path,
            $store->cover_image_path,
            $store->landing_card_image_path,
        ]), true);

        $asset->delete();

        if (! $isBrandImage) {
            $images->delete($path);
        }

        return response()->json([
            'ok' => true,
            'quota' => $this->mediaQuotaPayload($store),
        ]);
    }

    public function storePage(Request $request, Store $store): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        StorefrontLayout::ensureHomePage($store);

        if ($store->pages()->count() >= StorePage::MAX_PAGES_PER_STORE) {
            throw ValidationException::withMessages([
                'title' => 'Your shop can have up to ' . StorePage::MAX_PAGES_PER_STORE . ' pages. Delete an unused page to add a new one.',
            ]);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'template' => ['nullable', 'string', Rule::in(['blank', 'about', 'menu', 'faq', 'lookbook'])],
            'show_in_nav' => ['sometimes', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:120'],
            'seo_description' => ['nullable', 'string', 'max:260'],
            'duplicate_from_id' => ['nullable', 'integer'],
        ]);

        $title = trim($validated['title']);
        $rawSlug = filled($validated['slug'] ?? null)
            ? strtolower(trim((string) $validated['slug']))
            : \Illuminate\Support\Str::slug($title);

        if ($rawSlug === '' || $rawSlug === 'home') {
            $rawSlug = 'page-' . strtolower(\Illuminate\Support\Str::random(4));
        }

        if ($store->pages()->where('slug', $rawSlug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => "A page with slug '{$rawSlug}' already exists on this shop.",
            ]);
        }

        $sourcePage = isset($validated['duplicate_from_id'])
            ? $store->pages()->whereKey((int) $validated['duplicate_from_id'])->first()
            : null;

        $starterTree = $sourcePage && is_array($sourcePage->draft_tree)
            ? $sourcePage->draft_tree
            : StorefrontLayout::starterSubPageTree($store, $validated['template'] ?? 'blank', $title);

        $maxOrder = (int) $store->pages()->max('nav_order');

        $page = StorePage::create([
            'store_id' => $store->id,
            'title' => $title,
            'slug' => $rawSlug,
            'is_home' => false,
            'show_in_nav' => array_key_exists('show_in_nav', $validated) ? (bool) $validated['show_in_nav'] : true,
            'nav_order' => $maxOrder + 1,
            'seo_title' => filled($validated['seo_title'] ?? null) ? trim((string) $validated['seo_title']) : null,
            'seo_description' => filled($validated['seo_description'] ?? null) ? trim((string) $validated['seo_description']) : null,
            'draft_tree' => $starterTree,
            'published_tree' => $starterTree,
            'is_published' => false,
        ]);

        return response()->json([
            'ok' => true,
            'page' => $this->formatPagePayload($page),
            'pages' => $store->pages()->get()->map(fn (StorePage $p) => $this->formatPagePayload($p))->values(),
        ], 201);
    }

    public function updatePage(Request $request, Store $store, StorePage $page): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        abort_unless((int) $page->store_id === (int) $store->id, 404);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:100'],
            'slug' => ['sometimes', 'required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'show_in_nav' => ['sometimes', 'boolean'],
            'nav_order' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'seo_title' => ['nullable', 'string', 'max:120'],
            'seo_description' => ['nullable', 'string', 'max:260'],
        ]);

        $updates = [];
        if (isset($validated['title'])) {
            $updates['title'] = trim($validated['title']);
        }
        if (isset($validated['slug']) && ! $page->is_home) {
            $newSlug = strtolower(trim($validated['slug']));
            if ($newSlug === 'home') {
                throw ValidationException::withMessages(['slug' => "The 'home' slug is reserved for your shop home page."]);
            }
            if ($store->pages()->whereKeyNot($page->id)->where('slug', $newSlug)->exists()) {
                throw ValidationException::withMessages(['slug' => "Another page already uses '{$newSlug}'."]);
            }
            $updates['slug'] = $newSlug;
        }
        if (array_key_exists('show_in_nav', $validated)) {
            $updates['show_in_nav'] = (bool) $validated['show_in_nav'];
        }
        if (array_key_exists('nav_order', $validated)) {
            $updates['nav_order'] = (int) $validated['nav_order'];
        }
        if (array_key_exists('seo_title', $validated)) {
            $updates['seo_title'] = filled($validated['seo_title']) ? trim((string) $validated['seo_title']) : null;
        }
        if (array_key_exists('seo_description', $validated)) {
            $updates['seo_description'] = filled($validated['seo_description']) ? trim((string) $validated['seo_description']) : null;
        }

        if ($updates !== []) {
            $page->update($updates);
        }

        return response()->json([
            'ok' => true,
            'page' => $this->formatPagePayload($page->fresh()),
            'pages' => $store->pages()->get()->map(fn (StorePage $p) => $this->formatPagePayload($p))->values(),
        ]);
    }

    public function reorderPages(Request $request, Store $store): JsonResponse
    {
        $this->authorizeEditor($request, $store);

        $validated = $request->validate([
            'page_ids' => ['required', 'array', 'min:1', 'max:' . StorePage::MAX_PAGES_PER_STORE],
            'page_ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($store, $validated): void {
            foreach (array_values($validated['page_ids']) as $order => $id) {
                $store->pages()->whereKey((int) $id)->update(['nav_order' => $order]);
            }
        });

        return response()->json([
            'ok' => true,
            'pages' => $store->pages()->get()->map(fn (StorePage $p) => $this->formatPagePayload($p))->values(),
        ]);
    }

    public function destroyPage(Request $request, Store $store, StorePage $page): JsonResponse
    {
        $this->authorizeEditor($request, $store);
        abort_unless((int) $page->store_id === (int) $store->id, 404);

        if ($page->is_home) {
            throw ValidationException::withMessages([
                'page' => 'The shop home page cannot be deleted.',
            ]);
        }

        $page->delete();

        return response()->json([
            'ok' => true,
            'pages' => $store->pages()->get()->map(fn (StorePage $p) => $this->formatPagePayload($p))->values(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function formatPageForBuilder(StorePage $page): array
    {
        return [
            'id' => (int) $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'isHome' => (bool) $page->is_home,
            'showInNav' => (bool) $page->show_in_nav,
            'navOrder' => (int) $page->nav_order,
            'seoTitle' => $page->seo_title ?? '',
            'seoDescription' => $page->seo_description ?? '',
            'isPublished' => (bool) $page->is_published,
            'draftTree' => StorefrontLayout::hydrateV2Tree($page->draft_tree),
            'publishedTree' => StorefrontLayout::hydrateV2Tree($page->published_tree),
        ];
    }

    /** @return array<string, mixed> */
    public static function formatRevisionForBuilder(StoreDesignRevision $revision): array
    {
        return [
            'id' => (int) $revision->id,
            'label' => $revision->label ?: 'Saved checkpoint',
            'isPublished' => (bool) $revision->is_published,
            'createdAt' => $revision->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, int> */
    public static function mediaQuotaForStore(Store $store): array
    {
        return [
            'maxAssets' => StoreMediaAsset::MAX_ASSETS_PER_STORE,
            'maxBytes' => StoreMediaAsset::MAX_BYTES_PER_STORE,
            'usedAssets' => (int) $store->mediaAssets()->count(),
            'usedBytes' => (int) $store->mediaAssets()->sum('size_bytes'),
        ];
    }

    public static function storeHasUnpublishedChanges(Store $store, StorePage $page): bool
    {
        if (json_encode($page->draft_tree) !== json_encode($page->published_tree)) {
            return true;
        }

        if ($store->draft_theme_config !== null && $store->published_theme_config !== null) {
            return json_encode($store->draft_theme_config) !== json_encode($store->published_theme_config);
        }

        return false;
    }

    private function formatPagePayload(StorePage $page): array
    {
        return self::formatPageForBuilder($page);
    }

    private function formatRevisionPayload(StoreDesignRevision $revision): array
    {
        return self::formatRevisionForBuilder($revision);
    }

    private function mediaQuotaPayload(Store $store): array
    {
        return self::mediaQuotaForStore($store);
    }

    private function hasUnpublishedChanges(Store $store, StorePage $page): bool
    {
        return self::storeHasUnpublishedChanges($store, $page);
    }

    private function resolvePage(Store $store, string $slug): StorePage
    {
        StorefrontLayout::ensureHomePage($store);

        return $store->pages()->where('slug', $slug)->first()
            ?? $store->pages()->where('is_home', true)->firstOrFail();
    }

    private function authorizeEditor(Request $request, Store $store): void
    {
        abort_unless($store->isManagedBy($request->user()), 403);
        abort_unless(app(PlanBenefitService::class)->hasStorefrontEditor($store), 403);
    }

    private function registerMediaAssetFromStoredPath(
        Store $store,
        string $storedPath,
        string $originalName,
        string $folder,
        ?string $altText = null,
    ): StoreMediaAsset {
        $disk = Storage::disk(app(ImageUploadService::class)->diskName());
        $sizeBytes = $disk->exists($storedPath) ? (int) $disk->size($storedPath) : 0;
        $width = null;
        $height = null;
        $mime = str_ends_with(strtolower($storedPath), '.webp') ? 'image/webp' : 'image/jpeg';

        if ($disk->exists($storedPath) && function_exists('getimagesizefromstring')) {
            $raw = $disk->get($storedPath);
            if (is_string($raw) && $raw !== '') {
                $info = @getimagesizefromstring($raw);
                if (is_array($info)) {
                    $width = isset($info[0]) ? (int) $info[0] : null;
                    $height = isset($info[1]) ? (int) $info[1] : null;
                    $mime = isset($info['mime']) && is_string($info['mime']) ? $info['mime'] : $mime;
                }
            }
        }

        return StoreMediaAsset::updateOrCreate(
            ['store_id' => $store->id, 'path' => $storedPath],
            [
                'filename' => mb_substr(trim($originalName) !== '' ? $originalName : basename($storedPath), 0, 160),
                'folder' => $folder,
                'mime_type' => $mime,
                'size_bytes' => $sizeBytes,
                'width' => $width,
                'height' => $height,
                'alt_text' => $altText !== null && trim($altText) !== '' ? trim($altText) : null,
            ],
        );
    }

    private function pruneOldAutoRevisions(Store $store): void
    {
        $keepIds = $store->designRevisions()
            ->where('is_published', true)
            ->latest()
            ->take(StoreDesignRevision::MAX_AUTO_REVISIONS)
            ->pluck('id')
            ->all();

        if (count($keepIds) >= StoreDesignRevision::MAX_AUTO_REVISIONS) {
            $store->designRevisions()
                ->where('is_published', true)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\ManagesProducts;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\ImageUploadService;
use App\Services\PlanBenefitService;
use App\Support\SellerAdminContext;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductController extends Controller
{
    use ManagesProducts;
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));
        $subcategory = trim((string) $request->query('subcategory', 'all'));

        $totalProductsCount = $store->products()->count();
        $activeProductsCount = $store->products()->where('is_active', true)->count();
        $outOfStockCount = $store->products()->where('stock', '<=', 0)->count();

        $query = $store->products()->with(['variants', 'images'])->latest();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } elseif ($status === 'out') {
            $query->where('stock', '<=', 0);
        } else {
            $status = 'all';
        }

        if ($subcategory !== '' && $subcategory !== 'all') {
            $query->where('subcategory', $subcategory);
        } else {
            $subcategory = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('subcategory', 'like', "%{$search}%");
            });
        }

        $products = $query
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'specifications' => $product->specifications ?? [],
                'usefulInfo' => $product->useful_info,
                'subcategory' => $product->subcategory,
                'promoTag' => $product->promo_tag,
                'promoPrice' => $product->promo_price !== null ? (float) $product->promo_price : null,
                'promoStartsAt' => $product->promo_starts_at?->format('Y-m-d\TH:i'),
                'promoEndsAt' => $product->promo_ends_at?->format('Y-m-d\TH:i'),
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'lowStockThreshold' => (int) $product->low_stock_threshold,
                'moderationStatus' => $product->moderation_status,
                'imageUrl' => $product->imageUrl(),
                'images' => $product->images->map(fn (ProductImage $img) => [
                    'id' => (int) $img->id,
                    'url' => $img->url(),
                    'isPrimary' => (bool) $img->is_primary,
                ])->values(),
                'isService' => (bool) $product->is_service,
                'serviceDurationMinutes' => $product->service_duration_minutes,
                'requiresBookingSlot' => (bool) $product->requires_booking_slot,
                'isPreorder' => (bool) $product->is_preorder,
                'preorderDate' => $product->preorder_date?->toDateString(),
                'active' => (bool) $product->is_active,
                'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                    'id' => (int) $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'price' => $variant->price !== null ? (float) $variant->price : null,
                    'stock' => (int) $variant->stock,
                    'lowStockThreshold' => (int) $variant->low_stock_threshold,
                    'active' => (bool) $variant->is_active,
                ])->values(),
            ]);

        return Inertia::render('Dashboard/Products', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'products' => $products,
                'search' => $search,
                'statusFilter' => $status,
                'subcategoryFilter' => $subcategory,
                'stats' => [
                    'total' => $totalProductsCount,
                    'active' => $activeProductsCount,
                    'outOfStock' => $outOfStockCount,
                ],
                'subcategories' => $store->subcategories ?? [],
                'billingTier' => $store->billing_tier,
                'listingLimit' => app(PlanBenefitService::class)->listingLimit($store),
                'canUsePromoTags' => app(PlanBenefitService::class)->hasPromoTags($store),
                'canUsePreorder' => app(PlanBenefitService::class)->hasPreorder($store),
                'canUseQrCodes' => app(PlanBenefitService::class)->hasQrCodes($store),
            ],
        ));
    }

    public function store(Request $request, Store $store): JsonResponse|RedirectResponse
    {
        $this->authorizeStore($request, $store);
        UploadLimits::guardIncomingPostSize($request, 'image', 4 * 1024 * 1024);

        $validated = $this->validateProduct($request, $store);

        $uploadedImagePath = null;
        try {
            $product = DB::transaction(function () use ($request, $store, $validated, &$uploadedImagePath): Product {
                $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
                $limit = app(PlanBenefitService::class)->listingLimit($lockedStore);
                if ($limit !== null && $lockedStore->products()->count() >= $limit) {
                    throw ValidationException::withMessages([
                        'listing_limit' => "Your current plan allows up to {$limit} products. Upgrade to Pro for unlimited listings.",
                    ]);
                }

                $imagePath = $request->hasFile('image')
                    ? app(ImageUploadService::class)->store($request->file('image'), 'products', 1400)
                    : null;
                $uploadedImagePath = $imagePath;

            $specifications = $this->normalizeSpecifications($validated['specifications'] ?? null);

            $product = $lockedStore->products()->create([
                'user_id' => $lockedStore->user_id,
                'name' => $validated['name'],
                'slug' => $this->uniqueSlugForStore($lockedStore, $validated['name']),
                'description' => $validated['description'] ?? null,
                'specifications' => $specifications !== [] ? $specifications : null,
                'useful_info' => filled($validated['useful_info'] ?? null) ? trim((string) $validated['useful_info']) : null,
                'subcategory' => $validated['subcategory'] ?? null,
                'promo_tag' => app(PlanBenefitService::class)->hasPromoTags($lockedStore) ? ($validated['promo_tag'] ?? null) : null,
                'promo_price' => app(PlanBenefitService::class)->hasPromoTags($lockedStore) && filled($validated['promo_price'] ?? null) ? $validated['promo_price'] : null,
                'promo_starts_at' => app(PlanBenefitService::class)->hasPromoTags($lockedStore) && filled($validated['promo_starts_at'] ?? null) ? $validated['promo_starts_at'] : null,
                'promo_ends_at' => app(PlanBenefitService::class)->hasPromoTags($lockedStore) && filled($validated['promo_ends_at'] ?? null) ? $validated['promo_ends_at'] : null,
                'price' => $validated['price'],
                'stock' => $validated['stock'],
                'low_stock_threshold' => (int) ($validated['low_stock_threshold'] ?? 5),
                'image_path' => $imagePath,
                'is_active' => $request->boolean('is_active', true),
                'is_service' => $request->boolean('is_service', false),
                'service_duration_minutes' => $request->boolean('is_service') ? ($validated['service_duration_minutes'] ?? 60) : null,
                'requires_booking_slot' => $request->boolean('is_service') && $request->boolean('requires_booking_slot', true),
                'is_preorder' => app(PlanBenefitService::class)->hasPreorder($lockedStore) && $request->boolean('is_preorder', false),
                'preorder_date' => app(PlanBenefitService::class)->hasPreorder($lockedStore) && $request->boolean('is_preorder', false)
                    ? ($validated['preorder_date'] ?? null)
                    : null,
            ]);

            $this->syncImages($request, $product);
            $this->syncVariants($product, $validated['variants'] ?? null);

            return $product->load(['variants', 'images']);
        });
        } catch (\Throwable $exception) {
            if ($uploadedImagePath) {
                app(ImageUploadService::class)->delete($uploadedImagePath);
            }
            throw $exception;
        }

        if (! $request->expectsJson()) {
            return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
                ->with('status', 'Your first product has been added to the shop.');
        }

        return response()->json([
            'product' => $product,
        ], 201);
    }

    public function update(Request $request, Store $store, Product $product): JsonResponse|RedirectResponse
    {
        $this->authorizeProduct($request, $store, $product);
        UploadLimits::guardIncomingPostSize($request, 'image', 4 * 1024 * 1024);

        $validated = $this->validateProduct($request, $store);

        $imagePath = $product->image_path;
        $previousImagePath = $product->image_path;
        $newPrimaryImagePath = null;
        if ($request->hasFile('image')) {
            $newPrimaryImagePath = app(ImageUploadService::class)->store($request->file('image'), 'products', 1400);
            $imagePath = $newPrimaryImagePath;
        }

        $specifications = array_key_exists('specifications', $validated)
            ? $this->normalizeSpecifications($validated['specifications'])
            : ($request->exists('specifications') ? [] : $product->specifications);

        $product->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'specifications' => is_array($specifications) && $specifications !== [] ? $specifications : null,
            'useful_info' => $request->exists('useful_info')
                ? (filled($validated['useful_info'] ?? null) ? trim((string) $validated['useful_info']) : null)
                : $product->useful_info,
            'subcategory' => $validated['subcategory'] ?? null,
            'promo_tag' => app(PlanBenefitService::class)->hasPromoTags($store) ? ($validated['promo_tag'] ?? null) : $product->promo_tag,
            'promo_price' => app(PlanBenefitService::class)->hasPromoTags($store) ? (filled($validated['promo_price'] ?? null) ? $validated['promo_price'] : null) : $product->promo_price,
            'promo_starts_at' => app(PlanBenefitService::class)->hasPromoTags($store) ? (filled($validated['promo_starts_at'] ?? null) ? $validated['promo_starts_at'] : null) : $product->promo_starts_at,
            'promo_ends_at' => app(PlanBenefitService::class)->hasPromoTags($store) ? (filled($validated['promo_ends_at'] ?? null) ? $validated['promo_ends_at'] : null) : $product->promo_ends_at,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'low_stock_threshold' => (int) ($validated['low_stock_threshold'] ?? $product->low_stock_threshold ?? 5),
            'low_stock_alerted_at' => (int) $validated['stock'] > (int) ($validated['low_stock_threshold'] ?? 5) ? null : $product->low_stock_alerted_at,
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active'),
            'is_service' => $request->boolean('is_service', false),
            'service_duration_minutes' => $request->boolean('is_service') ? ($validated['service_duration_minutes'] ?? $product->service_duration_minutes ?? 60) : null,
            'requires_booking_slot' => $request->boolean('is_service') && $request->boolean('requires_booking_slot', true),
            'is_preorder' => app(PlanBenefitService::class)->hasPreorder($store) ? $request->boolean('is_preorder', false) : $product->is_preorder,
            'preorder_date' => app(PlanBenefitService::class)->hasPreorder($store)
                ? ($request->boolean('is_preorder', false) ? ($validated['preorder_date'] ?? null) : null)
                : $product->preorder_date,
        ]);

        $this->syncImages(
            $request,
            $product,
            $validated['remove_image_ids'] ?? [],
            $validated['primary_image_id'] ?? null,
            $newPrimaryImagePath,
        );

        if (array_key_exists('variants', $validated)) {
            $this->syncVariants($product, $validated['variants']);
        }

        $product->refresh();
        if (
            $previousImagePath
            && $previousImagePath !== $product->image_path
            && ! $product->images()->where('path', $previousImagePath)->exists()
        ) {
            app(ImageUploadService::class)->delete($previousImagePath);
        }

        if (! $request->expectsJson()) {
            return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
                ->with('status', 'Product updated.');
        }

        return response()->json([
            'product' => $product->load(['variants', 'images']),
        ]);
    }

    public function toggleActive(Request $request, Store $store, Product $product): RedirectResponse|JsonResponse
    {
        $this->authorizeProduct($request, $store, $product);
        $product->update(['is_active' => ! $product->is_active]);

        if (! $request->expectsJson()) {
            return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
                ->with('status', $product->is_active ? 'Product is now active.' : 'Product has been paused.');
        }

        return response()->json(['active' => (bool) $product->is_active]);
    }

    public function destroy(Request $request, Store $store, Product $product): JsonResponse|RedirectResponse
    {
        $this->authorizeProduct($request, $store, $product);

        if ($product->orderItems()->exists()) {
            $product->update(['is_active' => false]);

            if (! $request->expectsJson()) {
                return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
                    ->with('status', 'This product has order history, so it was archived instead of deleted.');
            }

            return response()->json([
                'message' => 'This product has order history, so it was archived instead of deleted.',
                'archived' => true,
            ]);
        }

        $imagePath = $product->image_path;
        $galleryPaths = $product->images()->pluck('path')->all();
        $product->delete();

        $uploader = app(ImageUploadService::class);
        if ($imagePath) {
            $uploader->delete($imagePath);
        }
        foreach ($galleryPaths as $galleryPath) {
            $uploader->delete($galleryPath);
        }

        if (! $request->expectsJson()) {
            return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
                ->with('status', 'Product deleted.');
        }

        return response()->json([
            'message' => 'Product deleted.',
        ]);
    }

    private function authorizeStore(Request $request, Store $store): void
    {
        abort_unless($store->isManagedBy($request->user()), 403);
    }

    private function authorizeProduct(Request $request, Store $store, Product $product): void
    {
        $this->authorizeStore($request, $store);
        abort_unless($product->store_id === $store->id, 404);
    }

    private function validateProduct(Request $request, Store $store): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'specifications' => ['nullable', 'array', 'max:25'],
            'specifications.*.label' => ['nullable', 'string', 'max:60'],
            'specifications.*.value' => ['nullable', 'string', 'max:180'],
            'useful_info' => ['nullable', 'string', 'max:2000'],
            'subcategory' => ['nullable', 'string', Rule::in($store->subcategories ?? [])],
            'promo_tag' => ['nullable', app(PlanBenefitService::class)->hasPromoTags($store) ? 'string' : 'prohibited', 'max:40'],
            'promo_price' => ['nullable', app(PlanBenefitService::class)->hasPromoTags($store) ? 'numeric' : 'prohibited', 'min:0.01', 'lt:price'],
            'promo_starts_at' => ['nullable', app(PlanBenefitService::class)->hasPromoTags($store) ? 'date' : 'prohibited'],
            'promo_ends_at' => array_values(array_filter([
                'nullable',
                app(PlanBenefitService::class)->hasPromoTags($store) ? 'date' : 'prohibited',
                filled($request->input('promo_starts_at')) ? 'after:promo_starts_at' : null,
            ])),
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => ['integer'],
            'primary_image_id' => ['nullable', 'integer'],
            'is_service' => ['nullable', 'boolean'],
            'service_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'requires_booking_slot' => ['nullable', 'boolean'],
            'is_preorder' => ['nullable', app(PlanBenefitService::class)->hasPreorder($store) ? 'boolean' : 'prohibited'],
            'preorder_date' => ['nullable', app(PlanBenefitService::class)->hasPreorder($store) ? 'date' : 'prohibited'],
            'variants' => ['nullable', 'array', 'max:40'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.size' => ['nullable', 'string', 'max:60'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:99999.99'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function uniqueSlugForStore(Store $store, string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $counter = 2;

        while ($store->products()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}

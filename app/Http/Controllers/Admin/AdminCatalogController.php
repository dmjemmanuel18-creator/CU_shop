<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ManagesProducts;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ImageUploadService;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminCatalogController extends Controller
{
    use ManagesProducts;

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $moderation = trim((string) $request->query('moderation', 'all'));

        $query = Product::query()
            ->with(['store:id,name,slug', 'user:id,name,email', 'variants', 'images'])
            ->withCount('variants')
            ->latest();

        if (in_array($moderation, ['approved', 'flagged', 'hidden'], true)) {
            $query->where('moderation_status', $moderation);
        } elseif ($moderation === 'low_stock') {
            $query->whereColumn('stock', '<=', 'low_stock_threshold');
        } else {
            $moderation = 'all';
        }

        if ($search !== '') {
            $query->where(function ($products) use ($search): void {
                $products->where('name', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $products = $query->paginate(20)->withQueryString()->through(fn (Product $product) => [
            'id' => (int) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'specifications' => $product->specifications ?? [],
            'usefulInfo' => $product->useful_info,
            'category' => $product->category,
            'subcategory' => $product->subcategory,
            'promoTag' => $product->promo_tag,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'lowStockThreshold' => (int) $product->low_stock_threshold,
            'isActive' => (bool) $product->is_active,
            'isService' => (bool) $product->is_service,
            'serviceDurationMinutes' => $product->service_duration_minutes,
            'requiresBookingSlot' => (bool) $product->requires_booking_slot,
            'isPreorder' => (bool) $product->is_preorder,
            'preorderDate' => $product->preorder_date?->toDateString(),
            'moderationStatus' => $product->moderation_status,
            'moderationReason' => $product->moderation_reason,
            'variantsCount' => (int) $product->variants_count,
            'imageUrl' => $product->imageUrl(),
            'isStandalone' => $product->store_id === null,
            'storeId' => $product->store_id ? (int) $product->store_id : null,
            'userId' => $product->user_id ? (int) $product->user_id : null,
            'storeName' => $product->store?->name ?? ($product->user ? $product->user->name . ' · Direct seller' : 'Standalone'),
            'storeSlug' => $product->store?->slug ?? '',
            'variants' => $product->variants->map(fn (ProductVariant $v) => [
                'id' => (int) $v->id,
                'name' => $v->name,
                'size' => $v->size,
                'color' => $v->color,
                'price' => $v->price !== null ? (float) $v->price : null,
                'stock' => (int) $v->stock,
                'lowStockThreshold' => (int) $v->low_stock_threshold,
            ])->values(),
            'createdAt' => $product->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/Catalog', [
            'badges' => AdminContext::badges(),
            'products' => $products,
            'search' => $search,
            'moderationFilter' => $moderation,
            'categories' => Store::CATEGORIES,
            'storeOptions' => Store::query()
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'slug', 'user_id'])
                ->map(fn (Store $s) => ['id' => (int) $s->id, 'name' => $s->name, 'slug' => $s->slug, 'userId' => (int) $s->user_id])
                ->values(),
            'vendorOptions' => User::query()
                ->whereIn('role', ['vendor', 'admin'])
                ->where('is_suspended', false)
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => $u->name, 'email' => $u->email])
                ->values(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $listingType = $request->input('listing_type', 'store');
        $validated = $request->validate([
            'listing_type' => ['required', Rule::in(['store', 'standalone'])],
            'store_id' => [$listingType === 'store' ? 'required' : 'nullable', 'integer', 'exists:stores,id'],
            'user_id' => [$listingType === 'standalone' ? 'required' : 'nullable', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'specifications' => ['nullable', 'array', 'max:25'],
            'specifications.*.label' => ['nullable', 'string', 'max:60'],
            'specifications.*.value' => ['nullable', 'string', 'max:180'],
            'useful_info' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', Rule::in(Store::CATEGORIES)],
            'subcategory' => ['nullable', 'string', 'max:80'],
            'promo_tag' => ['nullable', 'string', 'max:40'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'is_service' => ['nullable', 'boolean'],
            'service_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'requires_booking_slot' => ['nullable', 'boolean'],
            'is_preorder' => ['nullable', 'boolean'],
            'preorder_date' => ['nullable', 'date'],
            'moderation_status' => ['required', Rule::in(['approved', 'flagged', 'hidden'])],
            'moderation_reason' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
            'variants' => ['nullable', 'array', 'max:40'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.size' => ['nullable', 'string', 'max:60'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:9999999.99'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $uploadedPaths = [];
        try {
            $product = DB::transaction(function () use ($request, $validated, $listingType, &$uploadedPaths): Product {
                $store = $listingType === 'store' ? Store::findOrFail($validated['store_id']) : null;
                $ownerId = $store ? (int) $store->user_id : (int) $validated['user_id'];
                $imagePath = $request->hasFile('image')
                    ? app(ImageUploadService::class)->store($request->file('image'), 'products', 1400)
                    : null;
                if ($imagePath) {
                    $uploadedPaths[] = $imagePath;
                }
            $specifications = $this->normalizeSpecifications($validated['specifications'] ?? null);

            $product = Product::create([
                'store_id' => $store?->id,
                'user_id' => $ownerId,
                'name' => trim($validated['name']),
                'slug' => $this->uniqueProductSlug($validated['name'], $store),
                'description' => $validated['description'] ?? null,
                'specifications' => $specifications !== [] ? $specifications : null,
                'useful_info' => filled($validated['useful_info'] ?? null) ? trim((string) $validated['useful_info']) : null,
                'category' => $store ? null : (($validated['category'] ?? null) ?: Store::CATEGORIES[0]),
                'subcategory' => filled($validated['subcategory'] ?? null) ? trim((string) $validated['subcategory']) : null,
                'promo_tag' => filled($validated['promo_tag'] ?? null) ? trim((string) $validated['promo_tag']) : null,
                'price' => $validated['price'],
                'stock' => $validated['stock'],
                'low_stock_threshold' => (int) ($validated['low_stock_threshold'] ?? 5),
                'image_path' => $imagePath,
                'is_active' => $validated['moderation_status'] === 'hidden' ? false : $request->boolean('is_active', true),
                'is_service' => $request->boolean('is_service', false),
                'service_duration_minutes' => $request->boolean('is_service') ? (int) ($validated['service_duration_minutes'] ?? 60) : null,
                'requires_booking_slot' => $request->boolean('is_service') && $request->boolean('requires_booking_slot', true),
                'is_preorder' => $request->boolean('is_preorder', false),
                'preorder_date' => $request->boolean('is_preorder', false) ? ($validated['preorder_date'] ?? null) : null,
                'moderation_status' => $validated['moderation_status'],
                'moderation_reason' => $validated['moderation_reason'] ?? null,
            ]);

            $this->syncImages($request, $product, [], null, $imagePath, $uploadedPaths);
            $this->syncVariants($product, $validated['variants'] ?? null);

            return $product;
        });
        } catch (\Throwable $exception) {
            $uploader = app(ImageUploadService::class);
            foreach ($uploadedPaths as $path) {
                $uploader->delete($path);
            }
            throw $exception;
        }

        $audit->log(
            actor: $request->user(),
            action: 'product.created',
            targetType: 'product',
            targetId: (int) $product->id,
            reason: 'Created product via platform admin console.',
            after: ['name' => $product->name, 'store_id' => $product->store_id, 'user_id' => $product->user_id],
            request: $request,
        );

        return back()->with('status', "Product \"{$product->name}\" created.");
    }

    public function update(Request $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'specifications' => ['nullable', 'array', 'max:25'],
            'specifications.*.label' => ['nullable', 'string', 'max:60'],
            'specifications.*.value' => ['nullable', 'string', 'max:180'],
            'useful_info' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', Rule::in(Store::CATEGORIES)],
            'subcategory' => ['nullable', 'string', 'max:80'],
            'promo_tag' => ['nullable', 'string', 'max:40'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'is_service' => ['nullable', 'boolean'],
            'service_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'requires_booking_slot' => ['nullable', 'boolean'],
            'is_preorder' => ['nullable', 'boolean'],
            'preorder_date' => ['nullable', 'date'],
            'moderation_status' => ['required', Rule::in(['approved', 'flagged', 'hidden'])],
            'moderation_reason' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
            'variants' => ['nullable', 'array', 'max:40'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.size' => ['nullable', 'string', 'max:60'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:9999999.99'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $before = ['name' => $product->name, 'price' => (float) $product->price, 'stock' => (int) $product->stock];
        $previousImagePath = $product->image_path;
        $uploadedPaths = [];

        try {
            $updatedProduct = DB::transaction(function () use ($request, $product, $validated, &$uploadedPaths): Product {
                $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

                $imagePath = $lockedProduct->image_path;
                $newPrimaryImagePath = null;
                if ($request->hasFile('image')) {
                    $newPrimaryImagePath = app(ImageUploadService::class)->store($request->file('image'), 'products', 1400);
                    $uploadedPaths[] = $newPrimaryImagePath;
                    $imagePath = $newPrimaryImagePath;
                }

                $specifications = array_key_exists('specifications', $validated)
                    ? $this->normalizeSpecifications($validated['specifications'])
                    : ($request->exists('specifications') ? [] : $lockedProduct->specifications);

                $threshold = (int) ($validated['low_stock_threshold'] ?? $lockedProduct->low_stock_threshold ?? 5);
                $lockedProduct->update([
                    'name' => trim($validated['name']),
                    'description' => $validated['description'] ?? null,
                    'specifications' => is_array($specifications) && $specifications !== [] ? $specifications : null,
                    'useful_info' => $request->exists('useful_info')
                        ? (filled($validated['useful_info'] ?? null) ? trim((string) $validated['useful_info']) : null)
                        : $lockedProduct->useful_info,
                    'category' => $lockedProduct->store_id === null ? (($validated['category'] ?? null) ?: $lockedProduct->category) : null,
                    'subcategory' => filled($validated['subcategory'] ?? null) ? trim((string) $validated['subcategory']) : null,
                    'promo_tag' => filled($validated['promo_tag'] ?? null) ? trim((string) $validated['promo_tag']) : null,
                    'price' => $validated['price'],
                    'stock' => $validated['stock'],
                    'low_stock_threshold' => $threshold,
                    'low_stock_alerted_at' => (int) $validated['stock'] > $threshold ? null : $lockedProduct->low_stock_alerted_at,
                    'image_path' => $imagePath,
                    'is_active' => $validated['moderation_status'] === 'hidden' ? false : $request->boolean('is_active'),
                    'is_service' => $request->boolean('is_service'),
                    'service_duration_minutes' => $request->boolean('is_service') ? (int) ($validated['service_duration_minutes'] ?? 60) : null,
                    'requires_booking_slot' => $request->boolean('is_service') && $request->boolean('requires_booking_slot', true),
                    'is_preorder' => $request->boolean('is_preorder', false),
                    'preorder_date' => $request->boolean('is_preorder', false) ? ($validated['preorder_date'] ?? null) : null,
                    'moderation_status' => $validated['moderation_status'],
                    'moderation_reason' => $validated['moderation_reason'] ?? $lockedProduct->moderation_reason,
                ]);

                $this->syncImages($request, $lockedProduct, [], null, $newPrimaryImagePath, $uploadedPaths);
                if (array_key_exists('variants', $validated)) {
                    $this->syncVariants($lockedProduct, $validated['variants']);
                }

                return $lockedProduct->fresh();
            });
        } catch (\Throwable $exception) {
            $uploader = app(ImageUploadService::class);
            foreach ($uploadedPaths as $path) {
                $uploader->delete($path);
            }
            throw $exception;
        }

        if (
            $previousImagePath
            && $previousImagePath !== $updatedProduct->image_path
            && ! $updatedProduct->images()->where('path', $previousImagePath)->exists()
        ) {
            app(ImageUploadService::class)->delete($previousImagePath);
        }

        $audit->log(
            actor: $request->user(),
            action: 'product.updated',
            targetType: 'product',
            targetId: (int) $updatedProduct->id,
            reason: $validated['moderation_reason'] ?? 'Updated product via platform admin console.',
            before: $before,
            after: ['name' => $updatedProduct->name, 'price' => (float) $updatedProduct->price, 'stock' => (int) $updatedProduct->stock],
            request: $request,
        );

        return back()->with('status', "Product \"{$updatedProduct->name}\" updated.");
    }

    public function destroy(Request $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        $before = ['name' => $product->name, 'store_id' => $product->store_id];
        $deletedId = (int) $product->id;
        $deletedName = $product->name;

        $outcome = DB::transaction(function () use ($product): array {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($locked->orderItems()->exists() || $locked->bookings()->exists()) {
                $reason = $locked->orderItems()->exists() ? 'order history' : 'service booking history';
                $locked->update(['is_active' => false]);

                return ['archived' => true, 'reason' => $reason, 'files' => []];
            }

            $files = array_values(array_filter(array_merge(
                [$locked->image_path],
                $locked->images()->pluck('path')->all(),
            )));
            $locked->delete();

            return ['archived' => false, 'reason' => null, 'files' => $files];
        });

        if ($outcome['archived']) {
            $audit->log(
                actor: $request->user(),
                action: 'product.archived',
                targetType: 'product',
                targetId: $deletedId,
                reason: "Archived product with {$outcome['reason']} via platform admin console.",
                before: $before,
                after: ['is_active' => false],
                request: $request,
            );

            return back()->with('status', "Product \"{$deletedName}\" has {$outcome['reason']}, so it was archived instead of deleted.");
        }

        $uploader = app(ImageUploadService::class);
        foreach ($outcome['files'] as $path) {
            $uploader->delete($path);
        }

        $audit->log(
            actor: $request->user(),
            action: 'product.deleted',
            targetType: 'product',
            targetId: $deletedId,
            reason: 'Deleted product via platform admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Product \"{$deletedName}\" deleted.");
    }

    public function moderate(Request $request, Product $product, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'moderation_status' => ['required', Rule::in(['approved', 'flagged', 'hidden'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = [
            'moderation_status' => $product->moderation_status,
            'is_active' => (bool) $product->is_active,
        ];
        $product->update([
            'moderation_status' => $validated['moderation_status'],
            'moderation_reason' => $validated['reason'],
            'is_active' => $validated['moderation_status'] === 'hidden' ? false : $product->is_active,
        ]);

        $audit->log(
            actor: $request->user(),
            action: "product.moderation_{$validated['moderation_status']}",
            targetType: 'product',
            targetId: (int) $product->id,
            reason: $validated['reason'],
            before: $before,
            after: [
                'moderation_status' => $validated['moderation_status'],
                'is_active' => (bool) $product->is_active,
            ],
            request: $request,
        );

        if ($before['moderation_status'] !== $product->moderation_status) {
            $notifications->notifyProductModerationChanged($product->fresh() ?? $product);
        }

        return back()->with('status', "Product \"{$product->name}\" marked as {$validated['moderation_status']}.");
    }

    private function uniqueProductSlug(string $name, ?Store $store): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $counter = 2;

        while (
            $store
                ? $store->products()->where('slug', $slug)->exists()
                : Product::whereNull('store_id')->where('slug', $slug)->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}

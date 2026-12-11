<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Support\SellerAdminContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $products = $store->products()->latest()->get();

        return Inertia::render('Dashboard/Products', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'products' => $products->map(fn (Product $product) => [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'description' => $product->description,
                    'subcategory' => $product->subcategory,
                    'promoTag' => $product->promo_tag,
                    'price' => (float) $product->price,
                    'stock' => (int) $product->stock,
                    'imageUrl' => $product->imageUrl(),
                    'active' => (bool) $product->is_active,
                ])->values(),
                'subcategories' => $store->subcategories ?? [],
                'billingTier' => $store->billing_tier,
                'listingLimit' => $store->billing_tier === 'paid' ? null : (int) config('paystack.free_product_limit', Store::FREE_PRODUCT_LIMIT),
            ],
        ));
    }

    public function store(Request $request, Store $store): JsonResponse|RedirectResponse
    {
        $this->authorizeStore($request, $store);

        $validated = $this->validateProduct($request, $store);

        $product = DB::transaction(function () use ($request, $store, $validated): Product {
            $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            $limit = (int) config('paystack.free_product_limit', Store::FREE_PRODUCT_LIMIT);
            if ($lockedStore->billing_tier !== 'paid' && $lockedStore->products()->count() >= $limit) {
                throw ValidationException::withMessages([
                    'listing_limit' => "Free shops can list up to {$limit} products. Upgrade to Pro for unlimited listings.",
                ]);
            }

            $imagePath = $request->hasFile('image')
                ? $request->file('image')->store('products', 'public')
                : null;

            return $lockedStore->products()->create([
                'name' => $validated['name'],
                'slug' => $this->uniqueSlugForStore($lockedStore, $validated['name']),
                'description' => $validated['description'] ?? null,
                'subcategory' => $validated['subcategory'] ?? null,
                'promo_tag' => $validated['promo_tag'] ?? null,
                'price' => $validated['price'],
                'stock' => $validated['stock'],
                'image_path' => $imagePath,
                'is_active' => $request->boolean('is_active', true),
            ]);
        });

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

        $validated = $this->validateProduct($request, $store);

        $imagePath = $product->image_path;
        $previousImagePath = $product->image_path;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');
        }

        $product->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'subcategory' => $validated['subcategory'] ?? null,
            'promo_tag' => $store->billing_tier === 'paid' ? ($validated['promo_tag'] ?? null) : $product->promo_tag,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($imagePath !== $previousImagePath && $previousImagePath && ! Str::startsWith($previousImagePath, ['http://', 'https://', '/'])) {
            Storage::disk('public')->delete($previousImagePath);
        }

        if (! $request->expectsJson()) {
            return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
                ->with('status', 'Product updated.');
        }

        return response()->json([
            'product' => $product->fresh(),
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
        $product->delete();

        if ($imagePath && ! Str::startsWith($imagePath, ['http://', 'https://', '/'])) {
            Storage::disk('public')->delete($imagePath);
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
        abort_unless($store->user_id === $request->user()->id, 403);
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
            'subcategory' => ['nullable', 'string', Rule::in($store->subcategories ?? [])],
            'promo_tag' => ['nullable', $store->billing_tier === 'paid' ? 'string' : 'prohibited', 'max:40'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'max:4096'],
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

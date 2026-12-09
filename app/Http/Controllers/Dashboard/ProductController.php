<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function store(Request $request, Store $store): JsonResponse|RedirectResponse
    {
        $this->authorizeStore($request, $store);

        $validated = $this->validateProduct($request, $store);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');
        }

        $product = $store->products()->create([
            'name' => $validated['name'],
            'slug' => $this->uniqueSlugForStore($store, $validated['name']),
            'description' => $validated['description'] ?? null,
            'subcategory' => $validated['subcategory'] ?? null,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if (! $request->expectsJson()) {
            return redirect()->route('dashboard.index', ['store' => $store->slug])
                ->with('status', 'Your first product has been added to the shop.');
        }

        return response()->json([
            'product' => $product,
        ], 201);
    }

    public function update(Request $request, Store $store, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $store, $product);

        $validated = $this->validateProduct($request, $store);

        $imagePath = $product->image_path;
        if ($request->hasFile('image')) {
            if ($imagePath && ! Str::startsWith($imagePath, ['http://', 'https://', '/'])) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = $request->file('image')->store('products', 'public');
        }

        $product->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'subcategory' => $validated['subcategory'] ?? null,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active'),
        ]);

        return response()->json([
            'product' => $product->fresh(),
        ]);
    }

    public function destroy(Request $request, Store $store, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $store, $product);

        if ($product->image_path && ! Str::startsWith($product->image_path, ['http://', 'https://', '/'])) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->delete();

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

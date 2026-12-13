<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $filter = (string) $request->query('filter', 'all');
        $search = trim((string) $request->query('q', ''));
        $products = $store->products()->with('variants')->latest()->get();

        $lowStockItems = [];
        $rows = [];
        foreach ($products as $product) {
            $hasVariants = $product->variants->isNotEmpty();
            $isLow = ! $hasVariants && $product->is_active && $product->stock <= $product->low_stock_threshold;
            if ($isLow) {
                $lowStockItems[] = [
                    'productId' => (int) $product->id,
                    'variantId' => null,
                    'name' => $product->name,
                    'stock' => (int) $product->stock,
                    'threshold' => (int) $product->low_stock_threshold,
                ];
            }

            foreach ($product->variants as $variant) {
                if ($variant->is_active && $variant->stock <= $variant->low_stock_threshold) {
                    $lowStockItems[] = [
                        'productId' => (int) $product->id,
                        'variantId' => (int) $variant->id,
                        'name' => "{$product->name} — {$variant->name}",
                        'stock' => (int) $variant->stock,
                        'threshold' => (int) $variant->low_stock_threshold,
                    ];
                }
            }

            if ($filter === 'low_stock') {
                $variantLow = $product->variants->contains(fn (ProductVariant $v) => $v->is_active && $v->stock <= $v->low_stock_threshold);
                if (! $isLow && ! $variantLow) {
                    continue;
                }
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $matchesProduct = str_contains(mb_strtolower($product->name), $needle);
                $matchesVariant = $product->variants->contains(fn (ProductVariant $v) => str_contains(mb_strtolower($v->name), $needle));
                if (! $matchesProduct && ! $matchesVariant) {
                    continue;
                }
            }

            $rows[] = [
                'id' => (int) $product->id,
                'name' => $product->name,
                'stock' => (int) $product->stock,
                'lowStockThreshold' => (int) $product->low_stock_threshold,
                'active' => (bool) $product->is_active,
                'imageUrl' => $product->imageUrl(),
                'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                    'id' => (int) $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'stock' => (int) $variant->stock,
                    'lowStockThreshold' => (int) $variant->low_stock_threshold,
                    'active' => (bool) $variant->is_active,
                ])->values(),
            ];
        }

        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));
        $collection = collect($rows);
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $collection->forPage($page, $perPage)->values(),
            $collection->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Dashboard/Inventory', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'filter' => $filter,
                'search' => $search,
                'items' => $paginated,
                'lowStockAlerts' => $lowStockItems,
            ],
        ));
    }

    public function bulkUpdate(Request $request, Store $store): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        $validated = $request->validate([
            'products' => ['nullable', 'array'],
            'products.*.id' => ['required', 'integer'],
            'products.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'products.*.low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['required', 'integer'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'variants.*.low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        DB::transaction(function () use ($store, $validated): void {
            $touchedProducts = [];

            foreach ($validated['products'] ?? [] as $entry) {
                $product = Product::where('store_id', $store->id)->whereKey($entry['id'])->first();
                if (! $product) {
                    continue;
                }

                $newStock = (int) $entry['stock'];
                $threshold = (int) $entry['low_stock_threshold'];
                $product->update([
                    'stock' => $newStock,
                    'low_stock_threshold' => $threshold,
                    'low_stock_alerted_at' => $newStock > $threshold ? null : $product->low_stock_alerted_at,
                ]);
            }

            foreach ($validated['variants'] ?? [] as $entry) {
                $variant = ProductVariant::whereHas('product', fn ($q) => $q->where('store_id', $store->id))
                    ->whereKey($entry['id'])
                    ->first();
                if (! $variant) {
                    continue;
                }

                $variant->update([
                    'stock' => (int) $entry['stock'],
                    'low_stock_threshold' => (int) $entry['low_stock_threshold'],
                ]);
                $touchedProducts[$variant->product_id] = $variant->product;
            }

            foreach ($touchedProducts as $product) {
                $product?->syncStockFromVariants();
            }
        });

        return back()->with('status', 'Inventory updated.');
    }
}

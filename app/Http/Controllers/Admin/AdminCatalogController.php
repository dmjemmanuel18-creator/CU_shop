<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminCatalogController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $moderation = trim((string) $request->query('moderation', 'all'));

        $query = Product::query()->with('store:id,name,slug')->withCount('variants')->latest();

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
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        }

        $products = $query->paginate(20)->withQueryString()->through(fn (Product $product) => [
            'id' => (int) $product->id,
            'name' => $product->name,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'lowStockThreshold' => (int) $product->low_stock_threshold,
            'isActive' => (bool) $product->is_active,
            'moderationStatus' => $product->moderation_status,
            'moderationReason' => $product->moderation_reason,
            'variantsCount' => (int) $product->variants_count,
            'storeName' => $product->store?->name ?? 'Unknown',
            'storeSlug' => $product->store?->slug ?? '',
            'createdAt' => $product->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/Catalog', [
            'badges' => AdminContext::badges(),
            'products' => $products,
            'search' => $search,
            'moderationFilter' => $moderation,
        ]);
    }

    public function moderate(Request $request, Product $product, AuditLogger $audit): RedirectResponse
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

        return back()->with('status', "Product \"{$product->name}\" marked as {$validated['moderation_status']}.");
    }
}

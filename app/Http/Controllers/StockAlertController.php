<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StockAlertController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:255'],
        ]);

        $email = strtolower(trim((string) ($validated['email'] ?? $user?->email ?? '')));
        if ($email === '') {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address so we can notify you.']);
        }

        $product = Product::with('store')->findOrFail($validated['product_id']);
        $variantId = isset($validated['product_variant_id']) ? (int) $validated['product_variant_id'] : null;

        if ($variantId !== null) {
            $variant = ProductVariant::where('product_id', $product->id)->whereKey($variantId)->firstOrFail();
            if ($variant->stock > 0) {
                throw ValidationException::withMessages(['product_id' => 'This option is already back in stock!']);
            }
        } elseif ($product->stock > 0) {
            throw ValidationException::withMessages(['product_id' => 'This item is already in stock!']);
        }

        $existing = StockAlert::query()
            ->where('product_id', $product->id)
            ->where('product_variant_id', $variantId)
            ->where('email', $email)
            ->whereNull('notified_at')
            ->first();

        if (! $existing) {
            StockAlert::create([
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'user_id' => $user?->id,
                'email' => $email,
            ]);
        }

        $message = "We'll notify {$email} as soon as {$product->name} is back in stock.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 201);
        }

        return back()->with('status', $message);
    }
}

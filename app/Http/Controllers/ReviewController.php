<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Review;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function store(Request $request, string $orderNumber): RedirectResponse
    {
        $user = $request->user();
        $order = Order::with('items')
            ->where('order_number', $orderNumber)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if ($order->status !== 'completed' && $order->payment_status !== 'paid') {
            throw ValidationException::withMessages([
                'rating' => 'Only paid or completed purchases can be reviewed.',
            ]);
        }

        $validated = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:1500'],
        ]);

        $productId = isset($validated['product_id']) ? (int) $validated['product_id'] : null;
        if ($productId !== null && ! $order->items->contains('product_id', $productId)) {
            throw ValidationException::withMessages([
                'product_id' => 'You can only review products included in this order.',
            ]);
        }

        $exists = Review::where('order_id', $order->id)
            ->where('user_id', $user->id)
            ->where('product_id', $productId)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'rating' => 'You have already reviewed this purchase.',
            ]);
        }

        Review::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'product_id' => $productId,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'title' => $validated['title'] ?? null,
            'body' => $validated['body'] ?? null,
            'status' => 'published',
        ]);

        return back()->with('status', 'Thanks! Your verified purchase review has been published.');
    }

    public function reply(Request $request, Store $store, Review $review): RedirectResponse
    {
        abort_unless($store->user_id === $request->user()->id, 403);
        abort_unless($review->store_id === $store->id, 404);

        $validated = $request->validate([
            'seller_reply' => ['required', 'string', 'max:1000'],
        ]);

        $review->update([
            'seller_reply' => $validated['seller_reply'],
            'seller_replied_at' => now(),
        ]);

        return back()->with('status', 'Reply posted to customer review.');
    }
}

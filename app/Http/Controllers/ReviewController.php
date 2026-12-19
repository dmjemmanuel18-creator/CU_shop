<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function store(Request $request, string $orderNumber, NotificationDispatcher $notifications): RedirectResponse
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

        $validated = $this->validateReview($request, true);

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

        $review = Review::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'product_id' => $productId,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'title' => filled($validated['title'] ?? null) ? trim((string) $validated['title']) : null,
            'body' => filled($validated['body'] ?? null) ? trim((string) $validated['body']) : null,
            'status' => 'published',
        ]);

        $notifications->notifyReviewSubmitted($review);

        return back()->with('status', 'Thanks! Your verified purchase review has been published.');
    }

    public function storeForStore(Request $request, Store $store, NotificationDispatcher $notifications): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->isStoreAccessible($store), 404);

        if ($store->isManagedBy($user)) {
            throw ValidationException::withMessages([
                'rating' => 'You cannot review your own shop.',
            ]);
        }

        $validated = $this->validateReview($request);

        $alreadyReviewed = Review::where('store_id', $store->id)
            ->whereNull('product_id')
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyReviewed) {
            throw ValidationException::withMessages([
                'rating' => 'You have already reviewed this shop.',
            ]);
        }

        $verifiedOrderId = $this->matchingVerifiedOrderId($user, $store, null);

        $review = Review::create([
            'order_id' => $verifiedOrderId,
            'store_id' => $store->id,
            'product_id' => null,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'title' => filled($validated['title'] ?? null) ? trim((string) $validated['title']) : null,
            'body' => filled($validated['body'] ?? null) ? trim((string) $validated['body']) : null,
            'status' => 'published',
        ]);

        $notifications->notifyReviewSubmitted($review);

        return back()->with('status', 'Thanks! Your shop review has been published.');
    }

    public function storeForProduct(Request $request, Store $store, string $productSlug, NotificationDispatcher $notifications): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->isStoreAccessible($store), 404);

        $product = $store->products()
            ->where('is_active', true)
            ->where('moderation_status', '!=', 'hidden')
            ->where('slug', $productSlug)
            ->firstOrFail();

        if ($store->isManagedBy($user)) {
            throw ValidationException::withMessages([
                'rating' => 'You cannot review your own product.',
            ]);
        }

        $validated = $this->validateReview($request);

        $alreadyReviewed = Review::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyReviewed) {
            throw ValidationException::withMessages([
                'rating' => 'You have already reviewed this product.',
            ]);
        }

        $verifiedOrderId = $this->matchingVerifiedOrderId($user, $store, $product);

        $review = Review::create([
            'order_id' => $verifiedOrderId,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'title' => filled($validated['title'] ?? null) ? trim((string) $validated['title']) : null,
            'body' => filled($validated['body'] ?? null) ? trim((string) $validated['body']) : null,
            'status' => 'published',
        ]);

        $notifications->notifyReviewSubmitted($review);

        return back()->with('status', 'Thanks! Your product review has been published.');
    }

    public function reply(Request $request, Store $store, Review $review): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);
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

    /**
     * @return array<string, mixed>
     */
    private function validateReview(Request $request, bool $allowProductId = false): array
    {
        return $request->validate(array_filter([
            'product_id' => $allowProductId ? ['nullable', 'integer'] : null,
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:1500'],
        ]));
    }

    private function matchingVerifiedOrderId(User $user, Store $store, ?Product $product): ?int
    {
        $query = Order::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->where(function ($orders): void {
                $orders->where('status', 'completed')->orWhere('payment_status', 'paid');
            })
            ->whereDoesntHave('reviews', function ($reviews) use ($user, $product): void {
                $reviews->where('user_id', $user->id);
                if ($product) {
                    $reviews->where('product_id', $product->id);
                } else {
                    $reviews->whereNull('product_id');
                }
            });

        if ($product) {
            $query->whereHas('items', fn ($items) => $items->where('product_id', $product->id));
        }

        return $query->latest()->value('id');
    }

    private function isStoreAccessible(Store $store): bool
    {
        $store->loadMissing('user:id,is_suspended');

        return $store->is_active
            && $store->status === 'active'
            && $store->suspended_at === null
            && ! ($store->user?->is_suspended ?? false);
    }
}

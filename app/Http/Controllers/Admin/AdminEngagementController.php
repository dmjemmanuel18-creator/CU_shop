<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Favorite;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminEngagementController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $notifRead = trim((string) $request->query('notif_read', 'all'));
        $favType = trim((string) $request->query('fav_type', 'all'));

        $notifQuery = UserNotification::query()
            ->with('user:id,name,email')
            ->latest();

        if ($notifRead === 'unread') {
            $notifQuery->whereNull('read_at');
        } elseif ($notifRead === 'read') {
            $notifQuery->whereNotNull('read_at');
        } else {
            $notifRead = 'all';
        }

        if ($search !== '') {
            $notifQuery->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $userNotifications = $notifQuery
            ->paginate(15, ['*'], 'notif_page')
            ->withQueryString()
            ->through(fn (UserNotification $n) => [
                'id' => (int) $n->id,
                'userId' => (int) $n->user_id,
                'userName' => $n->user?->name ?? 'User',
                'userEmail' => $n->user?->email ?? '',
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'actionUrl' => $n->action_url,
                'isRead' => $n->read_at !== null,
                'createdAt' => $n->created_at?->toIso8601String(),
            ]);

        $favQuery = Favorite::query()->with('user:id,name,email')->latest();
        if (in_array($favType, ['store', 'product'], true)) {
            $favQuery->where('favoritable_type', $favType);
        } else {
            $favType = 'all';
        }
        if ($search !== '') {
            $favQuery->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
        }

        $paginatedFavorites = $favQuery->paginate(15, ['*'], 'fav_page')->withQueryString();
        $favCollection = $paginatedFavorites->getCollection();
        $storeNames = Store::whereIn('id', $favCollection->where('favoritable_type', 'store')->pluck('favoritable_id'))->pluck('name', 'id');
        $productNames = Product::whereIn('id', $favCollection->where('favoritable_type', 'product')->pluck('favoritable_id'))->pluck('name', 'id');

        $favorites = $paginatedFavorites->through(fn (Favorite $fav) => [
            'id' => (int) $fav->id,
            'userId' => (int) $fav->user_id,
            'userName' => $fav->user?->name ?? 'User',
            'userEmail' => $fav->user?->email ?? '',
            'favoritableType' => $fav->favoritable_type,
            'favoritableId' => (int) $fav->favoritable_id,
            'targetName' => $fav->favoritable_type === 'store'
                ? ($storeNames[$fav->favoritable_id] ?? "Store #{$fav->favoritable_id}")
                : ($productNames[$fav->favoritable_id] ?? "Product #{$fav->favoritable_id}"),
            'createdAt' => $fav->created_at?->toIso8601String(),
        ]);

        $cartQuery = CartItem::query()
            ->with(['user:id,name,email', 'store:id,name', 'seller:id,name', 'product:id,name,price', 'variant:id,name'])
            ->latest();

        if ($search !== '') {
            $cartQuery->where(function ($q) use ($search): void {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        }

        $cartItems = $cartQuery
            ->paginate(15, ['*'], 'cart_page')
            ->withQueryString()
            ->through(fn (CartItem $item) => [
                'id' => (int) $item->id,
                'userId' => (int) $item->user_id,
                'userName' => $item->user?->name ?? 'User',
                'userEmail' => $item->user?->email ?? '',
                'productId' => (int) $item->product_id,
                'productName' => $item->product?->name ?? 'Product',
                'variantName' => $item->variant?->name,
                'sellerName' => $item->store?->name ?? ($item->seller ? $item->seller->name . ' · Direct' : 'Unknown'),
                'quantity' => (int) $item->quantity,
                'updatedAt' => $item->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Engagement', [
            'badges' => AdminContext::badges(),
            'userNotifications' => $userNotifications,
            'favorites' => $favorites,
            'cartItems' => $cartItems,
            'search' => $search,
            'notifReadFilter' => $notifRead,
            'favTypeFilter' => $favType,
            'userOptions' => User::query()
                ->where('is_suspended', false)
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => $u->name, 'email' => $u->email])
                ->values(),
            'storeOptions' => Store::query()
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name'])
                ->map(fn (Store $s) => ['id' => (int) $s->id, 'name' => $s->name])
                ->values(),
            'productOptions' => Product::query()
                ->with('store:id,name')
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'store_id', 'name'])
                ->map(fn (Product $p) => ['id' => (int) $p->id, 'name' => $p->name, 'storeName' => $p->store?->name ?? 'Standalone'])
                ->values(),
        ]);
    }

    public function storeNotification(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'audience' => ['required', Rule::in(['single', 'all', 'customers', 'vendors'])],
            'user_id' => ['required_if:audience,single', 'nullable', 'integer', 'exists:users,id'],
            'type' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['nullable', 'string', 'max:1000'],
            'action_url' => ['nullable', 'string', 'max:500'],
        ]);

        $recipients = $validated['audience'] === 'single'
            ? User::whereKey($validated['user_id'])->pluck('id')
            : User::query()
                ->where('is_suspended', false)
                ->when($validated['audience'] === 'customers', fn ($q) => $q->where('role', 'customer'))
                ->when($validated['audience'] === 'vendors', fn ($q) => $q->where('role', 'vendor'))
                ->pluck('id');

        foreach ($recipients as $recipientId) {
            UserNotification::create([
                'user_id' => $recipientId,
                'type' => trim($validated['type']),
                'title' => trim($validated['title']),
                'body' => ($validated['body'] ?? null) ?: null,
                'action_url' => ($validated['action_url'] ?? null) ?: null,
            ]);
        }

        $audit->log(
            actor: $request->user(),
            action: 'user_notification.created',
            targetType: 'user_notification',
            targetId: (int) ($recipients->first() ?? 0),
            reason: "Sent notification ({$validated['audience']}) via admin console.",
            after: ['audience' => $validated['audience'], 'count' => $recipients->count(), 'title' => $validated['title']],
            request: $request,
        );

        return back()->with('status', "Sent notification to {$recipients->count()} user(s).");
    }

    public function updateNotification(Request $request, UserNotification $notification, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['nullable', 'string', 'max:1000'],
            'action_url' => ['nullable', 'string', 'max:500'],
            'is_read' => ['nullable', 'boolean'],
        ]);

        $before = ['title' => $notification->title, 'is_read' => $notification->read_at !== null];
        $notification->update([
            'type' => trim($validated['type']),
            'title' => trim($validated['title']),
            'body' => ($validated['body'] ?? null) ?: null,
            'action_url' => ($validated['action_url'] ?? null) ?: null,
            'read_at' => $request->boolean('is_read') ? ($notification->read_at ?? now()) : null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'user_notification.updated',
            targetType: 'user_notification',
            targetId: (int) $notification->id,
            reason: 'Updated user notification via admin console.',
            before: $before,
            after: ['title' => $notification->title, 'is_read' => $notification->read_at !== null],
            request: $request,
        );

        return back()->with('status', "Notification #{$notification->id} updated.");
    }

    public function destroyNotification(Request $request, UserNotification $notification, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $notification->id;
        $notification->delete();

        $audit->log(
            actor: $request->user(),
            action: 'user_notification.deleted',
            targetType: 'user_notification',
            targetId: $id,
            reason: 'Deleted user notification via admin console.',
            request: $request,
        );

        return back()->with('status', "Notification #{$id} deleted.");
    }

    public function storeFavorite(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'favoritable_type' => ['required', Rule::in(['store', 'product'])],
            'favoritable_id' => ['required', 'integer', 'min:1'],
        ]);

        if ($validated['favoritable_type'] === 'store') {
            Store::findOrFail($validated['favoritable_id']);
        } else {
            Product::findOrFail($validated['favoritable_id']);
        }

        $fav = Favorite::firstOrCreate($validated);

        $audit->log(
            actor: $request->user(),
            action: 'favorite.created',
            targetType: 'favorite',
            targetId: (int) $fav->id,
            reason: 'Created user favorite via admin console.',
            after: $validated,
            request: $request,
        );

        return back()->with('status', "Favorite #{$fav->id} saved.");
    }

    public function destroyFavorite(Request $request, Favorite $favorite, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $favorite->id;
        $favorite->delete();

        $audit->log(
            actor: $request->user(),
            action: 'favorite.deleted',
            targetType: 'favorite',
            targetId: $id,
            reason: 'Deleted favorite via admin console.',
            request: $request,
        );

        return back()->with('status', "Favorite #{$id} deleted.");
    }

    public function storeCartItem(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $item = CartItem::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'product_id' => $product->id,
                'product_variant_id' => null,
            ],
            [
                'store_id' => $product->store_id,
                'seller_user_id' => $product->store_id ? null : $product->user_id,
                'quantity' => $validated['quantity'],
            ],
        );

        $audit->log(
            actor: $request->user(),
            action: 'cart_item.created',
            targetType: 'cart_item',
            targetId: (int) $item->id,
            reason: 'Added cart item via admin console.',
            after: ['user_id' => $item->user_id, 'product_id' => $item->product_id, 'quantity' => $item->quantity],
            request: $request,
        );

        return back()->with('status', "Cart item #{$item->id} saved.");
    }

    public function updateCartItem(Request $request, CartItem $cartItem, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $before = ['quantity' => (int) $cartItem->quantity];
        $cartItem->update(['quantity' => $validated['quantity']]);

        $audit->log(
            actor: $request->user(),
            action: 'cart_item.updated',
            targetType: 'cart_item',
            targetId: (int) $cartItem->id,
            reason: 'Updated cart item quantity via admin console.',
            before: $before,
            after: ['quantity' => (int) $cartItem->quantity],
            request: $request,
        );

        return back()->with('status', "Cart item #{$cartItem->id} updated.");
    }

    public function destroyCartItem(Request $request, CartItem $cartItem, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $cartItem->id;
        $cartItem->delete();

        $audit->log(
            actor: $request->user(),
            action: 'cart_item.deleted',
            targetType: 'cart_item',
            targetId: $id,
            reason: 'Removed cart item via admin console.',
            request: $request,
        );

        return back()->with('status', "Cart item #{$id} deleted.");
    }
}

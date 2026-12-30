<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CategoryArtwork;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Services\AuditLogger;
use App\Services\ImageUploadService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminCommerceController extends Controller
{
    public function coupons(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));
        $type = trim((string) $request->query('type', 'all'));
        $query = Coupon::query()->with('store:id,name,slug')->latest();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } else {
            $status = 'all';
        }

        if (in_array($type, ['percentage', 'fixed'], true)) {
            $query->where('type', $type);
        } else {
            $type = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        }

        $coupons = $query->paginate(25)->withQueryString()->through(fn (Coupon $c) => [
            'id' => (int) $c->id,
            'storeId' => (int) $c->store_id,
            'storeName' => $c->store?->name ?? 'Unknown',
            'storeSlug' => $c->store?->slug ?? '',
            'code' => $c->code,
            'type' => $c->type,
            'value' => (float) $c->value,
            'minOrderAmount' => $c->min_order_amount !== null ? (float) $c->min_order_amount : null,
            'maxDiscountAmount' => $c->max_discount_amount !== null ? (float) $c->max_discount_amount : null,
            'maxUses' => $c->max_uses,
            'usedCount' => (int) $c->used_count,
            'startsAt' => $c->starts_at?->format('Y-m-d'),
            'expiresAt' => $c->expires_at?->format('Y-m-d'),
            'isActive' => (bool) $c->is_active,
        ]);

        return Inertia::render('Admin/Coupons', [
            'badges' => AdminContext::badges(),
            'coupons' => $coupons,
            'search' => $search,
            'statusFilter' => $status,
            'typeFilter' => $type,
            'storeOptions' => Store::query()
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Store $s) => ['id' => (int) $s->id, 'name' => $s->name, 'slug' => $s->slug])
                ->values(),
        ]);
    }

    public function storeCoupon(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'code' => ['required', 'string', 'max:40'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $normalizedCode = strtoupper(trim($validated['code']));
        if (Coupon::where('store_id', $validated['store_id'])->where('code', $normalizedCode)->exists()) {
            throw ValidationException::withMessages(['code' => 'This coupon code already exists for the selected shop.']);
        }
        if ($validated['type'] === 'percentage' && (float) $validated['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'Percentage discount cannot exceed 100%.']);
        }

        $coupon = Coupon::create([
            'store_id' => $validated['store_id'],
            'code' => $normalizedCode,
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => $validated['min_order_amount'] ?? null,
            'max_discount_amount' => $validated['max_discount_amount'] ?? null,
            'max_uses' => $validated['max_uses'] ?? null,
            'starts_at' => $validated['starts_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'coupon.created',
            targetType: 'coupon',
            targetId: (int) $coupon->id,
            reason: 'Created coupon via admin console.',
            after: ['store_id' => $coupon->store_id, 'code' => $coupon->code],
            request: $request,
        );

        return back()->with('status', "Coupon {$coupon->code} created.");
    }

    public function updateCoupon(Request $request, Coupon $coupon, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $normalizedCode = strtoupper(trim($validated['code']));
        if (Coupon::where('store_id', $coupon->store_id)->where('code', $normalizedCode)->whereKeyNot($coupon->id)->exists()) {
            throw ValidationException::withMessages(['code' => 'This coupon code already exists for the shop.']);
        }
        if ($validated['type'] === 'percentage' && (float) $validated['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'Percentage discount cannot exceed 100%.']);
        }

        $before = ['code' => $coupon->code, 'value' => (float) $coupon->value, 'is_active' => (bool) $coupon->is_active];
        $coupon->update([
            'code' => $normalizedCode,
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => $validated['min_order_amount'] ?? null,
            'max_discount_amount' => $validated['max_discount_amount'] ?? null,
            'max_uses' => $validated['max_uses'] ?? null,
            'starts_at' => $validated['starts_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'coupon.updated',
            targetType: 'coupon',
            targetId: (int) $coupon->id,
            reason: 'Updated coupon via admin console.',
            before: $before,
            after: ['code' => $coupon->code, 'value' => (float) $coupon->value, 'is_active' => (bool) $coupon->is_active],
            request: $request,
        );

        return back()->with('status', "Coupon {$coupon->code} updated.");
    }

    public function destroyCoupon(Request $request, Coupon $coupon, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $coupon->id;
        $code = $coupon->code;
        $coupon->delete();

        $audit->log(
            actor: $request->user(),
            action: 'coupon.deleted',
            targetType: 'coupon',
            targetId: $id,
            reason: 'Deleted coupon via admin console.',
            before: ['code' => $code],
            request: $request,
        );

        return back()->with('status', "Coupon {$code} deleted.");
    }

    public function bookings(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));
        $query = ServiceBooking::query()
            ->with(['store:id,name,slug', 'product:id,name'])
            ->latest();

        if (in_array($status, ['requested', 'confirmed', 'completed', 'cancelled'], true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('buyer_name', 'like', "%{$search}%")
                    ->orWhere('buyer_phone', 'like', "%{$search}%")
                    ->orWhere('time_slot', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        $bookings = $query->paginate(25)->withQueryString()->through(fn (ServiceBooking $b) => [
            'id' => (int) $b->id,
            'storeId' => (int) $b->store_id,
            'productId' => (int) $b->product_id,
            'storeName' => $b->store?->name ?? 'Unknown',
            'productName' => $b->product?->name ?? 'Service',
            'buyerName' => $b->buyer_name,
            'buyerPhone' => $b->buyer_phone,
            'buyerEmail' => $b->buyer_email,
            'scheduledDate' => $b->scheduled_date?->format('Y-m-d'),
            'timeSlot' => $b->time_slot,
            'locationNote' => $b->location_note,
            'customRequirements' => $b->custom_requirements,
            'status' => $b->status,
            'sellerNote' => $b->seller_note,
        ]);

        return Inertia::render('Admin/Bookings', [
            'badges' => AdminContext::badges(),
            'bookings' => $bookings,
            'search' => $search,
            'statusFilter' => $status,
            'serviceProducts' => Product::query()
                ->with('store:id,name')
                ->whereNotNull('store_id')
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'store_id', 'name', 'is_service'])
                ->map(fn (Product $p) => [
                    'id' => (int) $p->id,
                    'storeId' => (int) $p->store_id,
                    'name' => $p->name,
                    'storeName' => $p->store?->name ?? '',
                    'isService' => (bool) $p->is_service,
                ])->values(),
        ]);
    }

    public function storeBooking(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'scheduled_date' => ['required', 'date'],
            'time_slot' => ['required', 'string', 'max:40'],
            'location_note' => ['nullable', 'string', 'max:180'],
            'custom_requirements' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['requested', 'confirmed', 'completed', 'cancelled'])],
            'seller_note' => ['nullable', 'string', 'max:500'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        if (! $product->store_id) {
            throw ValidationException::withMessages(['product_id' => 'Bookings can only be attached to shop products/services.']);
        }

        $booking = ServiceBooking::create([
            'store_id' => $product->store_id,
            'product_id' => $product->id,
            'buyer_name' => trim($validated['buyer_name']),
            'buyer_phone' => trim($validated['buyer_phone']),
            'buyer_email' => ($validated['buyer_email'] ?? null) ?: null,
            'scheduled_date' => $validated['scheduled_date'],
            'time_slot' => trim($validated['time_slot']),
            'location_note' => ($validated['location_note'] ?? null) ?: null,
            'custom_requirements' => ($validated['custom_requirements'] ?? null) ?: null,
            'status' => $validated['status'],
            'seller_note' => ($validated['seller_note'] ?? null) ?: null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'booking.created',
            targetType: 'service_booking',
            targetId: (int) $booking->id,
            reason: 'Created booking via admin console.',
            after: ['store_id' => $booking->store_id, 'product_id' => $booking->product_id, 'status' => $booking->status],
            request: $request,
        );

        return back()->with('status', "Booking #{$booking->id} created.");
    }

    public function updateBooking(Request $request, ServiceBooking $booking, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'scheduled_date' => ['required', 'date'],
            'time_slot' => ['required', 'string', 'max:40'],
            'location_note' => ['nullable', 'string', 'max:180'],
            'custom_requirements' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['requested', 'confirmed', 'completed', 'cancelled'])],
            'seller_note' => ['nullable', 'string', 'max:500'],
        ]);

        $before = ['status' => $booking->status, 'scheduled_date' => $booking->scheduled_date?->format('Y-m-d')];
        $booking->update([
            'buyer_name' => trim($validated['buyer_name']),
            'buyer_phone' => trim($validated['buyer_phone']),
            'buyer_email' => ($validated['buyer_email'] ?? null) ?: null,
            'scheduled_date' => $validated['scheduled_date'],
            'time_slot' => trim($validated['time_slot']),
            'location_note' => ($validated['location_note'] ?? null) ?: null,
            'custom_requirements' => ($validated['custom_requirements'] ?? null) ?: null,
            'status' => $validated['status'],
            'seller_note' => ($validated['seller_note'] ?? null) ?: null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'booking.updated',
            targetType: 'service_booking',
            targetId: (int) $booking->id,
            reason: 'Updated booking via admin console.',
            before: $before,
            after: ['status' => $booking->status, 'scheduled_date' => $booking->scheduled_date?->format('Y-m-d')],
            request: $request,
        );

        return back()->with('status', "Booking #{$booking->id} updated.");
    }

    public function destroyBooking(Request $request, ServiceBooking $booking, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $booking->id;
        $booking->delete();

        $audit->log(
            actor: $request->user(),
            action: 'booking.deleted',
            targetType: 'service_booking',
            targetId: $id,
            reason: 'Deleted service booking via admin console.',
            request: $request,
        );

        return back()->with('status', "Booking #{$id} deleted.");
    }

    public function categories(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $query = CategoryArtwork::query()->orderBy('category');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('category', 'like', "%{$search}%")
                    ->orWhere('image_path', 'like', "%{$search}%");
            });
        }

        $artworks = $query
            ->paginate(15)
            ->withQueryString()
            ->through(fn (CategoryArtwork $art) => [
                'id' => (int) $art->id,
                'category' => $art->category,
                'imagePath' => $art->image_path,
                'imageUrl' => Str::startsWith($art->image_path, ['http://', 'https://', '/'])
                    ? $art->image_path
                    : asset($art->image_path),
            ]);

        return Inertia::render('Admin/Categories', [
            'badges' => AdminContext::badges(),
            'artworks' => $artworks,
            'search' => $search,
            'defaultCategories' => Store::CATEGORIES,
        ]);
    }

    public function storeCategory(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:100', 'unique:category_artworks,category'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
        ]);

        $images = app(ImageUploadService::class);
        $storedPath = null;
        if ($request->hasFile('image')) {
            $storedPath = $images->store($request->file('image'), 'categories', 1000);
            $path = Storage::disk($images->diskName())->url($storedPath);
        } else {
            $path = trim((string) ($validated['image_path'] ?? ''));
        }

        if ($path === '') {
            throw ValidationException::withMessages(['image_path' => 'Provide an image upload or image path.']);
        }

        try {
            $artwork = CategoryArtwork::create([
                'category' => trim($validated['category']),
                'image_path' => $path,
            ]);
        } catch (\Throwable $exception) {
            if ($storedPath) {
                $images->delete($storedPath);
            }
            throw $exception;
        }

        $audit->log(
            actor: $request->user(),
            action: 'category_artwork.created',
            targetType: 'category_artwork',
            targetId: (int) $artwork->id,
            reason: 'Added category artwork via admin console.',
            after: ['category' => $artwork->category, 'image_path' => $artwork->image_path],
            request: $request,
        );

        return back()->with('status', "Category artwork for {$artwork->category} created.");
    }

    public function updateCategory(Request $request, CategoryArtwork $categoryArtwork, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:100', Rule::unique('category_artworks', 'category')->ignore($categoryArtwork->id)],
            'image_path' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
        ]);

        $images = app(ImageUploadService::class);
        $previousImagePath = $categoryArtwork->image_path;
        $storedPath = null;
        if ($request->hasFile('image')) {
            $storedPath = $images->store($request->file('image'), 'categories', 1000);
            $path = Storage::disk($images->diskName())->url($storedPath);
        } else {
            $path = trim((string) ($validated['image_path'] ?? $categoryArtwork->image_path));
        }

        $before = ['category' => $categoryArtwork->category, 'image_path' => $categoryArtwork->image_path];
        try {
            $categoryArtwork->update([
                'category' => trim($validated['category']),
                'image_path' => $path ?: $categoryArtwork->image_path,
            ]);
        } catch (\Throwable $exception) {
            if ($storedPath) {
                $images->delete($storedPath);
            }
            throw $exception;
        }

        if ($storedPath && is_string($previousImagePath) && str_contains($previousImagePath, '/storage/categories/')) {
            $oldRel = ltrim(Str::after($previousImagePath, '/storage/'), '/');
            if ($oldRel !== '' && $oldRel !== $storedPath) {
                $images->delete($oldRel);
            }
        }

        $audit->log(
            actor: $request->user(),
            action: 'category_artwork.updated',
            targetType: 'category_artwork',
            targetId: (int) $categoryArtwork->id,
            reason: 'Updated category artwork via admin console.',
            before: $before,
            after: ['category' => $categoryArtwork->category, 'image_path' => $categoryArtwork->image_path],
            request: $request,
        );

        return back()->with('status', "Category artwork for {$categoryArtwork->category} updated.");
    }

    public function destroyCategory(Request $request, CategoryArtwork $categoryArtwork, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $categoryArtwork->id;
        $category = $categoryArtwork->category;
        $categoryArtwork->delete();

        $audit->log(
            actor: $request->user(),
            action: 'category_artwork.deleted',
            targetType: 'category_artwork',
            targetId: $id,
            reason: 'Deleted category artwork via admin console.',
            before: ['category' => $category],
            request: $request,
        );

        return back()->with('status', "Category artwork \"{$category}\" deleted.");
    }
}

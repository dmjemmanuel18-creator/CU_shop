<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StorefrontController extends Controller
{
    public function show(Request $request, Store $store)
    {
        abort_unless($store->is_active && $store->status === 'active', 404);

        $products = $store->products()
            ->where('is_active', true)
            ->orderByDesc('stock')
            ->latest()
            ->get();

        $rawOgImageUrl = $store->cover_image_url
            ?? $products->first()?->imageUrl()
            ?? $store->logo_url
            ?? asset('images/campus-store-logo.png');
        $ogImageUrl = Str::startsWith($rawOgImageUrl, '//')
            ? 'https:' . $rawOgImageUrl
            : (Str::startsWith($rawOgImageUrl, ['http://', 'https://'])
                ? $rawOgImageUrl
                : url('/' . ltrim($rawOgImageUrl, '/')));
        $socialMeta = [
            'title' => $store->name . ' — Campus Store',
            'description' => trim((string) $store->tagline) !== ''
                ? $store->tagline
                : (trim((string) $store->bio) !== ''
                    ? $store->bio
                    : 'Discover ' . $store->name . ' on Campus Store, the Campus Marketplace for Covenant University.'),
            'imageUrl' => $ogImageUrl,
            'url' => route('storefront.show', ['store' => $store->slug]),
        ];

        $data = [
            'store' => $store,
            'products' => $products,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return Inertia::render('Storefront/Show', [
            'socialMeta' => $socialMeta,
            'store' => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'tagline' => $store->tagline,
                'bio' => $store->bio,
                'category' => $store->category,
                'businessType' => $store->business_type,
                'subcategories' => $store->subcategories ?? [],
                'verified' => $store->isVerified(),
                'productsCount' => $products->count(),
                'whatsappNumber' => $store->whatsapp_number,
                'coverImageUrl' => $store->cover_image_url ?? $products->first()?->imageUrl(),
                'logoUrl' => $store->logo_url,
                'accentColor' => $store->accent_color,
                'bannerStyle' => $store->banner_style,
                'layoutStyle' => $store->layout_style,
                'announcementBanner' => $store->announcement_banner,
                'instagramHandle' => $store->instagram_handle,
                'telegramHandle' => $store->telegram_handle,
                'snapchatHandle' => $store->snapchat_handle,
                'campusZone' => $store->campus_zone,
                'pickupLocation' => $store->pickup_location,
                'deliveryZones' => $store->delivery_zones ?? [],
                'offersPickup' => $store->offers_pickup,
                'offersDelivery' => $store->offers_delivery,
                'prepOrDeliveryTime' => $store->prep_or_delivery_time,
                'operatingHours' => $store->operating_hours ?? [],
                'acceptsWhatsappOrders' => $store->accepts_whatsapp_orders,
                'returnPolicy' => $store->return_policy,
                'orderInstructions' => $store->order_instructions,
            ],
            'products' => $products->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'subcategory' => $product->subcategory,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'imageUrl' => $product->imageUrl(),
            ])->values(),
        ])->withViewData('socialMeta', $socialMeta);
    }

    public function placeOrder(Request $request, Store $store): JsonResponse
    {
        abort_unless($store->is_active && $store->status === 'active', 404);

        $validated = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'fulfillment_type' => ['required', Rule::in(['campus_pickup', 'dorm_delivery'])],
            'pickup_location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        $selected = collect($validated['quantities'])
            ->map(fn ($qty) => (int) $qty)
            ->filter(fn (int $qty) => $qty > 0);

        if ($selected->isEmpty()) {
            throw ValidationException::withMessages([
                'quantities' => 'Please select at least one product quantity to place an order.',
            ]);
        }

        $order = DB::transaction(function () use ($request, $store, $validated, $selected): Order {
            $products = Product::where('store_id', $store->id)
                ->where('is_active', true)
                ->whereIn('id', $selected->keys()->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $selected->count()) {
                throw ValidationException::withMessages([
                    'quantities' => 'One or more selected products are no longer available.',
                ]);
            }

            $subtotal = 0;
            $preparedItems = [];

            foreach ($selected as $productId => $qty) {
                /** @var Product $product */
                $product = $products[$productId];

                if ($product->stock < $qty) {
                    throw ValidationException::withMessages([
                        'quantities' => "Not enough stock for {$product->name} (only {$product->stock} left).",
                    ]);
                }

                $product->decrement('stock', $qty);

                $lineTotal = round((float) $product->price * $qty, 2);
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $product->price,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                ];
            }

            $order = Order::create([
                'store_id' => $store->id,
                'user_id' => $request->user()?->id,
                'order_number' => 'CU-' . strtoupper(Str::random(6)),
                'buyer_name' => $validated['buyer_name'],
                'buyer_phone' => $validated['buyer_phone'],
                'status' => 'pending',
                'fulfillment_type' => $validated['fulfillment_type'],
                'pickup_location' => $validated['pickup_location'] ?? null,
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($preparedItems as $item) {
                OrderItem::create(array_merge($item, ['order_id' => $order->id]));
            }

            return $order->load('items');
        });

        return response()->json([
            'order' => $order,
            'whatsapp_url' => $store->accepts_whatsapp_orders && $store->whatsapp_number
                ? $store->whatsappUrl($order->whatsappSummaryText())
                : null,
            'contact_url' => $store->primaryContactUrl($order->whatsappSummaryText()),
        ], 201);
    }

    public function confirmation(Store $store, string $orderNumber): JsonResponse
    {
        $order = Order::with('items')
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return response()->json([
            'store' => $store,
            'order' => $order,
            'whatsapp_url' => $store->accepts_whatsapp_orders && $store->whatsapp_number
                ? $store->whatsappUrl($order->whatsappSummaryText())
                : null,
            'contact_url' => $store->primaryContactUrl($order->whatsappSummaryText()),
        ]);
    }
}

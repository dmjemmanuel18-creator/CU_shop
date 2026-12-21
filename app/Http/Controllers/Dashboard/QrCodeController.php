<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\PlanBenefitService;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class QrCodeController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $canUseQrCodes = app(PlanBenefitService::class)->hasQrCodes($store);
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));

        $baseQuery = $store->products();
        $totalProducts = (clone $baseQuery)->count();
        $activeProducts = (clone $baseQuery)->where('is_active', true)->count();

        if (! $canUseQrCodes) {
            return Inertia::render('Dashboard/QrCodes', array_merge(
                SellerAdminContext::pageProps($request, $store),
                [
                    'canUseQrCodes' => false,
                    'products' => new LengthAwarePaginator([], 0, 12, 1, ['path' => $request->url()]),
                    'search' => $search,
                    'statusFilter' => $status,
                    'stats' => [
                        'total' => $totalProducts,
                        'active' => $activeProducts,
                    ],
                ],
            ));
        }

        $query = $store->products()->latest();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('subcategory', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $query
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'subcategory' => $product->subcategory,
                'imageUrl' => $product->imageUrl(),
                'active' => (bool) $product->is_active,
            ]);

        return Inertia::render('Dashboard/QrCodes', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'canUseQrCodes' => true,
                'products' => $products,
                'search' => $search,
                'statusFilter' => $status,
                'stats' => [
                    'total' => $totalProducts,
                    'active' => $activeProducts,
                ],
            ],
        ));
    }
}

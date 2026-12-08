<?php

namespace App\Http\Controllers;

use App\Models\Store;
use Illuminate\Http\JsonResponse;

class LandingController extends Controller
{
    public function index(): JsonResponse
    {
        $featuredStores = Store::query()
            ->active()
            ->with(['products' => fn ($query) => $query->where('is_active', true)->take(3)])
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
            ->latest()
            ->take(4)
            ->get();

        return response()->json([
            'app' => config('app.name'),
            'featured_stores' => $featuredStores,
        ]);
    }
}

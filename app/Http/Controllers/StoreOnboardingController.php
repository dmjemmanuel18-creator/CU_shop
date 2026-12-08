<?php

namespace App\Http\Controllers;

use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreOnboardingController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'slug' => Str::slug((string) $request->input('slug')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'min:3',
                'max:60',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(Store::RESERVED_SLUGS),
                Rule::unique('stores', 'slug'),
            ],
            'category' => ['required', 'string', Rule::in(Store::CATEGORIES)],
            'whatsapp_number' => ['required', 'string', 'max:30'],
            'bio' => ['nullable', 'string', 'max:500'],
        ], [
            'slug.not_in' => 'That store URL is reserved. Please choose another slug.',
            'slug.regex' => 'Store URLs may only contain lowercase letters, numbers, and hyphens.',
        ]);

        $store = $request->user()->stores()->create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'category' => $validated['category'],
            'whatsapp_number' => $validated['whatsapp_number'],
            'bio' => $validated['bio'] ?? null,
            'verification_status' => 'pending',
            'is_active' => true,
        ]);

        return response()->json([
            'store' => $store,
        ], 201);
    }
}

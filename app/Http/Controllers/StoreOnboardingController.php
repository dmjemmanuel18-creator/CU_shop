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
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'logo_url' => ['nullable', 'url', 'max:2048'],
        ], [
            'slug.not_in' => 'That store URL is reserved. Please choose another slug.',
            'slug.regex' => 'Store URLs may only contain lowercase letters, numbers, and hyphens.',
        ]);

        $storeData = [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'category' => $validated['category'],
            'whatsapp_number' => $validated['whatsapp_number'],
            'bio' => $validated['bio'] ?? null,
            'verification_status' => 'pending',
            'is_active' => true,
            'cover_image_path' => $validated['cover_image_url'] ?? null,
            'logo_path' => $validated['logo_url'] ?? null,
        ];

        if ($request->hasFile('cover_image')) {
            $storeData['cover_image_path'] = $request->file('cover_image')->store('stores/covers', 'public');
        }

        if ($request->hasFile('logo')) {
            $storeData['logo_path'] = $request->file('logo')->store('stores/logos', 'public');
        }

        $store = $request->user()->stores()->create($storeData);

        return response()->json([
            'store' => $store,
        ], 201);
    }

    public function updateImages(Request $request, Store $store): JsonResponse
    {
        abort_unless($store->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'logo_url' => ['nullable', 'url', 'max:2048'],
        ]);

        if ($request->hasFile('cover_image')) {
            $store->cover_image_path = $request->file('cover_image')->store('stores/covers', 'public');
        } elseif (isset($validated['cover_image_url'])) {
            $store->cover_image_path = $validated['cover_image_url'];
        }

        if ($request->hasFile('logo')) {
            $store->logo_path = $request->file('logo')->store('stores/logos', 'public');
        } elseif (isset($validated['logo_url'])) {
            $store->logo_path = $validated['logo_url'];
        }

        $store->save();

        return response()->json([
            'store' => $store->fresh(),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showRegister()
    {
        return Inertia::render('Auth/Register', [
            'storeCategories' => Store::CATEGORIES,
        ]);
    }

    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function register(Request $request): JsonResponse|RedirectResponse
    {
        // Keep the API's previous default for clients that have not yet sent a role.
        $request->merge([
            'role' => $request->input('role', 'vendor'),
        ]);

        $validated = $request->validate([
            'role' => ['required', Rule::in(['customer', 'vendor'])],
            'open_shop' => ['nullable', 'boolean'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'student_id' => ['nullable', 'string', 'max:50', 'unique:users,student_id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $openShop = $validated['role'] === 'vendor' && $request->boolean('open_shop');
        $shop = [];

        if ($openShop) {
            $request->merge([
                'shop_slug' => Str::slug((string) $request->input('shop_slug')),
            ]);

            $shop = $request->validate([
                'shop_name' => ['required', 'string', 'max:120'],
                'shop_slug' => [
                    'required',
                    'string',
                    'min:3',
                    'max:60',
                    'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                    Rule::notIn(Store::RESERVED_SLUGS),
                    Rule::unique('stores', 'slug'),
                ],
                'shop_category' => ['required', 'string', Rule::in(Store::CATEGORIES)],
                'shop_whatsapp_number' => ['required', 'string', 'max:30'],
                'shop_bio' => ['nullable', 'string', 'max:500'],
            ], [
                'shop_slug.not_in' => 'That shop URL is reserved. Please choose another slug.',
                'shop_slug.regex' => 'Shop URLs may only contain lowercase letters, numbers, and hyphens.',
            ]);
        }

        ['user' => $user, 'store' => $store] = DB::transaction(function () use ($validated, $shop, $openShop): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'student_id' => $validated['student_id'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'role' => $validated['role'],
                'password' => $validated['password'],
            ]);

            $store = $openShop
                ? $user->stores()->create([
                    'name' => $shop['shop_name'],
                    'slug' => $shop['shop_slug'],
                    'category' => $shop['shop_category'],
                    'whatsapp_number' => $shop['shop_whatsapp_number'],
                    'bio' => $shop['shop_bio'] ?? null,
                    'verification_status' => 'pending',
                    'is_active' => true,
                ])
                : null;

            return ['user' => $user, 'store' => $store];
        });

        Auth::login($user);
        $request->session()->regenerate();

        if (! $request->expectsJson()) {
            if ($store) {
                return redirect()->route('storefront.show', ['store' => $store->slug])
                    ->with('status', 'Your seller account and shop are ready.');
            }

            return redirect()->route('explore')->with('status', 'Your CU Shop account is ready. Start exploring campus shops.');
        }

        return response()->json([
            'user' => $user,
            'store' => $store,
        ], 201);
    }

    public function login(Request $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            if (! $request->expectsJson()) {
                return back()
                    ->withErrors(['email' => 'Those details did not match an account. Try again.'])
                    ->onlyInput('email');
            }

            return response()->json([
                'message' => 'The provided credentials do not match our records.',
            ], 422);
        }

        $request->session()->regenerate();

        if (! $request->expectsJson()) {
            return redirect()->intended(route('explore'));
        }

        return response()->json([
            'user' => $request->user(),
        ]);
    }

    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (! $request->expectsJson()) {
            return redirect()->route('home');
        }

        return response()->json([
            'message' => 'Logged out.',
        ]);
    }
}

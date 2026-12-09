<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showRegister()
    {
        return Inertia::render('Auth/Register');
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
        $user = DB::transaction(fn () => User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'student_id' => $validated['student_id'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'role' => $validated['role'],
                'password' => $validated['password'],
            ]));

        Auth::login($user);
        $request->session()->regenerate();

        if ($openShop) {
            $request->session()->put('shop_setup_available', true);
        } else {
            $request->session()->forget('shop_setup_available');
        }

        if (! $request->expectsJson()) {
            if ($openShop) {
                return redirect()->route('stores.create')
                    ->with('status', 'Your seller account is ready. Create your shop to finish setup.');
            }

            return redirect()->route('explore')->with('status', 'Your Campus Store account is ready. Start exploring campus shops.');
        }

        return response()->json([
            'user' => $user,
            'store' => null,
            'shop_setup_required' => $openShop,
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

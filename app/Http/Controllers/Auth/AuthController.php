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
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class AuthController extends Controller
{
    public function showRegister()
    {
        return Inertia::render('Auth/Register', [
            'campusZones' => Store::CAMPUS_ZONES,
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
            'billing_hostel' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [], [
            'student_id' => 'Matric/Reg No.',
        ]);

        if (filled($validated['billing_room'] ?? null) && blank($validated['billing_hostel'] ?? null)) {
            throw ValidationException::withMessages(['billing_hostel' => 'Choose your hostel or hall before adding a room.']);
        }

        $openShop = $validated['role'] === 'vendor' && $request->boolean('open_shop');
        $user = DB::transaction(fn () => User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'student_id' => $validated['student_id'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'billing_hostel' => $validated['billing_hostel'] ?? null,
                'billing_room' => filled($validated['billing_hostel'] ?? null) ? ($validated['billing_room'] ?? null) : null,
                'role' => $validated['role'],
                'seller_plan_selected' => $validated['role'] !== 'vendor',
                'password' => $validated['password'],
            ]));

        Auth::login($user);
        $request->session()->regenerate();

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($openShop) {
            $request->session()->put('shop_setup_available', true);
        } else {
            $request->session()->forget('shop_setup_available');
        }

        if (! $request->expectsJson()) {
            if ($openShop) {
                return redirect()->route('seller-plan.show', ['from' => 'signup'])
                    ->with('status', 'Your seller account is ready. Choose a shop plan to continue.');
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

        $throttleKey = 'login:' . strtolower($credentials['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $message = "Too many login attempts. Please wait {$seconds} seconds before trying again.";

            if (! $request->expectsJson()) {
                return back()
                    ->withErrors(['email' => $message])
                    ->onlyInput('email');
            }

            return response()->json(['message' => $message], 429);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            if (! $request->expectsJson()) {
                return back()
                    ->withErrors(['email' => 'Those details did not match an account. Try again.'])
                    ->onlyInput('email');
            }

            return response()->json([
                'message' => 'The provided credentials do not match our records.',
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        if ($request->user()?->is_suspended) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if (! $request->expectsJson()) {
                return back()
                    ->withErrors(['email' => 'Your account has been suspended. Please contact Campus Store support.'])
                    ->onlyInput('email');
            }

            return response()->json([
                'message' => 'Your account has been suspended.',
            ], 403);
        }

        $request->session()->regenerate();
        $request->session()->forget('admin_2fa_verified_user_id');

        if (! $request->expectsJson()) {
            if ($request->user()?->isAdmin()) {
                if ($request->user()->hasTwoFactorEnabled()) {
                    return redirect()->route('admin.2fa.show');
                }

                return redirect()->intended(route('admin.overview'));
            }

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

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\PaystackService;
use App\Services\PlanBenefitService;
use App\Services\ReferralService;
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
    public function showRegister(Request $request)
    {
        $this->rememberSafeRedirect($request);
        $paystack = app(PaystackService::class);
        $benefits = app(PlanBenefitService::class);

        return Inertia::render('Auth/Register', [
            'campusZones' => Store::CAMPUS_ZONES,
            'checkoutRedirect' => $this->isCheckoutIntended($request),
            'referralCode' => strtoupper(trim((string) $request->query('ref', ''))),
            'sellerPlans' => [
                'basic' => [
                    'price' => (int) config('paystack.basic_plan_price', 2500),
                    'commissionPercentage' => $paystack->commissionPercentageForTier('basic'),
                    'listingLimit' => $benefits->basicListingLimit(),
                    'benefits' => $benefits->summaryBulletsForTier('basic'),
                    'available' => $paystack->isConfigured() && filled(config('paystack.basic_plan_code')),
                ],
                'pro' => [
                    'price' => (int) config('paystack.pro_plan_price', 5000),
                    'commissionPercentage' => $paystack->commissionPercentageForTier('paid'),
                    'benefits' => $benefits->summaryBulletsForTier('paid'),
                    'available' => $paystack->isConfigured() && filled(config('paystack.pro_plan_code')),
                ],
                'noShop' => [
                    'commissionPercentage' => $paystack->directCommissionPercentageForTier('free'),
                    'listingLimit' => max(1, (int) config('paystack.direct_free_product_limit', 10)),
                ],
                'direct' => [
                    'free' => [
                        'price' => 0,
                        'commissionPercentage' => $paystack->directCommissionPercentageForTier('free'),
                        'listingLimit' => max(1, (int) config('paystack.direct_free_product_limit', 10)),
                        'benefits' => $benefits->summaryBulletsForDirectTier('free'),
                        'available' => true,
                    ],
                    'plus' => [
                        'price' => (int) config('paystack.direct_plus_plan_price', 3000),
                        'commissionPercentage' => $paystack->directCommissionPercentageForTier('plus'),
                        'benefits' => $benefits->summaryBulletsForDirectTier('plus'),
                        'available' => $paystack->isDirectPlusCheckoutAvailable(),
                    ],
                ],
            ],
        ]);
    }

    public function showLogin(Request $request)
    {
        $this->rememberSafeRedirect($request);

        return Inertia::render('Auth/Login', [
            'checkoutRedirect' => $this->isCheckoutIntended($request),
        ]);
    }

    public function checkEmail(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->query('email', '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'available' => false,
                'message' => 'Enter a valid email address.',
            ]);
        }

        $exists = User::whereRaw('LOWER(email) = ?', [$email])->exists();

        return response()->json([
            'available' => ! $exists,
            'message' => $exists
                ? 'This email address is already in use by another account. Please log in instead.'
                : null,
        ]);
    }

    public function register(Request $request): JsonResponse|RedirectResponse
    {
        // Keep the API's previous default for clients that omit role, while rejecting empty/invalid roles.
        $normalizedEmail = strtolower(trim((string) $request->input('email', '')));
        $request->merge([
            'email' => $normalizedEmail,
            'role' => $request->has('role') ? $request->input('role') : 'vendor',
        ]);

        $validated = $request->validate([
            'role' => ['required', Rule::in(['customer', 'vendor'])],
            'open_shop' => ['nullable', 'boolean'],
            'selected_plan' => ['nullable', Rule::in(['basic', 'pro', 'direct_free', 'direct_plus'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = strtolower(trim((string) $value));
                    if (User::whereRaw('LOWER(email) = ?', [$normalized])->exists()) {
                        $fail('This email address is already in use by another account. Please log in instead.');
                    }
                },
            ],
            'student_id' => ['nullable', 'string', 'max:50', 'unique:users,student_id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:80'],
            'snapchat_handle' => ['nullable', 'string', 'max:80'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'tiktok_handle' => ['nullable', 'string', 'max:80'],
            'billing_hostel' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
            'referral_code' => [
                'nullable',
                'string',
                'max:32',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $error = app(ReferralService::class)->validateCode(is_string($value) ? $value : null);
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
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
            'email' => $normalizedEmail,
            'student_id' => $validated['student_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
            'telegram_handle' => filled($validated['telegram_handle'] ?? null) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null,
            'snapchat_handle' => filled($validated['snapchat_handle'] ?? null) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null,
            'instagram_handle' => filled($validated['instagram_handle'] ?? null) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null,
            'tiktok_handle' => filled($validated['tiktok_handle'] ?? null) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null,
            'billing_hostel' => $validated['billing_hostel'] ?? null,
                'billing_room' => filled($validated['billing_hostel'] ?? null) ? ($validated['billing_room'] ?? null) : null,
                'role' => $validated['role'],
                'seller_tier' => 'none',
                'seller_plan_selected' => $validated['role'] !== 'vendor',
                'password' => $validated['password'],
            ]));

        if (filled($validated['referral_code'] ?? null)) {
            app(ReferralService::class)->attributeSignup($user, (string) $validated['referral_code']);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
        }

        $request->session()->put('pending_activation_email', $user->email);
        $request->session()->put('pending_activation_user_id', (int) $user->id);

        if ($openShop) {
            $request->session()->put('shop_setup_available', true);
            $request->session()->put('post_activation_open_shop', true);
            $request->session()->forget(['post_activation_sell_standalone', 'post_activation_direct_plan']);
            if (in_array($validated['selected_plan'] ?? null, ['basic', 'pro'], true)) {
                $request->session()->put('post_activation_plan', $validated['selected_plan']);
            } else {
                $request->session()->forget('post_activation_plan');
            }
        } else {
            $request->session()->forget(['shop_setup_available', 'post_activation_open_shop', 'post_activation_plan']);
            if ($user->role === 'vendor' && ($validated['open_shop'] ?? null) === false) {
                $request->session()->put('post_activation_sell_standalone', true);
                $directSelection = in_array($validated['selected_plan'] ?? null, ['direct_free', 'direct_plus'], true)
                    ? $validated['selected_plan']
                    : 'direct_free';
                $request->session()->put('post_activation_direct_plan', $directSelection);
            } else {
                $request->session()->forget(['post_activation_sell_standalone', 'post_activation_direct_plan']);
            }
        }

        if (! $request->expectsJson()) {
            return redirect()->route('verification.notice')
                ->with('status', "Account created! Click the activation link sent to {$user->email} to activate your account.");
        }

        return response()->json([
            'user' => $user,
            'store' => null,
            'shop_setup_required' => $openShop,
            'activation_required' => true,
        ], 201);
    }

    public function login(Request $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $normalizedEmail = strtolower(trim($credentials['email']));
        $throttleKey = 'login:' . $normalizedEmail . '|' . $request->ip();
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

        $matchedEmail = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->value('email') ?? $normalizedEmail;

        if (! Auth::attempt(['email' => $matchedEmail, 'password' => $credentials['password']], $request->boolean('remember'))) {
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
                    ->withErrors(['email' => 'Your account has been deactivated. All platform access is disabled.'])
                    ->onlyInput('email');
            }

            return response()->json([
                'message' => 'Your account has been deactivated.',
            ], 403);
        }

        if ($request->user()?->role === 'admin' && $request->user()->email_verified_at === null) {
            $request->user()->forceFill(['email_verified_at' => now()])->save();
        }

        if (! $request->user()?->hasVerifiedEmail()) {
            $pendingUser = $request->user();
            Auth::logout();
            $request->session()->put('pending_activation_email', $pendingUser->email);
            $request->session()->put('pending_activation_user_id', (int) $pendingUser->id);

            if (! $request->expectsJson()) {
                return redirect()->route('verification.notice')
                    ->with('status', 'Please activate your account using the link sent to your email before logging in.');
            }

            return response()->json([
                'message' => 'Please activate your account using the verification link sent to your email.',
                'activation_required' => true,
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

    private function rememberSafeRedirect(Request $request): void
    {
        $redirect = trim((string) $request->query('redirect', ''));
        if ($redirect !== '' && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
            $request->session()->put('url.intended', url($redirect));
        }
    }

    private function isCheckoutIntended(Request $request): bool
    {
        $intended = (string) $request->session()->get('url.intended', '');
        if ($intended === '') {
            return false;
        }

        $path = parse_url($intended, PHP_URL_PATH) ?: '';

        return str_ends_with($path, '/checkout') || $path === '/cart';
    }
}

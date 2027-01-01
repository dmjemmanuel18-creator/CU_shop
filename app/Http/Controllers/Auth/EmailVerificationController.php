<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->is_suspended) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login.show')
                ->withErrors(['email' => 'Your account has been deactivated. All platform access is disabled.']);
        }

        if ($request->user()?->hasVerifiedEmail()) {
            return redirect()->intended(route('explore'));
        }

        return Inertia::render('Auth/VerifyEmail', [
            'email' => $request->user()?->email ?? $request->session()->get('pending_activation_email'),
            'canSignOut' => (bool) $request->user(),
        ]);
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $hash)) {
            abort(403, 'Invalid activation link.');
        }

        if ($user->is_suspended) {
            Auth::logout();
            $request->session()->forget(['pending_activation_email', 'pending_activation_user_id']);

            return redirect()->route('login.show')
                ->withErrors(['email' => 'Your account has been deactivated. All platform access is disabled.']);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
            app(ReferralService::class)->qualifyAndRewardForUser($user, 'Verified Campus Store account');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['pending_activation_email', 'pending_activation_user_id', 'admin_2fa_verified_user_id']);

        if ($this->isCheckoutIntended($request)) {
            $request->session()->forget(['post_activation_open_shop', 'post_activation_sell_standalone']);

            return redirect()->intended(route('explore'))
                ->with('status', 'Your account is now activated. You can continue your purchase.');
        }

        if ($request->session()->pull('post_activation_open_shop') === true
            || ($user->role === 'vendor' && ! $user->hasActiveShopPlan() && $request->session()->get('shop_setup_available') === true)) {
            $request->session()->forget('post_activation_sell_standalone');
            $selectedPlan = $request->session()->get('post_activation_plan');

            return redirect()->route('seller-plan.show', array_filter([
                'from' => 'signup',
                'selected' => in_array($selectedPlan, ['basic', 'pro'], true) ? $selectedPlan : null,
            ]))->with('status', 'Your seller account is activated. Complete your Basic or Pro subscription to open your shop.');
        }

        if ($request->session()->pull('post_activation_sell_standalone') === true && $user->role === 'vendor') {
            $directPlan = (string) $request->session()->pull('post_activation_direct_plan', 'direct_free');
            if ($directPlan === 'direct_plus' && ! $user->hasActiveDirectPlusPlan()) {
                return redirect()->route('seller-plan.show', [
                    'mode' => 'direct',
                    'from' => 'signup',
                    'selected' => 'plus',
                ])->with('status', 'Your seller account is activated. Complete your Direct Plus subscription to unlock unlimited listings, lower commission, and verification.');
            }

            $limit = max(1, (int) config('paystack.direct_free_product_limit', 10));

            return redirect()->route('sell.index')
                ->with('status', "Your seller account is activated. List up to {$limit} items on Direct Free, upgrade to Direct Plus, or open a shop anytime.");
        }

        if ($user->isAdmin()) {
            return $user->hasTwoFactorEnabled()
                ? redirect()->route('admin.2fa.show')
                : redirect()->intended(route('admin.overview'));
        }

        return redirect()->intended(route('explore'))
            ->with('status', 'Your email address has been verified and your account is now active.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $targetUser = $request->user();

        if (! $targetUser) {
            $pendingId = $request->session()->get('pending_activation_user_id');
            if ($pendingId) {
                $targetUser = User::find($pendingId);
            }
        }

        if (! $targetUser) {
            $emailInput = strtolower(trim((string) $request->input('email', '')));
            if ($emailInput !== '') {
                $request->validate(['email' => ['required', 'email']]);
                $targetUser = User::whereRaw('LOWER(email) = ?', [$emailInput])->first();
                if ($targetUser && ! $targetUser->hasVerifiedEmail() && ! $targetUser->is_suspended) {
                    $request->session()->put('pending_activation_email', $targetUser->email);
                    $request->session()->put('pending_activation_user_id', (int) $targetUser->id);
                }
            }
        }

        if ($request->user() && $targetUser && $targetUser->is_suspended) {
            return back()->withErrors([
                'email' => 'This account has been deactivated. All platform access is disabled.',
            ]);
        }

        if ($request->user() && $targetUser?->hasVerifiedEmail()) {
            return redirect()->route('login.show')
                ->with('status', 'This account is already activated. You can log in now.');
        }

        if ($targetUser && ! $targetUser->is_suspended && ! $targetUser->hasVerifiedEmail()) {
            try {
                $targetUser->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('status', 'If that account is pending activation, a fresh activation link has been sent to its email address.');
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

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\TotpService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminSecurityController extends Controller
{
    public function showSecurity(Request $request, TotpService $totp): Response
    {
        $user = $request->user();
        $pendingSecret = $request->session()->get('admin_2fa_pending_secret');

        return Inertia::render('Admin/Security', [
            'badges' => AdminContext::badges(),
            'twoFactorEnabled' => $user->hasTwoFactorEnabled(),
            'confirmedAt' => $user->two_factor_confirmed_at?->toIso8601String(),
            'pendingSecret' => is_string($pendingSecret) ? $pendingSecret : null,
            'pendingUri' => is_string($pendingSecret) ? $totp->provisioningUri($user->email, $pendingSecret) : null,
            'recoveryCodes' => $request->session()->pull('admin_2fa_fresh_recovery_codes', []),
            'remainingRecoveryCodes' => is_array($user->two_factor_recovery_codes) ? count($user->two_factor_recovery_codes) : 0,
        ]);
    }

    public function startTwoFactor(Request $request, TotpService $totp): RedirectResponse
    {
        $request->session()->put('admin_2fa_pending_secret', $totp->generateSecret());

        return back()->with('status', 'Scan or enter the secret key in your authenticator app, then confirm with a 6-digit code.');
    }

    public function confirmTwoFactor(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $pendingSecret = $request->session()->get('admin_2fa_pending_secret');
        if (! is_string($pendingSecret) || $pendingSecret === '') {
            throw ValidationException::withMessages(['code' => 'Start 2FA setup first before confirming a code.']);
        }

        if (! $totp->verify($pendingSecret, $validated['code'])) {
            throw ValidationException::withMessages(['code' => 'That 6-digit authenticator code did not match.']);
        }

        $recoveryCodes = $totp->generateRecoveryCodes(8);
        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => $pendingSecret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget('admin_2fa_pending_secret');
        $request->session()->put('admin_2fa_verified_user_id', $user->id);
        $request->session()->flash('admin_2fa_fresh_recovery_codes', $recoveryCodes);

        $audit->log(
            actor: $user,
            action: 'admin.2fa_enabled',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: 'Administrator enabled opt-in TOTP two-factor authentication.',
            before: ['two_factor_enabled' => false],
            after: ['two_factor_enabled' => true],
            request: $request,
        );

        return redirect()->route('admin.security')
            ->with('status', 'Two-factor authentication is now enabled. Save your recovery codes somewhere safe.');
    }

    public function regenerateRecoveryCodes(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['code' => 'Enable two-factor authentication first.']);
        }

        if (! Hash::check($validated['password'], (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'Your current password is incorrect.']);
        }

        $recoveryCodes = $totp->generateRecoveryCodes(8);
        $user->forceFill(['two_factor_recovery_codes' => $recoveryCodes])->save();
        $request->session()->flash('admin_2fa_fresh_recovery_codes', $recoveryCodes);

        $audit->log(
            actor: $user,
            action: 'admin.2fa_recovery_regenerated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: 'Administrator regenerated 2FA recovery codes.',
            request: $request,
        );

        return redirect()->route('admin.security')
            ->with('status', 'New recovery codes generated. Previous unused codes are no longer valid.');
    }

    public function disableTwoFactor(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['password'], (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'Your current password is incorrect.']);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        $request->session()->forget(['admin_2fa_pending_secret', 'admin_2fa_verified_user_id']);

        $audit->log(
            actor: $user,
            action: 'admin.2fa_disabled',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: ['two_factor_enabled' => true],
            after: ['two_factor_enabled' => false],
            request: $request,
        );

        return redirect()->route('admin.security')
            ->with('status', 'Two-factor authentication has been turned off for your account.');
    }

    public function showChallenge(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasTwoFactorEnabled() || (int) $request->session()->get('admin_2fa_verified_user_id') === (int) $user->id) {
            return redirect()->route('admin.overview');
        }

        return Inertia::render('Admin/TwoFactorChallenge', [
            'email' => $user->email,
        ]);
    }

    public function verifyChallenge(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $user = $request->user();
        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.overview');
        }

        $throttleKey = 'admin-2fa:' . $user->id . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'code' => "Too many 2FA attempts. Please wait {$seconds} seconds before trying again.",
            ]);
        }

        $input = strtoupper(trim($validated['code']));
        $secret = (string) $user->two_factor_secret;
        $validTotp = $totp->verify($secret, $input);

        if ($validTotp) {
            $normalizedCode = preg_replace('/\s+/', '', $input) ?? '';
            $replayKey = 'admin-2fa-used:' . $user->id . ':' . hash('sha256', $normalizedCode);
            if (! Cache::add($replayKey, 1, now()->addSeconds(120))) {
                RateLimiter::hit($throttleKey, 60);
                throw ValidationException::withMessages(['code' => 'That 6-digit code was already used. Wait for the next code.']);
            }

            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            $request->session()->put('admin_2fa_verified_user_id', $user->id);

            return redirect()->intended(route('admin.overview'));
        }

        $recoveryCodes = is_array($user->two_factor_recovery_codes) ? $user->two_factor_recovery_codes : [];
        $matchedIndex = null;
        foreach ($recoveryCodes as $index => $candidate) {
            if (is_string($candidate) && hash_equals(strtoupper($candidate), $input)) {
                $matchedIndex = $index;
                break;
            }
        }

        if ($matchedIndex !== null) {
            unset($recoveryCodes[$matchedIndex]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($recoveryCodes)])->save();
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            $request->session()->put('admin_2fa_verified_user_id', $user->id);

            $audit->log(
                actor: $user,
                action: 'admin.2fa_recovery_used',
                targetType: 'user',
                targetId: (int) $user->id,
                reason: 'Platform admin signed in using a single-use recovery code.',
                request: $request,
            );

            return redirect()->intended(route('admin.overview'))
                ->with('status', 'Signed in with a recovery code. ' . count($recoveryCodes) . ' recovery code(s) remaining.');
        }

        RateLimiter::hit($throttleKey, 60);
        $audit->log(
            actor: $user,
            action: 'admin.2fa_failed',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: 'Failed admin 2FA verification attempt.',
            request: $request,
        );

        throw ValidationException::withMessages(['code' => 'That 6-digit code or recovery code is invalid.']);
    }
}

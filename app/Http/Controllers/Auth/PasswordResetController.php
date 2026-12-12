<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    public function showForgot(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $normalized = strtolower(trim((string) $request->input('email')));
        if (User::whereRaw('LOWER(email) = ?', [$normalized])->where('is_suspended', true)->exists()) {
            return back()->withErrors(['email' => 'This account has been deactivated. Password reset is disabled.'])->onlyInput('email');
        }

        $status = Password::broker()->sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            return back()->with('status', __($status));
        }

        // Return neutral status to avoid enumerating campus emails unless rate-limited.
        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['email' => __($status)]);
        }

        return back()->with('status', 'If that email matches a Campus Store account, a password reset link has been sent.');
    }

    public function showReset(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $normalized = strtolower(trim((string) $request->input('email')));
        if (User::whereRaw('LOWER(email) = ?', [$normalized])->where('is_suspended', true)->exists()) {
            return back()->withErrors(['email' => 'This account has been deactivated. Password reset is disabled.'])->onlyInput('email');
        }

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));
                $user->save();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login.show')
                ->with('status', 'Your password has been reset. You can now log in.');
        }

        return back()->withErrors([
            'email' => __($status),
        ]);
    }
}

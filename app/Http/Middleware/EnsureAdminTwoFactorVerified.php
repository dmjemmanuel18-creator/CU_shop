<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminTwoFactorVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin() || ! $user->hasTwoFactorEnabled()) {
            return $next($request);
        }

        if ((int) $request->session()->get('admin_2fa_verified_user_id') === (int) $user->id) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Two-factor authentication is required.'], 403);
        }

        return redirect()->route('admin.2fa.show');
    }
}

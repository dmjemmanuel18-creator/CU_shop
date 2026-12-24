<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveShopPlan
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        if ($user->isAdmin()) {
            if (
                $user->hasTwoFactorEnabled()
                && (int) $request->session()->get('admin_2fa_verified_user_id') !== (int) $user->id
            ) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Two-factor authentication is required.'], 403);
                }

                return redirect()->route('admin.2fa.show');
            }

            return $next($request);
        }

        if ($user->role !== 'vendor' && $user->role !== 'customer') {
            abort(403);
        }

        if ($user->role === 'vendor' && $user->hasActiveManagedShopAccess()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'An active Basic or Pro seller plan is required for shop access.',
            ], 403);
        }

        $existingStore = $user->accessibleStores()->latest()->first();
        if ($existingStore) {
            return redirect()->route('seller-plan.show', [
                'from' => 'seller-admin',
                'store' => $existingStore->slug,
            ])->with('status', 'An active Basic or Pro subscription is required to manage your shop.');
        }

        if ($request->routeIs('seller-admin.*') && $request->session()->get('shop_setup_available') !== true) {
            return redirect()->route('selling-options.show');
        }

        return redirect()->route('seller-plan.show', ['from' => 'signup'])
            ->with('status', 'Choose and pay for a Basic or Pro plan to unlock shop access.');
    }
}

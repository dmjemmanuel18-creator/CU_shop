<?php

use App\Http\Middleware\EnsureActiveShopPlan;
use App\Http\Middleware\EnsureAdminTwoFactorVerified;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsureNotSuspended::class,
        ]);
        $middleware->alias([
            'platform.admin' => EnsurePlatformAdmin::class,
            'admin.2fa' => EnsureAdminTwoFactorVerified::class,
            'shop.plan' => EnsureActiveShopPlan::class,
        ]);
        $middleware->validateCsrfTokens(except: ['payments/paystack/webhook']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();

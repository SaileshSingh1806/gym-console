<?php

use App\Http\Middleware\FeatureGateMiddleware;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\TenantMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->dontFlash(['current_password','password','password_confirmation','webhook_password']);
        $middleware->web(append: [
            TenantMiddleware::class,
        ]);

        $middleware->alias([
            'tenant' => TenantMiddleware::class,
            'subscription.active' => RequireActiveSubscription::class,
            'feature' => FeatureGateMiddleware::class,
            'role' => RoleMiddleware::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

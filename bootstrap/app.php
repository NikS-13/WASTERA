<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\BindTabAuthenticationContext;
use App\Http\Middleware\RequireTabAuthentication;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\RequirePermission;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1,::1'));
        $middleware->preventRequestForgery(except: ['webhooks/xendit/*']);
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->is('internal/admin', 'internal/admin/*')
            ? route('admin.login')
            : route('guest.login'));
        $middleware->alias([
            'role' => RequireRole::class,
            'permission' => RequirePermission::class,
            'account.active' => EnsureAccountIsActive::class,
            'tab.auth' => BindTabAuthenticationContext::class,
            'tab.authenticated' => RequireTabAuthentication::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['xendit_account_number']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

<?php

use App\Http\Middleware\EnsureAppHost;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTenant;
use App\Http\Middleware\EnsureTwoFactor;
use App\Http\Middleware\GuardSupportSession;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Resolve the school before sessions and route-model binding, so the
        // user provider and every bound model are already school-scoped.
        $middleware->web(prepend: [ResolveTenant::class], append: [SecurityHeaders::class, EnsureTwoFactor::class, GuardSupportSession::class]);

        // Provider webhooks are verified by signature, not CSRF tokens.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        $middleware->alias([
            'tenant' => EnsureTenant::class,
            'platform' => EnsurePlatformAdmin::class,
            'apphost' => EnsureAppHost::class,
            'module' => EnsureModuleEnabled::class,
        ]);

        // Host checks run before authentication, so a wrong host is a 404
        // rather than a redirect to a login page.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureTenant::class,
        );
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureAppHost::class,
        );

        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never put API secrets back into the session on a validation error.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'access_token', 'app_secret']);
    })->create();

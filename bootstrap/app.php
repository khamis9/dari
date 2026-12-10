<?php

use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        // Deactivated accounts are logged out; a temporary password must be replaced before anything else.
        $middleware->web(append: [SetLocale::class, EnsureAccountIsUsable::class]);

        // A password change (by the user, or by the admin for an owner) ends that user's other sessions
        // and "remember me" logins.
        $middleware->authenticateSessions();

        // Behind Cloudflare or a hosting proxy: trusted for the visitor's IP and HTTPS (config app.trusted_proxies).
        $middleware->replace(BaseTrustProxies::class, TrustProxies::class);

        // The language choice is not secret: kept readable so error pages, which run without the
        // cookie middleware, can show in the visitor's language.
        $middleware->encryptCookies(except: ['locale']);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // Logged-in users who open a guest page (e.g. /login) go to their own home.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->homePath());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

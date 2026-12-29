<?php

use App\Http\Middleware\EnsureKnownHost;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\GuardSession;
use App\Http\Middleware\RefuseBruteForce;
use App\Http\Middleware\RequireSecondFactor;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleSensitiveRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // OAuth 2.0 / OpenID Connect endpoints: loaded without the "web" group,
            // each route opts in to the middleware it needs (see routes/oauth.php).
            Route::group([], base_path('routes/oauth.php'));

            // What answers without a session: the picture of the sign-in page, security.txt.
            Route::group([], base_path('routes/public.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        // Every response, the stateless ones included: only at the names of this installation (after
        // the proxies are trusted, so the forwarded host is the one compared), and with the headers
        // that tell the browser what a page may do.
        $middleware->append([SecurityHeaders::class, EnsureKnownHost::class]);

        // A session ends when the password changes, wherever it is open.
        $middleware->authenticateSessions();

        // A session must still be allowed (not suspended, not signed out everywhere, not too old); every
        // sign-in step refuses blocked addresses and locked accounts (brute force); a person who must
        // add a second factor reaches only Settings → Security until they do.
        $middleware->web(append: [GuardSession::class, ThrottleSensitiveRoutes::class, RefuseBruteForce::class, RequireSecondFactor::class]);

        // RP-initiated logout may be POSTed by another origin (OpenID Connect RP-Initiated Logout 1.0).
        $middleware->validateCsrfTokens(except: [
            'oauth/logout',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('oauth/token') || $request->is('oauth/userinfo') || $request->expectsJson(),
        );
    })->create();

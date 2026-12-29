<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The forms that send an email or create an account, a few times a minute per address: asking for
 * a password link, registering, asking for the verification email again. Fortify limits the
 * sign-in itself; these would otherwise let anybody fill a mailbox, or try addresses, at will.
 */
class ThrottleSensitiveRoutes
{
    private const array ROUTES = ['password.email', 'password.update', 'register.store', 'verification.send'];

    private const int PER_MINUTE = 6;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || ! $request->routeIs(...self::ROUTES)) {
            return $next($request);
        }

        $key = 'sensitive:'.$request->route()?->getName().':'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $seconds = RateLimiter::availableIn($key);
            $message = __('Too many requests. Try again in :seconds seconds.', ['seconds' => $seconds]);

            return $request->expectsJson()
                ? response()->json(['message' => $message], 429, ['Retry-After' => (string) $seconds])
                : back()->withInput($request->only('email', 'name'))->withErrors(['email' => $message]);
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}

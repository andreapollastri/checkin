<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Security\BruteForce;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The sign-in steps refuse a blocked address, and an account locked after too many failed
 * attempts (App\Security\BruteForce) — even with the right password: that is the point.
 * Resetting the password stays open to a locked account: it is the way back in.
 */
class RefuseBruteForce
{
    /** The steps that check a password, a code or a passkey. */
    private const array ROUTES = [
        'login.store', 'two-factor.login.store', 'email-code.store', 'email-code.resend',
        'two-factor.passkey', 'passkey.login', 'password.email', 'password.update',
    ];

    public function __construct(private readonly BruteForce $guard) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->routeIs(...self::ROUTES)) {
            return $next($request);
        }

        if (($until = $this->guard->addressBlockedUntil($request->ip())) !== null) {
            return $this->refuse($request, __('Too many failed sign-ins from your network. Try again :when.', ['when' => $until->diffForHumans()]));
        }

        if ($request->routeIs('password.email', 'password.update')) {
            return $next($request);
        }

        $email = $request->routeIs('login.store')
            ? $request->input('email')
            : User::query()->whereKey($request->session()->get('login.id'))->first()?->email;

        if (($until = $this->guard->accountLockedUntil(is_string($email) ? $email : null)) !== null) {
            return $this->refuse($request, __('This account is locked after too many failed sign-ins. Try again :when, or reset your password.', ['when' => $until->diffForHumans()]));
        }

        return $next($request);
    }

    private function refuse(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['email' => [$message]]], 429);
        }

        $field = $request->routeIs('login.store', 'password.email', 'password.update') ? 'email' : 'code';

        return back()->withInput($request->only('email'))->withErrors([$field => $message]);
    }
}

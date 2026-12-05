<?php

namespace App\Auth;

use Illuminate\Http\Request;

/**
 * How the person proved who they are in this session, for the `amr` and `auth_time` claims of the
 * ID tokens (RFC 8176): applications can tell a password alone from a second factor, and ask
 * again when the sign-in is too old.
 *
 *  - pwd: the password
 *  - otp: a one-time code (authenticator app, recovery code, code by email)
 *  - hwk: a passkey or a security key
 *  - fed: Google, GitHub or Microsoft
 *  - mfa: more than one factor (a passkey with user verification counts as two)
 */
final class AuthenticationMethods
{
    public const string SESSION = 'auth.amr';

    public const string TIME = 'auth.time';

    /**
     * Remembers the methods of the sign-in that just happened.
     */
    public static function remember(Request $request, string $method): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $first = match ($method) {
            'passkey' => ['hwk', 'mfa'],
            'password' => ['pwd'],
            default => ['fed'],
        };

        $second = match (true) {
            $request->routeIs('two-factor.login.store', 'email-code.store') => ['otp'],
            $request->routeIs('two-factor.passkey') => ['hwk'],
            default => [],
        };

        $methods = array_values(array_unique([...$first, ...$second]));

        if ($second !== [] && ! in_array('mfa', $methods, true)) {
            $methods[] = 'mfa';
        }

        $request->session()->put([self::SESSION => $methods, self::TIME => now()->getTimestamp()]);
    }

    /**
     * @return list<string>|null
     */
    public static function of(?Request $request): ?array
    {
        $methods = $request !== null && $request->hasSession() ? $request->session()->get(self::SESSION) : null;

        return is_array($methods) ? array_values(array_filter($methods, 'is_string')) : null;
    }

    public static function time(?Request $request): ?int
    {
        $time = $request !== null && $request->hasSession() ? $request->session()->get(self::TIME) : null;

        return is_int($time) ? $time : null;
    }
}

<?php

namespace App\Http\Middleware;

use App\Auth\AuthenticationMethods;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a session must still be, on every request of the browser:
 *
 *  - of an account that is not suspended: a suspension closes the door at once, not when the
 *    session happens to expire;
 *  - opened after the last "sign out everywhere" of the account (App\Security\AccountSessions);
 *  - younger than CHECKIN_SESSION_MAX_HOURS, however busy it has been.
 *
 * It also sets how long "remember me" lasts (CHECKIN_REMEMBER_DAYS): Laravel's own 400 days are
 * a long time for the key to every application.
 */
class GuardSession
{
    public function handle(Request $request, Closure $next): Response
    {
        // The "web" guard is the session guard (config/auth.php).
        $guard = Auth::guard('web');
        $guard->setRememberDuration(max(1, (int) config('checkin.security.remember_days', 30)) * 1440);

        $user = $guard->user();

        if (! $user instanceof User || ($reason = $this->refusal($request, $user)) === null) {
            return $next($request);
        }

        // The page that tells the person why they cannot use an application needs to know who they are.
        if (in_array($reason, ['suspended', 'domain'], true) && $request->routeIs('passport.authorizations.authorize')) {
            return $next($request);
        }

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = match ($reason) {
            'suspended', 'domain' => User::barredMessage($reason),
            'expired' => __('Your session has lasted long enough: sign in again.'),
            default => __('You were signed out everywhere. Sign in again.'),
        };

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(401, $message);
        }

        return redirect()->guest(route('login'))->withErrors(['email' => $message]);
    }

    private function refusal(Request $request, User $user): ?string
    {
        if (($barred = $user->barredFor()) !== null) {
            return $barred;
        }

        $started = AuthenticationMethods::time($request);

        if ($user->sessions_invalidated_at !== null && ($started === null || $started < $user->sessions_invalidated_at->getTimestamp())) {
            return 'revoked';
        }

        $hours = (int) config('checkin.security.session_max_hours', 12);

        if ($hours > 0 && $started !== null && $started < now()->subHours($hours)->getTimestamp()) {
            return 'expired';
        }

        return null;
    }
}

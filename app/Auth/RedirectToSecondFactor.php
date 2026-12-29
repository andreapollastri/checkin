<?php

namespace App\Auth;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

/**
 * After the password, the second step for every account that has one: an authenticator app, a
 * passkey or security key, or codes by email. Bound in place of Fortify's own step, which knows
 * only the authenticator app.
 *
 * It is also where an account that may not sign in is turned away — suspended, or with an address
 * outside the e-mail domains the installation admits: the password was just checked — once, so
 * the time the answer takes says nothing —, nobody is signed in yet, and only somebody who knows
 * the password learns why. To anybody else the answer is the one of an account that does not
 * exist.
 */
class RedirectToSecondFactor extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        if ($user instanceof User && ($reason = $user->barredFor()) !== null) {
            AccessLog::record(AccessEvent::Failed, $user, context: ['reason' => $reason]);

            throw ValidationException::withMessages([
                Fortify::username() => User::barredMessage($reason),
            ]);
        }

        if ($user instanceof User && ($response = SecondFactor::handOver($request, $user, $request->boolean('remember'))) !== null) {
            return $response;
        }

        return $next($request);
    }
}

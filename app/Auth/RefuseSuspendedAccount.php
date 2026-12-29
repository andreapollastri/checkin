<?php

namespace App\Auth;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * A step of the sign-in, before the second factor: a suspended account does not get in, even with
 * the right password. It is told so only when the password is right — to anybody else the answer
 * is the same as for an account that does not exist.
 */
class RefuseSuspendedAccount
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = User::query()->where(Fortify::username(), $request->input(Fortify::username()))->first();

        if ($user !== null && $user->isSuspended() && Hash::check((string) $request->input('password'), $user->password)) {
            AccessLog::record(AccessEvent::Failed, $user, context: ['reason' => 'suspended']);

            throw ValidationException::withMessages([
                Fortify::username() => __('Your account is suspended. Contact an administrator.'),
            ]);
        }

        return $next($request);
    }
}

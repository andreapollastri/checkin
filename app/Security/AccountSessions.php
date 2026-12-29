<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Signing an account out everywhere: every browser, every "remember me" cookie, and the access
 * and refresh tokens of every application.
 *
 * It is what follows a suspension, a password somebody else chose, a sign-in reported as "not me"
 * and a deleted account. Sessions kept in the database are deleted at once; with any other driver
 * they are closed on their next request, because they are older than `sessions_invalidated_at`.
 */
final class AccountSessions
{
    /**
     * @param  bool  $tokens  also the tokens the applications hold: they will have to sign the person in again
     */
    public function revoke(User $user, bool $tokens = true): void
    {
        if ($tokens) {
            $this->revokeTokens($user);
        }

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        // The remember-me cookies die with the token they carry; open sessions with the timestamp.
        $user->forceFill([
            'remember_token' => Str::random(60),
            'sessions_invalidated_at' => now(),
        ])->saveQuietly();
    }

    /**
     * Access and refresh tokens, of every application.
     */
    public function revokeTokens(User $user): void
    {
        $tokens = $user->tokens()->pluck('id');

        if ($tokens->isEmpty()) {
            return;
        }

        $user->tokens()->update(['revoked' => true]);
        DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokens)->update(['revoked' => true]);
    }
}

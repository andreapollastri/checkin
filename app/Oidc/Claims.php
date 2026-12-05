<?php

namespace App\Oidc;

use App\Models\Client;
use App\Models\User;

/**
 * The standard OpenID Connect claims published about a person, per scope.
 */
class Claims
{
    /**
     * @return array<string, list<string>>
     */
    public static function byScope(): array
    {
        return [
            'openid' => ['sub'],
            'profile' => ['name', 'preferred_username', 'updated_at'],
            'email' => ['email', 'email_verified'],
            'roles' => ['roles'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        return array_values(array_unique(array_merge(['iss', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'amr', 'acr'], ...array_values(self::byScope()))));
    }

    /**
     * The claims about the person for these scopes. With the application, `roles` says what the
     * person is there (Administration → Applications → Roles); the authentication methods of the
     * sign-in (`amr`) belong to the ID token alone.
     *
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    public static function for(User $user, array $scopes, ?Client $client = null): array
    {
        $claims = ['sub' => $user->uuid];

        if (in_array('profile', $scopes, true)) {
            $claims += [
                'name' => $user->name,
                'preferred_username' => $user->username ?: $user->emailLocalPart(),
                'updated_at' => $user->updated_at?->getTimestamp(),
            ];
        }

        if (in_array('roles', $scopes, true) && $client !== null) {
            $claims['roles'] = $user->rolesFor($client);
        }

        if (in_array('email', $scopes, true)) {
            $claims += [
                'email' => $user->email,
                'email_verified' => $user->hasVerifiedEmail(),
            ];
        }

        return array_filter($claims, fn (mixed $value): bool => $value !== null);
    }
}

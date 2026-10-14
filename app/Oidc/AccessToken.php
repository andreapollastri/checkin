<?php

namespace App\Oidc;

use Laravel\Passport\Bridge\AccessToken as BaseAccessToken;

/**
 * Passport's access token entity, serialised once: the JWT embeds the
 * issue time with microseconds, so the ID token's "at_hash" must be computed
 * on exactly the string sent to the application.
 */
class AccessToken extends BaseAccessToken
{
    protected ?string $serialized = null;

    public function toString(): string
    {
        return $this->serialized ??= parent::toString();
    }
}

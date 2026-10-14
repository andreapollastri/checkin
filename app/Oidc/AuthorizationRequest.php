<?php

namespace App\Oidc;

use League\OAuth2\Server\RequestTypes\AuthorizationRequest as BaseAuthorizationRequest;

/**
 * An authorization request that also remembers the OpenID Connect nonce.
 */
class AuthorizationRequest extends BaseAuthorizationRequest
{
    protected ?string $nonce = null;

    public function getNonce(): ?string
    {
        return $this->nonce;
    }

    public function setNonce(?string $nonce): void
    {
        $this->nonce = $nonce;
    }
}

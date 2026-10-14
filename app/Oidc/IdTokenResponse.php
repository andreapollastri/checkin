<?php

namespace App\Oidc;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;

/**
 * The bearer token response, plus an ID token when the "openid" scope was granted.
 */
class IdTokenResponse extends BearerTokenResponse
{
    protected ?string $nonce = null;

    public function __construct(protected IdTokenBuilder $builder) {}

    public function setNonce(?string $nonce): void
    {
        $this->nonce = $nonce;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getExtraParams(AccessTokenEntityInterface $accessToken): array
    {
        $scopes = array_values(array_map(fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $accessToken->getScopes()));

        if (! in_array('openid', $scopes, true) || $accessToken->getUserIdentifier() === null) {
            return [];
        }

        $idToken = $this->builder->build(
            userId: $accessToken->getUserIdentifier(),
            clientId: $accessToken->getClient()->getIdentifier(),
            scopes: $scopes,
            nonce: $this->nonce,
            accessToken: $accessToken->toString(),
        );

        return $idToken === null ? [] : ['id_token' => $idToken];
    }
}

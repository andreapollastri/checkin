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

    /** @var list<string>|null */
    protected ?array $amr = null;

    protected ?int $authTime = null;

    public function __construct(protected IdTokenBuilder $builder) {}

    public function setNonce(?string $nonce): void
    {
        $this->nonce = $nonce;
    }

    /**
     * How and when the person signed in, carried by the authorization code.
     *
     * @param  list<string>|null  $amr
     */
    public function setAuthentication(?array $amr, ?int $authTime): void
    {
        $this->amr = $amr;
        $this->authTime = $authTime;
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
            amr: $this->amr,
            authTime: $this->authTime,
        );

        return $idToken === null ? [] : ['id_token' => $idToken];
    }
}

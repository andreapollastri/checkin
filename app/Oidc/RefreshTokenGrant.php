<?php

namespace App\Oidc;

use App\Models\Client;
use App\Models\User;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\RefreshTokenGrant as BaseRefreshTokenGrant;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The refresh token grant, asking again whether the person may use the application: a refresh
 * token renews itself, so without this check somebody suspended, or taken off the application,
 * would keep getting new tokens for as long as the application asks.
 */
class RefreshTokenGrant extends BaseRefreshTokenGrant
{
    /**
     * @return array<string, mixed>
     */
    protected function validateOldRefreshToken(ServerRequestInterface $request, string $clientId): array
    {
        $refreshToken = parent::validateOldRefreshToken($request, $clientId);

        $user = User::query()->whereKey($refreshToken['user_id'] ?? null)->first();
        $client = Client::query()->whereKey($clientId)->first();

        if ($user === null || $client === null || ! $user->canAccessClient($client)) {
            throw OAuthServerException::invalidRefreshToken('The person may no longer use this application');
        }

        return $refreshToken;
    }
}

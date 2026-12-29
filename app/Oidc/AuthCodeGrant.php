<?php

namespace App\Oidc;

use App\Auth\AuthenticationMethods;
use DateInterval;
use DateTimeImmutable;
use League\OAuth2\Server\Entities\UserEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant as BaseAuthCodeGrant;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use League\OAuth2\Server\ResponseTypes\RedirectResponse;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The authorization code grant, carrying the OpenID Connect nonce from the
 * authorization request, through the authorization code, to the ID token.
 */
class AuthCodeGrant extends BaseAuthCodeGrant
{
    public function __construct(
        AuthCodeRepositoryInterface $authCodeRepository,
        RefreshTokenRepositoryInterface $refreshTokenRepository,
        protected DateInterval $codeTtl,
    ) {
        parent::__construct($authCodeRepository, $refreshTokenRepository, $codeTtl);
    }

    protected function createAuthorizationRequest(): AuthorizationRequestInterface
    {
        return new AuthorizationRequest;
    }

    public function validateAuthorizationRequest(ServerRequestInterface $request): AuthorizationRequestInterface
    {
        $authorizationRequest = parent::validateAuthorizationRequest($request);

        // PKCE is S256 or nothing: "plain" sends the verifier itself in the address, which protects
        // from nobody who can read it. The library would accept it, and assume it when no method is given.
        if ($authorizationRequest->getCodeChallenge() !== null && $authorizationRequest->getCodeChallengeMethod() !== 'S256') {
            throw OAuthServerException::invalidRequest('code_challenge_method', 'The code challenge method must be S256.');
        }

        // OAuth 2.1 asks a code challenge of every application, not only of the public ones.
        if ($authorizationRequest->getCodeChallenge() === null && config('checkin.oauth.require_pkce', false)) {
            throw OAuthServerException::invalidRequest('code_challenge', 'A code challenge (PKCE, S256) is required.');
        }

        if ($authorizationRequest instanceof AuthorizationRequest) {
            $nonce = $this->getQueryStringParameter('nonce', $request);

            $authorizationRequest->setNonce($nonce);
        }

        return $authorizationRequest;
    }

    /**
     * Same as the parent, with the nonce added to the encrypted code payload.
     */
    public function completeAuthorizationRequest(AuthorizationRequestInterface $authorizationRequest): ResponseTypeInterface
    {
        if ($authorizationRequest->getUser() instanceof UserEntityInterface === false) {
            throw new LogicException('An instance of UserEntityInterface should be set on the AuthorizationRequest');
        }

        $finalRedirectUri = $authorizationRequest->getRedirectUri()
            ?? $this->getClientRedirectUri($authorizationRequest->getClient());

        if ($authorizationRequest->isAuthorizationApproved() !== true) {
            throw OAuthServerException::accessDenied(
                'The user denied the request',
                $this->makeRedirectUri($finalRedirectUri, ['state' => $authorizationRequest->getState(), 'iss' => IdTokenBuilder::issuer()]),
            );
        }

        $authCode = $this->issueAuthCode(
            $this->codeTtl,
            $authorizationRequest->getClient(),
            $authorizationRequest->getUser()->getIdentifier(),
            $authorizationRequest->getRedirectUri(),
            $authorizationRequest->getScopes(),
        );

        $payload = [
            'client_id' => $authCode->getClient()->getIdentifier(),
            'redirect_uri' => $authCode->getRedirectUri(),
            'auth_code_id' => $authCode->getIdentifier(),
            'scopes' => $authCode->getScopes(),
            'user_id' => $authCode->getUserIdentifier(),
            'expire_time' => (new DateTimeImmutable)->add($this->codeTtl)->getTimestamp(),
            'code_challenge' => $authorizationRequest->getCodeChallenge(),
            'code_challenge_method' => $authorizationRequest->getCodeChallengeMethod(),
            'nonce' => $authorizationRequest instanceof AuthorizationRequest ? $authorizationRequest->getNonce() : null,
            // How and when the person signed in, for the `amr` and `auth_time` of the ID token.
            'amr' => AuthenticationMethods::of(request()) ?? ['pwd'],
            'auth_time' => AuthenticationMethods::time(request()),
        ];

        $jsonPayload = json_encode($payload);

        if ($jsonPayload === false) {
            throw new LogicException('An error was encountered when JSON encoding the authorization request response');
        }

        $response = new RedirectResponse;
        $response->setRedirectUri($this->makeRedirectUri($finalRedirectUri, [
            'code' => $this->encrypt($jsonPayload),
            'state' => $authorizationRequest->getState(),
            // RFC 9207: who answers. An application that signs in with several providers can tell a
            // code of ours from one planted by another (mix-up attacks).
            'iss' => IdTokenBuilder::issuer(),
        ]));

        return $response;
    }

    /**
     * Hand the nonce stored in the code over to the ID token response.
     */
    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL,
    ): ResponseTypeInterface {
        $nonce = null;
        $amr = null;
        $authTime = null;

        if (($encryptedAuthCode = $this->getRequestParameter('code', $request)) !== null) {
            try {
                $payload = json_decode($this->decrypt($encryptedAuthCode));
                $nonce = is_object($payload) && isset($payload->nonce) ? (string) $payload->nonce : null;
                $amr = is_object($payload) && isset($payload->amr) && is_array($payload->amr) ? array_values(array_filter($payload->amr, 'is_string')) : null;
                $authTime = is_object($payload) && isset($payload->auth_time) && is_int($payload->auth_time) ? $payload->auth_time : null;
            } catch (\Throwable) {
                // The parent reports a malformed code with the proper OAuth error.
            }
        }

        $responseType = parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);

        if ($responseType instanceof IdTokenResponse) {
            $responseType->setNonce($nonce);
            $responseType->setAuthentication($amr, $authTime);
        }

        return $responseType;
    }
}

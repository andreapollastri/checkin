<?php

namespace App\Oidc\Concerns;

use App\Oidc\AuthorizationRequest;
use Exception;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\Client;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User;
use Laravel\Passport\Exceptions\InvalidAuthTokenException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest as BaseAuthorizationRequest;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;

/**
 * Same as Passport's RetrievesAuthRequestFromSession, allowing our nonce-aware
 * authorization request class to be restored from the session.
 */
trait RetrievesOidcAuthRequest
{
    /**
     * @throws InvalidAuthTokenException
     * @throws Exception
     */
    protected function getAuthRequestFromSession(Request $request): AuthorizationRequestInterface
    {
        if ($request->isNotFilled('auth_token') ||
            $request->session()->pull('authToken') !== $request->input('auth_token')) {
            $request->session()->forget(['authToken', 'authRequest']);

            throw InvalidAuthTokenException::different();
        }

        $authRequest = $request->session()->pull('authRequest')
            ?? throw new Exception('Authorization request was not present in the session.');

        return unserialize($authRequest, ['allowed_classes' => [
            AuthorizationRequest::class,
            BaseAuthorizationRequest::class,
            Client::class,
            Scope::class,
            User::class,
        ]]);
    }
}

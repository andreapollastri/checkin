<?php

namespace App\Http\Controllers\Oidc;

use App\Models\Client;
use App\Models\User;
use App\Oidc\Claims;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;

/**
 * GET|POST /oauth/userinfo — claims about the bearer of the access token.
 */
class UserInfoController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $scopes = array_keys(array_filter(
            ['openid' => true, 'profile' => $user->tokenCan('profile'), 'email' => $user->tokenCan('email'), 'roles' => $user->tokenCan('roles')],
        ));

        $token = $user->token();
        $client = $token instanceof AccessToken ? Client::query()->whereKey($token->oauth_client_id)->first() : null;

        // A token is good for an hour; the person may have been suspended, taken off the application or
        // have changed their address (not confirmed yet) a minute ago. What was true when it was issued
        // is asked again here.
        if ($client === null || ! $user->canAccessClient($client)) {
            return response()->json([
                'error' => 'invalid_token',
                'error_description' => 'The person may no longer use this application.',
            ], 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"', 'Cache-Control' => 'no-store']);
        }

        return response()->json(Claims::for($user, $scopes, $client))->header('Cache-Control', 'no-store');
    }
}

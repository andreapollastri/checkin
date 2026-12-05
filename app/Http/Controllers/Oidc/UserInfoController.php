<?php

namespace App\Http\Controllers\Oidc;

use App\Models\Client;
use App\Models\User;
use App\Oidc\Claims;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        $client = Client::query()->find($user->token()?->oauth_client_id);

        return response()->json(Claims::for($user, $scopes, $client))->header('Cache-Control', 'no-store');
    }
}

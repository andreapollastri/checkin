<?php

namespace App\Http\Controllers\Oidc;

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
            ['openid' => true, 'profile' => $user->tokenCan('profile'), 'email' => $user->tokenCan('email')],
        ));

        return response()->json(Claims::for($user, $scopes))->header('Cache-Control', 'no-store');
    }
}

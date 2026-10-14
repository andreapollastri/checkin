<?php

namespace App\Http\Controllers\Oidc;

use App\Oidc\Keys;
use Illuminate\Http\JsonResponse;

/**
 * GET /oauth/jwks — the public signing keys applications verify ID tokens with.
 */
class JwksController
{
    public function __invoke(Keys $keys): JsonResponse
    {
        return response()->json($keys->jwks(), 200, [], JSON_UNESCAPED_SLASHES)->setPublic()->setMaxAge(3600);
    }
}

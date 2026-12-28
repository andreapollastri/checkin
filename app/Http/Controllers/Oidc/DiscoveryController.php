<?php

namespace App\Http\Controllers\Oidc;

use App\Oidc\Claims;
use App\Oidc\IdTokenBuilder;
use App\Oidc\Keys;
use Illuminate\Http\JsonResponse;
use Laravel\Passport\Passport;

/**
 * GET /.well-known/openid-configuration
 */
class DiscoveryController
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'issuer' => IdTokenBuilder::issuer(),
            'authorization_endpoint' => route('passport.authorizations.authorize'),
            'token_endpoint' => route('passport.token'),
            'userinfo_endpoint' => route('oidc.userinfo'),
            'jwks_uri' => route('oidc.jwks'),
            'end_session_endpoint' => route('oidc.logout'),
            'scopes_supported' => Passport::scopeIds(),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token', 'client_credentials'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => [Keys::ALGORITHM],
            'token_endpoint_auth_methods_supported' => ['client_secret_post', 'client_secret_basic', 'none'],
            'code_challenge_methods_supported' => ['S256'],
            'claims_supported' => Claims::supported(),
            'claims_parameter_supported' => false,
            'request_parameter_supported' => false,
            'request_uri_parameter_supported' => false,
            'frontchannel_logout_supported' => false,
            'backchannel_logout_supported' => false,
            'service_documentation' => 'https://checkin.web.ap.it/docs/oidc/',
        ], 200, [], JSON_UNESCAPED_SLASHES)->setPublic()->setMaxAge(3600);
    }
}

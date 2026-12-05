<?php

use App\Oidc\Keys;

test('the discovery document describes the provider', function () {
    $response = $this->getJson('/.well-known/openid-configuration');

    $response->assertOk()
        ->assertJson([
            'issuer' => 'https://checkin.test',
            'authorization_endpoint' => 'https://checkin.test/oauth/authorize',
            'token_endpoint' => 'https://checkin.test/oauth/token',
            'userinfo_endpoint' => 'https://checkin.test/oauth/userinfo',
            'jwks_uri' => 'https://checkin.test/oauth/jwks',
            'end_session_endpoint' => 'https://checkin.test/oauth/logout',
            'response_types_supported' => ['code'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'code_challenge_methods_supported' => ['S256'],
        ])
        ->assertJsonPath('scopes_supported', ['openid', 'profile', 'email', 'roles'])
        ->assertHeader('Cache-Control', 'max-age=3600, public');

    expect($response->json('claims_supported'))->toContain('sub', 'email', 'email_verified', 'name', 'preferred_username', 'nonce', 'roles', 'amr', 'acr');
});

test('the JWKS publishes the RSA signing key with a stable kid', function () {
    $response = $this->getJson('/oauth/jwks')->assertOk();

    $key = $response->json('keys.0');

    expect($key)->toMatchArray(['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256'])
        ->and($key['kid'])->toBe(app(Keys::class)->kid())
        ->and($key['n'])->not->toBeEmpty()
        ->and($key['e'])->toBe('AQAB');
});

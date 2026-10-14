<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Database\Factories\ClientFactory;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Testing\TestResponse;

/**
 * @return array<string, string>
 */
function authorizeQuery(Client $client, array $pkce, array $overrides = []): array
{
    return array_merge([
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'scope' => 'openid profile email',
        'state' => 'the-state',
        'nonce' => 'the-nonce',
        'code_challenge' => $pkce['challenge'],
        'code_challenge_method' => 'S256',
    ], $overrides);
}

function codeFrom(TestResponse $response): string
{
    $response->assertRedirect();
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query)->toHaveKey('code')->and($query['state'] ?? null)->toBe('the-state');

    return $query['code'];
}

test('a trusted application signs a person in with PKCE, nonce, ID token and UserInfo', function () {
    $user = User::factory()->create(['username' => 'ada', 'last_login_at' => now()->subMinute()]);
    $client = Client::factory()->create();
    $pkce = $this->pkce();

    $code = codeFrom($this->actingAs($user)->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $pkce))));

    $token = $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'client_secret' => ClientFactory::SECRET,
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $code,
        'code_verifier' => $pkce['verifier'],
    ]);

    $token->assertOk()->assertJsonStructure(['token_type', 'expires_in', 'access_token', 'refresh_token', 'id_token']);

    // The ID token verifies against the published keys and carries the expected claims.
    $jwks = $this->getJson('/oauth/jwks')->json();
    $headers = new stdClass;
    $claims = (array) JWT::decode($token->json('id_token'), JWK::parseKeySet($jwks, 'RS256'), $headers);

    expect($headers->alg)->toBe('RS256')
        ->and($headers->kid)->toBe($jwks['keys'][0]['kid'])
        ->and($claims['iss'])->toBe('https://checkin.test')
        ->and($claims['aud'])->toBe($client->getKey())
        ->and($claims['sub'])->toBe($user->uuid)
        ->and($claims['nonce'])->toBe('the-nonce')
        ->and($claims['email'])->toBe($user->email)
        ->and($claims['email_verified'])->toBeTrue()
        ->and($claims['name'])->toBe($user->name)
        ->and($claims['preferred_username'])->toBe('ada')
        ->and($claims['amr'])->toBe(['pwd'])
        ->and($claims['auth_time'])->toBe($user->last_login_at->getTimestamp())
        ->and($claims['exp'])->toBeGreaterThan(time())
        ->and($claims['at_hash'])->toBe(rtrim(strtr(base64_encode(substr(hash('sha256', $token->json('access_token'), true), 0, 16)), '+/', '-_'), '='));

    // UserInfo answers with the same subject.
    $this->withToken($token->json('access_token'))->getJson('/oauth/userinfo')
        ->assertOk()
        ->assertJson(['sub' => $user->uuid, 'email' => $user->email, 'name' => $user->name, 'preferred_username' => 'ada']);

    expect(AccessLog::query()->where('event', AccessEvent::TokenIssued)->where('client_id', $client->getKey())->where('user_id', $user->id)->exists())->toBeTrue();
});

test('no ID token is issued without the openid scope', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $pkce = $this->pkce();

    $code = codeFrom($this->actingAs($user)->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $pkce, ['scope' => 'profile']))));

    $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'client_secret' => ClientFactory::SECRET,
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $code,
        'code_verifier' => $pkce['verifier'],
    ])->assertOk()->assertJsonMissing(['id_token'])->assertJsonStructure(['access_token']);
});

test('a wrong PKCE verifier is rejected', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $pkce = $this->pkce();

    $code = codeFrom($this->actingAs($user)->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $pkce))));

    $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'client_secret' => ClientFactory::SECRET,
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $code,
        'code_verifier' => str_repeat('x', 64),
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
});

test('a wrong client secret is rejected', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $pkce = $this->pkce();

    $code = codeFrom($this->actingAs($user)->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $pkce))));

    $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'client_secret' => 'nope',
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $code,
        'code_verifier' => $pkce['verifier'],
    ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');
});

test('an unregistered redirect URI is refused', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)
        ->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $this->pkce(), ['redirect_uri' => 'https://evil.test/callback'])))
        ->assertStatus(401);
});

test('the UserInfo endpoint needs a bearer token with the openid scope', function () {
    $this->getJson('/oauth/userinfo')->assertUnauthorized();
});

test('an untrusted application shows the consent screen first', function () {
    $user = User::factory()->create();
    $client = Client::factory()->untrusted()->create(['name' => 'Third Party']);
    $pkce = $this->pkce();

    $response = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $pkce)));

    $response->assertOk()->assertSee('Third Party wants to sign you in')->assertSee('Read your e-mail address');

    $approve = $this->actingAs($user)->post('/oauth/authorize', [
        'state' => 'the-state',
        'client_id' => $client->getKey(),
        'auth_token' => session('authToken'),
    ]);

    codeFrom($approve);
});

test('denying the consent sends the person back with an error', function () {
    $user = User::factory()->create();
    $client = Client::factory()->untrusted()->create();
    $pkce = $this->pkce();

    $this->actingAs($user)->get('/oauth/authorize?'.http_build_query(authorizeQuery($client, $pkce)))->assertOk();

    $deny = $this->actingAs($user)->delete('/oauth/authorize', [
        'state' => 'the-state',
        'client_id' => $client->getKey(),
        'auth_token' => session('authToken'),
    ]);

    $deny->assertRedirect();
    expect((string) $deny->headers->get('Location'))->toStartWith('https://app.test/auth/checkin/callback?')->toContain('error=access_denied')->toContain('state=the-state');
});

test('a guest is sent to the login page and comes back afterwards', function () {
    $client = Client::factory()->create();
    $url = '/oauth/authorize?'.http_build_query(authorizeQuery($client, $this->pkce()));

    $this->get($url)->assertRedirect(route('login'));

    $intended = (string) session('url.intended');
    parse_str((string) parse_url($intended, PHP_URL_QUERY), $query);

    expect($intended)->toStartWith('https://checkin.test/oauth/authorize?')
        ->and($query['client_id'])->toBe($client->getKey())
        ->and($query['state'])->toBe('the-state');
});

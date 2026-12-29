<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use App\Oidc\RedirectUri;
use Database\Factories\ClientFactory;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * @param  array<string, string|null>  $overrides
 */
function authorizeUrl(Client $client, array $pkce, array $overrides = []): string
{
    return '/oauth/authorize?'.http_build_query(array_filter(array_merge([
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'scope' => 'openid profile email',
        'state' => 'the-state',
        'code_challenge' => $pkce['challenge'],
        'code_challenge_method' => 'S256',
    ], $overrides), fn (?string $value): bool => $value !== null));
}

/**
 * The tokens of a sign-in to the application.
 */
function tokensOfSignIn(Client $client, User $user): TestResponse
{
    $test = test();
    $pkce = $test->pkce();

    parse_str((string) parse_url((string) $test->actingAs($user)->get(authorizeUrl($client, $pkce))->headers->get('Location'), PHP_URL_QUERY), $query);

    return $test->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'client_secret' => ClientFactory::SECRET,
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $query['code'],
        'code_verifier' => $pkce['verifier'],
    ])->assertOk();
}

test('an address nobody confirmed is not handed to an application', function () {
    $user = User::factory()->unverified()->create(['email' => 'ceo@acme.example']);
    $client = Client::factory()->create();
    $url = authorizeUrl($client, $this->pkce());

    $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'));

    expect(AccessLog::query()->where('event', AccessEvent::AppDenied)->sole()->context)->toBe(['reason' => 'unverified'])
        // Once the address is confirmed, the person goes back to where they were going.
        ->and(session('url.intended'))->toContain('/oauth/authorize');

    $user->markEmailAsVerified();

    $this->get($url)->assertRedirectContains('https://app.test/auth/checkin/callback?code=');
});

test('an address changed after the sign-in stops the tokens until it is confirmed', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $tokens = tokensOfSignIn($client, $user);

    $this->getJson('/oauth/userinfo', ['Authorization' => 'Bearer '.$tokens->json('access_token')])->assertOk()->assertJsonPath('email', $user->email);

    // The person writes somebody else's address in their profile.
    $user->forceFill(['email' => 'ceo@acme.example', 'email_verified_at' => null])->save();
    auth()->forgetGuards();

    $this->getJson('/oauth/userinfo', ['Authorization' => 'Bearer '.$tokens->json('access_token')])
        ->assertStatus(401)
        ->assertJsonPath('error', 'invalid_token')
        ->assertJsonMissing(['email' => 'ceo@acme.example']);

    $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens->json('refresh_token'), 'client_id' => $client->getKey(), 'client_secret' => ClientFactory::SECRET])
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_grant');
});

test('a suspended person is refused by UserInfo with a token that has not expired', function () {
    $user = User::factory()->create();
    $tokens = tokensOfSignIn(Client::factory()->create(), $user);

    $user->forceFill(['suspended_at' => now()])->save();
    auth()->forgetGuards();

    $this->getJson('/oauth/userinfo', ['Authorization' => 'Bearer '.$tokens->json('access_token')])->assertStatus(401);
});

test('a person taken off the application is refused by UserInfo', function () {
    $user = User::factory()->create();
    $client = Client::factory()->assignedOnly()->create();
    $client->users()->attach($user);
    $tokens = tokensOfSignIn($client, $user);

    $client->users()->detach($user);
    auth()->forgetGuards();

    $this->getJson('/oauth/userinfo', ['Authorization' => 'Bearer '.$tokens->json('access_token')])->assertStatus(401);
});

test('PKCE is S256 or nothing: "plain" is refused, said or implied', function (?string $method) {
    $response = $this->actingAs(User::factory()->create())
        ->get(authorizeUrl(Client::factory()->create(), ['challenge' => str_repeat('a', 43)], ['code_challenge_method' => $method]));

    expect($response->isRedirect() ? (string) $response->headers->get('Location') : (string) $response->getContent())->not->toContain('code=');
    expect(in_array($response->getStatusCode(), [302, 400], true))->toBeTrue();
})->with(['plain', null]);

test('every application is asked for a code challenge when CHECKIN_REQUIRE_PKCE is on', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $without = authorizeUrl($client, ['challenge' => null], ['code_challenge' => null, 'code_challenge_method' => null]);

    // A confidential application may still leave it out by default…
    $this->actingAs($user)->get($without)->assertRedirectContains('code=');

    // …and may not once it is required of everybody.
    config(['checkin.oauth.require_pkce' => true]);

    expect((string) $this->actingAs($user)->get($without)->headers->get('Location'))->not->toContain('code=');
    $this->actingAs($user)->get(authorizeUrl($client, $this->pkce()))->assertRedirectContains('code=');
});

test('the answer to the application says who answers (RFC 9207)', function () {
    $response = $this->actingAs(User::factory()->create())->get(authorizeUrl(Client::factory()->create(), $this->pkce()));

    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query['iss'] ?? null)->toBe('https://checkin.test')->and($query['state'])->toBe('the-state');
});

test('a redirect URI is one exact HTTPS address of the application', function (string $uri, bool $accepted) {
    $this->app->detectEnvironment(fn () => 'production');

    expect(RedirectUri::problem($uri) === null)->toBe($accepted);
})->with([
    ['https://app.example.com/auth/checkin/callback', true],
    ['http://localhost:3000/callback', true],
    ['http://127.0.0.1/callback', true],
    ['http://grafana.test/login/generic_oauth', true],
    ['http://app.example.com/auth/checkin/callback', false],
    ['https://app.example.com/callback#fragment', false],
    ['https://*.example.com/callback', false],
    ['https://user:secret@app.example.com/callback', false],
    ['javascript:alert(1)', false],
    ['app.example.com/callback', false],
]);

test('an application is not registered with a redirect URI in the clear', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.client-form')
        ->set('name', 'Wiki')
        ->set('redirectUris', 'http://wiki.example.com/callback')
        ->call('save')
        ->assertHasErrors('redirectUris');

    expect(Client::query()->count())->toBe(0);

    $this->artisan('checkin:client', ['name' => 'Wiki', '--redirect' => ['http://wiki.example.com/callback']])->assertExitCode(2);
    expect(Client::query()->count())->toBe(0);
});

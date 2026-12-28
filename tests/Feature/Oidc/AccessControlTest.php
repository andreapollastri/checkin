<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Database\Factories\ClientFactory;
use Illuminate\Testing\TestResponse;

function restrictedAuthorizeUrl(Client $client, array $pkce): string
{
    return '/oauth/authorize?'.http_build_query([
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'scope' => 'openid',
        'state' => 'the-state',
        'code_challenge' => $pkce['challenge'],
        'code_challenge_method' => 'S256',
    ]);
}

test('an application open to everyone signs any active person in', function () {
    $client = Client::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(restrictedAuthorizeUrl($client, $this->pkce()))
        ->assertRedirect();
});

test('an application restricted to assigned people refuses the others', function () {
    $client = Client::factory()->assignedOnly()->create(['name' => 'Studio']);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(restrictedAuthorizeUrl($client, $this->pkce()));

    $response->assertForbidden()
        ->assertSee('You cannot use Studio')
        ->assertSee('error=access_denied', escape: false);

    expect(AccessLog::query()->where('event', AccessEvent::AppDenied)->where('user_id', $user->id)->where('client_id', $client->getKey())->exists())->toBeTrue();
});

test('an assigned person signs in to a restricted application', function () {
    $client = Client::factory()->assignedOnly()->create();
    $user = User::factory()->create();
    $client->users()->attach($user);

    $this->actingAs($user)
        ->get(restrictedAuthorizeUrl($client, $this->pkce()))
        ->assertRedirect();
});

test('a suspended person cannot sign in anywhere', function () {
    $client = Client::factory()->create();
    $user = User::factory()->suspended()->create();

    $this->actingAs($user)
        ->get(restrictedAuthorizeUrl($client, $this->pkce()))
        ->assertForbidden()
        ->assertSee('Your account is suspended');
});

test('a disabled application cannot sign anyone in', function () {
    $client = Client::factory()->revoked()->create();

    $this->actingAs(User::factory()->create())
        ->get(restrictedAuthorizeUrl($client, $this->pkce()))
        ->assertStatus(401);
});

test('the launcher lists only the applications the person may use', function () {
    $user = User::factory()->create();
    $open = Client::factory()->create(['name' => 'Open App', 'sort' => 2]);
    $assigned = Client::factory()->assignedOnly()->create(['name' => 'Assigned App', 'sort' => 1]);
    $other = Client::factory()->assignedOnly()->create(['name' => 'Other App']);
    $disabled = Client::factory()->revoked()->create(['name' => 'Disabled App']);
    $assigned->users()->attach($user);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk()
        ->assertSeeInOrder(['Assigned App', 'Open App'])
        ->assertDontSee('Other App')
        ->assertDontSee('Disabled App')
        ->assertSee('Protect your account');
});

/**
 * Sign a person in to the application, then use the refresh token of that sign-in.
 */
function refreshAfter(callable $change, Client $client, User $user): TestResponse
{
    $test = test();
    $pkce = $test->pkce();

    parse_str((string) parse_url((string) $test->actingAs($user)->get(restrictedAuthorizeUrl($client, $pkce))->headers->get('Location'), PHP_URL_QUERY), $query);

    $credentials = ['client_id' => $client->getKey(), 'client_secret' => ClientFactory::SECRET];

    $token = $test->post('/oauth/token', $credentials + [
        'grant_type' => 'authorization_code',
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $query['code'],
        'code_verifier' => $pkce['verifier'],
    ])->assertOk();

    $change();

    return $test->post('/oauth/token', $credentials + ['grant_type' => 'refresh_token', 'refresh_token' => $token->json('refresh_token')]);
}

test('a refresh token works while the person may use the application', function () {
    $user = User::factory()->create();
    $client = Client::factory()->assignedOnly()->create();
    $client->users()->attach($user);

    refreshAfter(fn () => null, $client, $user)->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'id_token']);
});

test('a suspended person gets no new tokens from a refresh token', function () {
    $user = User::factory()->create();

    refreshAfter(fn () => $user->forceFill(['suspended_at' => now()])->save(), Client::factory()->create(), $user)
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_grant');
});

test('a person no longer assigned to the application gets no new tokens from a refresh token', function () {
    $user = User::factory()->create();
    $client = Client::factory()->assignedOnly()->create();
    $client->users()->attach($user);

    refreshAfter(fn () => $client->users()->detach($user), $client, $user)
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_grant');
});

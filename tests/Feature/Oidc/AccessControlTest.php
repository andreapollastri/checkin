<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;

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

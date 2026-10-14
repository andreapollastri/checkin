<?php

use App\Models\Client;
use App\Models\User;
use App\Oidc\IdTokenBuilder;

test('an application ends the Checkin session and gets the browser back', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)->post('/oauth/logout', [
        'client_id' => $client->getKey(),
        'post_logout_redirect_uri' => 'https://app.test/',
        'state' => 'xyz',
    ]);

    $response->assertRedirect('https://app.test/?state=xyz');
    $this->assertGuest();
});

test('the ID token hint identifies the application', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $idToken = app(IdTokenBuilder::class)->build((string) $user->id, $client->getKey(), ['openid']);

    $this->actingAs($user)
        ->get('/oauth/logout?'.http_build_query(['id_token_hint' => $idToken, 'post_logout_redirect_uri' => 'https://app.test/bye']))
        ->assertRedirect('https://app.test/bye');

    $this->assertGuest();
});

test('an unknown redirect target lands on the login page', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)
        ->post('/oauth/logout', ['client_id' => $client->getKey(), 'post_logout_redirect_uri' => 'https://evil.test/'])
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

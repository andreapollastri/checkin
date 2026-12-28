<?php

use App\Enums\AccessEvent;
use App\Enums\ClientAccess;
use App\Mail\SignInCode;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Seeders\LocalApplicationsSeeder;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * The `roles` claim (the role of the person in each application, what the products of the family map
 * onto their own roles) and the `amr` of the sign-in that was really made.
 *
 * @return array{id_token: array<string, mixed>, access_token: string}
 */
function signInTo(Client $client, string $scope = 'openid profile email roles'): array
{
    $pkce = test()->pkce();
    $response = test()->get('/oauth/authorize?'.http_build_query([
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'scope' => $scope,
        'state' => 'the-state',
        'nonce' => 'the-nonce',
        'code_challenge' => $pkce['challenge'],
        'code_challenge_method' => 'S256',
    ]));

    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

    $token = test()->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'client_secret' => ClientFactory::SECRET,
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'code' => $query['code'],
        'code_verifier' => $pkce['verifier'],
    ])->assertOk();

    $claims = (array) JWT::decode($token->json('id_token'), JWK::parseKeySet(test()->getJson('/oauth/jwks')->json(), 'RS256'));

    return ['id_token' => $claims, 'access_token' => $token->json('access_token')];
}

/**
 * @return array{0: Client, 1: User, 2: User}
 */
function applicationWithRoles(): array
{
    $client = Client::factory()->assignedOnly()->create(['default_roles' => ['member']]);
    $ada = User::factory()->create();
    $grace = User::factory()->create();
    $client->users()->attach($ada->id, ['roles' => json_encode(['admin', 'billing'])]);
    $client->users()->attach($grace->id);

    return [$client, $ada, $grace];
}

test('the roles scope sends the roles of the person in this application', function () {
    [$client, $ada] = applicationWithRoles();

    $this->actingAs($ada);
    $tokens = signInTo($client);

    expect($tokens['id_token']['roles'])->toBe(['admin', 'billing']);
    $this->withToken($tokens['access_token'])->getJson('/oauth/userinfo')->assertJsonPath('roles', ['admin', 'billing']);
});

test('without roles of their own, a person gets the default roles of the application', function () {
    [$client, , $grace] = applicationWithRoles();

    $this->actingAs($grace);

    expect(signInTo($client)['id_token']['roles'])->toBe(['member']);
});

test('without the roles scope there is no roles claim', function () {
    [$client, $ada] = applicationWithRoles();

    $this->actingAs($ada);

    expect(signInTo($client, 'openid profile email')['id_token'])->not->toHaveKey('roles');
});

test('an application open to everyone gives roles to some people', function () {
    $client = Client::factory()->create();
    $ada = User::factory()->create();
    $client->users()->attach($ada->id, ['roles' => json_encode(['studio-admins'])]);

    $this->actingAs($ada);

    expect(signInTo($client)['id_token']['roles'])->toBe(['studio-admins']);
});

test('people without roles in an open application get an empty list', function () {
    $client = Client::factory()->create();

    $this->actingAs(User::factory()->create());

    expect(signInTo($client)['id_token']['roles'])->toBe([]);
});

test('administrators set the roles of an application and of its people', function () {
    $admin = User::factory()->admin()->create();
    $ada = User::factory()->create();
    $client = Client::factory()->assignedOnly()->create();

    $this->actingAs($admin);
    Livewire::test('pages::admin.client-form', ['client' => $client])
        ->set('userIds', [$ada->id])
        ->set('defaultRoles', 'member, viewer')
        ->set("roles.{$ada->id}", 'admin, billing')
        ->call('save')
        ->assertHasNoErrors();

    expect($client->fresh()->default_roles)->toBe(['member', 'viewer'])
        ->and($ada->rolesFor($client->fresh()))->toBe(['admin', 'billing']);

    $updated = AccessLog::query()->where('event', AccessEvent::ClientUpdated)->sole();
    expect($updated->actor_id)->toBe($admin->id)->and($updated->client_id)->toBe($client->getKey());

    Livewire::test('pages::admin.client-form', ['client' => $client])
        ->assertSet("roles.{$ada->id}", 'admin, billing')
        ->set("roles.{$ada->id}", 'not a role!')
        ->call('save')
        ->assertHasErrors("roles.{$ada->id}");

    // Open to everyone: only the people with roles keep a row.
    Livewire::test('pages::admin.client-form', ['client' => $client])
        ->set('access', ClientAccess::Everyone->value)
        ->call('save');
    expect($client->users()->pluck('users.id')->all())->toBe([$ada->id]);
});

test('the ID token says how the person really signed in', function () {
    Mail::fake();
    $client = Client::factory()->create();
    $jane = User::factory()->create(['email_two_factor_at' => now()]);

    $this->post(route('login.store'), ['email' => $jane->email, 'password' => 'password']);
    $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->sole()->code]);

    $claims = signInTo($client)['id_token'];

    expect($claims['amr'])->toBe(['pwd', 'otp', 'mfa'])
        ->and($claims['acr'])->toBe('urn:checkin:mfa')
        ->and($claims['auth_time'])->toBeGreaterThanOrEqual(now()->subMinute()->getTimestamp());
});

test('the local products of the family are seeded with their callbacks and roles', function () {
    $admin = User::factory()->admin()->create();

    $this->seed(LocalApplicationsSeeder::class);

    $studio = Client::query()->where('slug', 'studio')->sole();
    expect($studio->redirect_uris)->toContain('https://studio.test/auth/sso/checkin/callback', 'https://studio.test/auth/checkin/callback')
        ->and($studio->default_roles)->toBe(['dev'])
        ->and(Client::query()->where('slug', 'newsletter')->sole()->default_roles)->toBe(['editor'])
        ->and($admin->rolesFor($studio))->toBe(['admin'])
        ->and(Client::query()->pluck('slug')->all())->toContain('newsletter', 'johnny', 'hub');
});

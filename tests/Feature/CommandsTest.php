<?php

use App\Enums\ClientAccess;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\LocalApplicationsSeeder;

test('checkin:admin creates an administrator', function () {
    $this->artisan('checkin:admin', ['email' => 'ada@example.com', '--name' => 'Ada', '--password' => 'secret-password'])
        ->assertSuccessful();

    $user = User::query()->where('email', 'ada@example.com')->sole();

    expect($user->role)->toBe(UserRole::Admin)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->uuid)->not->toBeEmpty();
});

test('checkin:admin promotes an existing person', function () {
    $user = User::factory()->suspended()->create();

    $this->artisan('checkin:admin', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->role)->toBe(UserRole::Admin)
        ->and($user->fresh()->isSuspended())->toBeFalse();
});

test('checkin:client registers an application and prints its credentials', function () {
    $this->artisan('checkin:client', [
        'name' => 'Boogle',
        '--redirect' => ['https://boogle.test/auth/checkin/callback'],
        '--launch' => 'https://boogle.test/auth/checkin/redirect',
        '--everyone' => true,
    ])
        ->expectsOutputToContain('SSO_OIDC_CLIENT_SECRET=')
        ->expectsOutputToContain('SSO_OIDC_ROLE_CLAIM=roles')
        ->expectsOutputToContain('CHECKIN_CLIENT_SECRET=')
        ->assertSuccessful();

    $client = Client::query()->where('slug', 'boogle')->sole();

    expect($client->redirect_uris)->toBe(['https://boogle.test/auth/checkin/callback'])
        ->and($client->trusted)->toBeTrue()
        ->and($client->access)->toBe(ClientAccess::Everyone)
        ->and($client->confidential())->toBeTrue();
});

test('checkin:client prints the provider name of the registered callback', function (string $redirect, string $name) {
    $this->artisan('checkin:client', ['name' => 'Boogle', '--redirect' => [$redirect]])
        ->expectsOutputToContain('SSO_OIDC_SLUG='.$name)
        ->assertSuccessful();
})->with([
    'a product of the family' => ['https://boogle.test/auth/sso/checkin/callback', 'checkin'],
    'a provider named otherwise in the product' => ['https://boogle.test/auth/sso/company/callback', 'company'],
    'the package alone' => ['https://app.test/auth/checkin/callback', 'checkin'],
]);

test('the local applications print an .env their products accept', function () {
    $this->artisan('db:seed', ['--class' => LocalApplicationsSeeder::class])
        ->expectsOutputToContain('SSO_OIDC_SLUG=checkin')
        ->expectsOutputToContain('SSO_OIDC_ROLE_MAP="admin=Administrator,manager=Manager,editor=Editor,analyst=Analyst"')
        ->expectsOutputToContain('SSO_OIDC_ROLE_MAP="admin=admin,user=user"')
        ->assertSuccessful();

    expect(Client::query()->where('slug', 'johnny')->sole()->default_roles)->toBe(['user']);
});

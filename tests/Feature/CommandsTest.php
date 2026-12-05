<?php

use App\Enums\ClientAccess;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;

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

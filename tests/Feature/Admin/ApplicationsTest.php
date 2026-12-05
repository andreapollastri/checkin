<?php

use App\Enums\ClientAccess;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

test('the list shows applications and filters them', function () {
    Client::factory()->create(['name' => 'Open App']);
    Client::factory()->assignedOnly()->revoked()->create(['name' => 'Closed App']);

    $this->get(route('admin.clients.index'))->assertOk()->assertSee('Open App')->assertSee('Closed App')->assertSee('Disabled');

    Livewire::test('pages::admin.clients')
        ->set('status', 'disabled')
        ->assertSee('Closed App')
        ->assertDontSee('Open App')
        ->set('status', '')
        ->set('access', ClientAccess::Everyone->value)
        ->assertSee('Open App')
        ->assertDontSee('Closed App');
});

test('an application is registered and its secret shown once', function () {
    $person = User::factory()->create();

    $component = Livewire::test('pages::admin.client-form')
        ->set('name', 'Boogle')
        ->set('description', 'Exception tracking')
        ->set('launchUrl', 'https://boogle.test/auth/checkin/redirect')
        ->set('redirectUris', "https://boogle.test/auth/checkin/callback\nhttp://boogle.test/auth/checkin/callback")
        ->set('trusted', true)
        ->set('access', ClientAccess::Assigned->value)
        ->set('userIds', [$person->id])
        ->call('save')
        ->assertHasNoErrors();

    $client = Client::query()->where('slug', 'boogle')->sole();

    $component->assertRedirect(route('admin.clients.edit', $client));

    expect($client->redirect_uris)->toBe(['https://boogle.test/auth/checkin/callback', 'http://boogle.test/auth/checkin/callback'])
        ->and($client->confidential())->toBeTrue()
        ->and($client->trusted)->toBeTrue()
        ->and($client->grant_types)->toBe(['authorization_code', 'refresh_token'])
        ->and($client->users()->pluck('users.id')->all())->toBe([$person->id]);

    // The secret is flashed to the edit page, once.
    $secret = session()->get('checkin.client_secret');
    expect($secret)->toBeString()->toHaveLength(40)
        ->and(password_verify($secret, $client->getRawOriginal('secret')) || Hash::check($secret, $client->getRawOriginal('secret')))->toBeTrue();

    $this->withSession(['checkin.client_secret' => $secret])
        ->get(route('admin.clients.edit', $client))
        ->assertOk()
        ->assertSee('Client secret')
        ->assertSee('CHECKIN_CLIENT_SECRET='.$secret)
        ->assertSee('SSO_OIDC_CLIENT_SECRET='.$secret);

    $this->get(route('admin.clients.edit', $client))->assertOk()->assertDontSee('CHECKIN_CLIENT_SECRET=')->assertDontSee('SSO_OIDC_CLIENT_SECRET=');
});

test('redirect URIs must be http(s) URLs', function () {
    Livewire::test('pages::admin.client-form')
        ->set('name', 'Broken')
        ->set('redirectUris', "https://ok.test/cb\nnot a url")
        ->call('save')
        ->assertHasErrors(['redirectUris']);

    expect(Client::query()->count())->toBe(0);
});

test('an application is edited, its secret regenerated and then deleted', function () {
    $client = Client::factory()->create();
    $oldSecret = $client->getRawOriginal('secret');

    Livewire::test('pages::admin.client-form', ['client' => $client])
        ->assertSet('name', $client->name)
        ->set('name', 'Renamed')
        ->set('disabled', true)
        ->set('access', ClientAccess::Everyone->value)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.clients.index'));

    expect($client->fresh()->name)->toBe('Renamed')->and($client->fresh()->revoked)->toBeTrue();

    $component = Livewire::test('pages::admin.client-form', ['client' => $client->fresh()])
        ->call('regenerateSecret')
        ->assertSee('CHECKIN_CLIENT_SECRET=');

    expect($component->get('plainSecret'))->toHaveLength(40)
        ->and($client->fresh()->getRawOriginal('secret'))->not->toBe($oldSecret);

    Livewire::test('pages::admin.client-form', ['client' => $client->fresh()])
        ->call('deleteClient')
        ->assertRedirect(route('admin.clients.index'));

    expect(Client::query()->whereKey($client->getKey())->exists())->toBeFalse();
});

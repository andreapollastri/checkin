<?php

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

test('the list shows people with their status and second factor', function () {
    // Fixed e-mails: a random one may contain "ada" (lavada10@…) and match the search below.
    $ada = User::factory()->withTwoFactor()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    User::factory()->suspended()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);

    $this->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('Ada Lovelace')
        ->assertSee('Grace Hopper')
        ->assertSee('Suspended');

    Livewire::test('pages::admin.users')
        ->set('search', 'ada')
        ->assertSee('Ada Lovelace')
        ->assertDontSee('Grace Hopper')
        ->set('search', '')
        ->set('status', 'suspended')
        ->assertSee('Grace Hopper')
        ->assertDontSee('Ada Lovelace')
        ->set('status', '')
        ->set('factor', 'yes')
        ->assertSee('Ada Lovelace')
        ->assertDontSee('Grace Hopper');
});

test('codes by email count as a second factor in the list and on the overview', function () {
    $marco = User::factory()->create(['name' => 'Marco Verdi']);
    $marco->forceFill(['email_two_factor_at' => now()])->save();
    User::factory()->create(['name' => 'Paolo Esposito']);

    Livewire::test('pages::admin.users')
        ->assertSee('Email codes')
        ->set('factor', 'yes')
        ->assertSee('Marco Verdi')
        ->assertDontSee('Paolo Esposito')
        ->set('factor', 'no')
        ->assertSee('Paolo Esposito')
        ->assertDontSee('Marco Verdi');

    // The administrator signed in and Paolo have none.
    expect(User::query()->withoutSecondFactor()->pluck('name')->all())->toEqualCanonicalizing([$this->admin->name, 'Paolo Esposito']);
});

test('a person is created with a password and assigned to applications', function () {
    $client = Client::factory()->assignedOnly()->create();

    Livewire::test('pages::admin.user-form')
        ->set('name', 'Ada Lovelace')
        ->set('email', 'Ada@Example.com')
        ->set('username', 'ada')
        ->set('role', UserRole::Admin->value)
        ->set('password', 'a-strong-password')
        ->set('verified', true)
        ->set('clientIds', [$client->getKey()])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.users.index'));

    $user = User::query()->where('email', 'ada@example.com')->sole();

    expect($user->role)->toBe(UserRole::Admin)
        ->and($user->username)->toBe('ada')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->clients()->pluck('oauth_clients.id')->all())->toBe([$client->getKey()])
        ->and(password_verify('a-strong-password', $user->password))->toBeTrue();
});

test('a person created without a password receives an invitation', function () {
    Notification::fake();

    Livewire::test('pages::admin.user-form')
        ->set('name', 'Grace Hopper')
        ->set('email', 'grace@example.com')
        ->call('save')
        ->assertHasNoErrors();

    $user = User::query()->where('email', 'grace@example.com')->sole();

    Notification::assertSentTo($user, ResetPassword::class);
    expect($user->password)->not->toBeEmpty();
});

test('the form validates its input', function () {
    $existing = User::factory()->create();

    Livewire::test('pages::admin.user-form')
        ->set('name', '')
        ->set('email', $existing->email)
        ->set('username', 'not valid!')
        ->set('role', 'king')
        ->call('save')
        ->assertHasErrors(['name', 'email', 'username', 'role']);
});

test('a person is edited, suspended and unassigned', function () {
    $client = Client::factory()->assignedOnly()->create();
    $user = User::factory()->create();
    $user->clients()->attach($client);

    Livewire::test('pages::admin.user-form', ['user' => $user])
        ->assertSet('name', $user->name)
        ->assertSet('clientIds', [$client->getKey()])
        ->set('name', 'Renamed')
        ->set('suspended', true)
        ->set('clientIds', [])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.users.index'));

    $user->refresh();

    expect($user->name)->toBe('Renamed')
        ->and($user->isSuspended())->toBeTrue()
        ->and($user->clients()->count())->toBe(0);
});

test('an administrator cannot suspend or demote themselves', function () {
    Livewire::test('pages::admin.user-form', ['user' => $this->admin])
        ->set('role', UserRole::User->value)
        ->set('suspended', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->admin->fresh()->role)->toBe(UserRole::Admin)
        ->and($this->admin->fresh()->isSuspended())->toBeFalse();

    Livewire::test('pages::admin.users')->call('confirmDelete', $this->admin->id)->assertSet('confirmingDelete', false);
    Livewire::test('pages::admin.user-form', ['user' => $this->admin])->call('deleteUser');

    expect($this->admin->fresh())->not->toBeNull();
});

test('a person is deleted from the list and from the form', function () {
    $one = User::factory()->create();
    $two = User::factory()->create();

    Livewire::test('pages::admin.users')
        ->call('confirmDelete', $one->id)
        ->assertSet('confirmingDelete', true)
        ->assertSet('deletingName', $one->name)
        ->call('deleteUser')
        ->assertSet('confirmingDelete', false);

    Livewire::test('pages::admin.user-form', ['user' => $two])
        ->call('deleteUser')
        ->assertRedirect(route('admin.users.index'));

    expect(User::query()->whereKey([$one->id, $two->id])->count())->toBe(0);
});

test('a password link is sent from the list', function () {
    Notification::fake();
    $user = User::factory()->create();

    Livewire::test('pages::admin.users')->call('sendPasswordLink', $user->id);

    Notification::assertSentTo($user, ResetPassword::class);
});

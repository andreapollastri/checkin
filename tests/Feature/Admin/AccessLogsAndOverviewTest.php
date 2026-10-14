<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

test('the access log lists events and filters by event, person and application', function () {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $client = Client::factory()->create(['name' => 'Boogle']);

    AccessLog::record(AccessEvent::Login, $ada);
    AccessLog::record(AccessEvent::TokenIssued, $ada, $client);
    AccessLog::record(AccessEvent::Failed, email: 'intruder@example.com');

    $this->get(route('admin.access-logs.index'))->assertOk()->assertSee('Ada Lovelace')->assertSee('intruder@example.com')->assertSee('Boogle');

    $component = Livewire::test('pages::admin.access-logs');
    $rows = fn () => $component->instance()->logs->total();

    expect($rows())->toBe(3);

    $component->set('event', AccessEvent::Failed->value)->assertSee('intruder@example.com');
    expect($rows())->toBe(1);

    $component->set('event', '')->set('client', $client->getKey());
    expect($rows())->toBe(1)
        ->and($component->instance()->logs->first()->event)->toBe(AccessEvent::TokenIssued);

    $component->set('client', '')->set('user', (string) $ada->id);
    expect($rows())->toBe(2);

    $component->set('user', '')->set('search', 'intruder');
    expect($rows())->toBe(1);
});

test('the overview shows the numbers and the latest activity', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace']);
    Client::factory()->count(2)->create();
    AccessLog::record(AccessEvent::Login, $user);
    AccessLog::record(AccessEvent::Failed, email: 'x@example.com');

    $this->get(route('admin.overview'))
        ->assertOk()
        ->assertSee('Overview')
        ->assertSee('Latest activity')
        ->assertSee('Ada Lovelace')
        ->assertSee('Signed in');
});

test('the updates page explains that a local installation is not managed', function () {
    $this->get(route('admin.updates.index'))->assertOk()->assertSee('Updates are off on this installation');
});

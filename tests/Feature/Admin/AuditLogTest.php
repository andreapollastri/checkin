<?php

use App\Enums\AccessEvent;
use App\Enums\UserRole;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Livewire\Livewire;

/**
 * The audit log: what the administrators changed, by whom, and the GDPR rules.
 */
beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['email' => 'admin@example.org']);
    $this->actingAs($this->admin);
});

test('changes to people are logged with the administrator who made them', function () {
    $jane = User::factory()->create(['name' => 'Jane']);

    Livewire::test('pages::admin.user-form', ['user' => $jane])
        ->set('role', UserRole::Admin->value)
        ->set('suspended', true)
        ->call('save');

    $updated = AccessLog::query()->where('event', AccessEvent::UserUpdated)->sole();
    expect($updated->actor_id)->toBe($this->admin->id)
        ->and($updated->user_id)->toBe($jane->id)
        ->and($updated->context['changes'])->toBe(['role' => 'admin'])
        ->and(AccessLog::query()->where('event', AccessEvent::UserSuspended)->sole()->user_id)->toBe($jane->id);

    Livewire::test('pages::admin.user-form')
        ->set('name', 'Grace')
        ->set('email', 'grace@example.org')
        ->set('password', 'A-long-passw0rd-for-grace')
        ->call('save');
    expect(AccessLog::query()->where('event', AccessEvent::UserCreated)->sole()->email)->toBe('grace@example.org');
});

test('applications registered, changed and deleted are logged, never their secret', function () {
    Livewire::test('pages::admin.client-form')
        ->set('name', 'Boogle')
        ->set('redirectUris', 'https://boogle.test/auth/checkin/callback')
        ->call('save');

    $client = Client::query()->where('name', 'Boogle')->sole();
    Livewire::test('pages::admin.client-form', ['client' => $client])->call('regenerateSecret');
    Livewire::test('pages::admin.client-form', ['client' => $client])->call('deleteClient');

    expect(AccessLog::query()->whereNotNull('actor_id')->orderBy('id')->pluck('event')->map->value->all())
        ->toBe(['client_created', 'secret_regenerated', 'client_deleted'])
        ->and(AccessLog::query()->get()->pluck('context')->flatten()->filter(fn ($value) => is_string($value) && strlen($value) === 40)->all())->toBe([]);
});

test('the audit log filters administration and exports CSV', function () {
    $jane = User::factory()->create(['email' => 'jane@example.org']);
    AccessLog::record(AccessEvent::Failed, email: 'jane@example.org');
    AccessLog::action(AccessEvent::UserUpdated, $jane, context: ['changes' => ['name' => 'Jane']]);

    $page = Livewire::test('pages::admin.access-logs')->set('kind', 'admin');
    expect($page->instance()->logs->pluck('event')->map->value->all())->toBe(['user_updated']);
    $page->set('kind', 'access');
    expect($page->instance()->logs->pluck('event')->map->value->all())->toBe(['failed']);

    $this->get(route('admin.access-logs.index'))->assertOk()->assertSee('Audit log');

    $csv = $this->get(route('admin.access-logs.export', ['kind' => 'admin']))->assertOk()->streamedContent();
    expect($csv)->toContain('user_updated')->toContain('admin@example.org')->not->toContain(',failed,')
        ->and(AccessLog::query()->where('event', AccessEvent::Exported)->count())->toBe(1);
});

test('a deleted account leaves a pseudonym in the audit log', function () {
    $jane = User::factory()->create(['email' => 'jane@example.org']);
    AccessLog::record(AccessEvent::Login, $jane);
    AccessLog::record(AccessEvent::Failed, email: 'jane@example.org');

    Livewire::test('pages::admin.users')->call('confirmDelete', $jane->id)->call('deleteUser');

    expect(AccessLog::query()->where('email', 'jane@example.org')->count())->toBe(0)
        ->and(AccessLog::query()->where('event', AccessEvent::Login)->sole()->email)->toStartWith('Deleted account #')
        ->and(AccessLog::query()->where('event', AccessEvent::Login)->sole()->ip_address)->toBeNull()
        ->and(AccessLog::query()->where('event', AccessEvent::UserDeleted)->sole()->context['account'])->toStartWith('Deleted account #');
});

test('old entries are pruned and addresses can be shortened', function () {
    config(['checkin.audit.retention_days' => 30, 'checkin.audit.mask_ip' => true]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post(route('logout'));
    $old = AccessLog::record(AccessEvent::Failed, email: 'old@example.org', request: request()->duplicate(server: ['REMOTE_ADDR' => '203.0.113.77']));
    $old->forceFill(['created_at' => now()->subDays(31)])->save();
    $recent = AccessLog::record(AccessEvent::Failed, email: 'new@example.org', request: request()->duplicate(server: ['REMOTE_ADDR' => '2001:db8:abcd:12::1']));

    expect($recent->ip_address)->toBe('2001:db8:abcd::');

    $this->artisan('model:prune', ['--model' => [AccessLog::class]])->assertSuccessful();

    expect(AccessLog::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(AccessLog::query()->whereKey($recent->id)->exists())->toBeTrue();
});

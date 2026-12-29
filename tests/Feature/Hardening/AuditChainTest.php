<?php

use App\Audit\AuditChain;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use App\Notifications\AuditLogTampered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * A few entries, sealed: the log as the nightly check finds it.
 *
 * @return list<AccessLog>
 */
function sealedEntries(int $count = 5): array
{
    $user = User::factory()->create();
    $entries = [];

    foreach (range(1, $count) as $number) {
        $entries[] = AccessLog::record(AccessEvent::Login, $user, context: ['method' => 'password', 'n' => $number, 'nested' => ['b' => 2, 'a' => 1]]);
    }

    app(AuditChain::class)->seal();

    return $entries;
}

test('every entry is written with a digest and sealed to the one before', function () {
    $entries = sealedEntries(3);

    $fresh = AccessLog::query()->orderBy('id')->get();

    expect($fresh->pluck('digest')->filter())->toHaveCount(3)
        ->and($fresh->pluck('chain')->filter()->unique())->toHaveCount(3)
        ->and($fresh[0]->digest)->toBe(AuditChain::digest($fresh[0]))
        ->and($entries[0]->digest)->toBe($fresh[0]->digest);

    $report = app(AuditChain::class)->verify();

    expect($report)->toMatchArray(['entries' => 3, 'sealed' => 3, 'pending' => 0, 'altered' => [], 'broken' => [], 'unsigned' => []]);

    $this->artisan('checkin:audit')->expectsOutputToContain('The audit log is intact.')->assertSuccessful();
});

test('an entry changed in the database is found', function () {
    $entries = sealedEntries();

    // Somebody with the database makes a failed sign-in look like another person's.
    DB::table('access_logs')->where('id', $entries[2]->id)->update(['email' => 'somebody.else@example.org', 'ip_address' => '203.0.113.50']);

    expect(app(AuditChain::class)->verify()['altered'])->toBe([$entries[2]->id]);

    $this->artisan('checkin:audit')->assertFailed();
});

test('an entry removed from the database breaks the chain after it', function () {
    $entries = sealedEntries();

    DB::table('access_logs')->where('id', $entries[1]->id)->delete();

    $report = app(AuditChain::class)->verify();

    expect($report['broken'])->toBe([$entries[2]->id])->and($report['altered'])->toBe([]);
});

test('an entry written by something else has no valid digest', function () {
    sealedEntries(2);

    // No key, no digest: it is found as soon as it is there, sealed or not.
    $forged = DB::table('access_logs')->insertGetId(['event' => 'login', 'email' => 'ghost@example.org', 'created_at' => now()]);
    expect(app(AuditChain::class)->verify()['unsigned'])->toBe([$forged]);

    // A digest copied from another entry does not fit this one.
    DB::table('access_logs')->where('id', $forged)->update(['digest' => AccessLog::query()->orderBy('id')->value('digest')]);
    expect(app(AuditChain::class)->verify()['altered'])->toBe([$forged]);
});

test('the entries of an upgrade are taken as they are, once', function () {
    $old = DB::table('access_logs')->insertGetId(['event' => 'login', 'email' => 'before@example.org', 'created_at' => now()->subDay()]);

    app(AuditChain::class)->seal();

    expect(app(AuditChain::class)->verify())->toMatchArray(['entries' => 1, 'sealed' => 1, 'unsigned' => [], 'altered' => [], 'broken' => []])
        ->and(DB::table('access_logs')->where('id', $old)->value('digest'))->not->toBeNull();
});

test('a deleted account is redacted without breaking the chain', function () {
    $user = User::factory()->create();
    AccessLog::record(AccessEvent::Login, $user);
    AccessLog::record(AccessEvent::Logout, $user);
    AccessLog::record(AccessEvent::Login, User::factory()->create());
    app(AuditChain::class)->seal();

    $user->delete();

    $report = app(AuditChain::class)->verify();

    expect($report)->toMatchArray(['entries' => 3, 'redacted' => 2, 'altered' => [], 'broken' => []])
        ->and(AccessLog::query()->whereNotNull('redacted_at')->pluck('email')->unique()->all())->toBe([AccessLog::alias($user)]);
});

test('retention keeps the chain of what remains', function () {
    $user = User::factory()->create();

    $this->travelTo(now()->subDays(400));
    AccessLog::record(AccessEvent::Login, $user);
    AccessLog::record(AccessEvent::Logout, $user);
    $this->travelBack();

    AccessLog::record(AccessEvent::Login, $user);
    AccessLog::record(AccessEvent::Logout, $user);

    $this->artisan('model:prune', ['--model' => [AccessLog::class]])->assertSuccessful();

    expect(AccessLog::query()->count())->toBe(2)
        ->and(app(AuditChain::class)->verify())->toMatchArray(['entries' => 2, 'sealed' => 2, 'altered' => [], 'broken' => []]);

    // The oldest entry left is still tied to what was before it.
    DB::table('access_logs')->orderBy('id')->limit(1)->delete();
    expect(app(AuditChain::class)->verify()['broken'])->not->toBe([]);
});

test('the nightly check tells the administrators when the log does not add up', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $entries = sealedEntries(3);

    $this->artisan('checkin:audit', ['action' => 'verify', '--alert' => true])->assertSuccessful();
    Notification::assertNothingSent();

    DB::table('access_logs')->where('id', $entries[0]->id)->update(['event' => 'logout']);

    $this->artisan('checkin:audit', ['action' => 'verify', '--alert' => true])->assertFailed();
    Notification::assertSentTo($admin, AuditLogTampered::class);
});

test('every entry is handed to the log channel named, as it is written', function () {
    config(['checkin.audit.channel' => 'audit']);

    Log::shouldReceive('channel')->once()->with('audit')->andReturnSelf();
    Log::shouldReceive('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'audit'
        && $context['event'] === 'login'
        && $context['email'] === 'ada@example.org'
        && is_string($context['digest'])
        && ! array_key_exists('password', $context['context'] ?? []));

    AccessLog::record(AccessEvent::Login, User::factory()->create(['email' => 'ada@example.org']), context: ['method' => 'password', 'password' => 'never-logged']);
});

test('a log channel that fails does not get in the way of a sign-in', function () {
    config(['checkin.audit.channel' => 'a-channel-that-does-not-exist', 'logging.channels.emergency.path' => storage_path('logs/testing-emergency.log')]);

    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticated();
});

test('a browser that names itself with bytes that are not text is logged all the same', function () {
    $user = User::factory()->create();

    $this->withHeader('User-Agent', "Mozilla/5.0 \xC3\x28 \xFF\xFE broken")
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $entry = AccessLog::query()->where('event', AccessEvent::Login)->sole();

    expect(mb_check_encoding((string) $entry->user_agent, 'UTF-8'))->toBeTrue()
        ->and($entry->digest)->toBe(AuditChain::digest($entry->fresh()));

    app(AuditChain::class)->seal();
    expect(app(AuditChain::class)->verify())->toMatchArray(['altered' => [], 'broken' => [], 'unsigned' => []]);
});

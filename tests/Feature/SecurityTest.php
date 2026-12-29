<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\SecurityBlock;
use App\Models\User;
use App\Notifications\AccountLocked;
use App\Notifications\NewSignIn;
use App\Notifications\SecurityAlert;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Token;
use Livewire\Livewire;

/**
 * Brute force, the emails about sign-ins and the "this was not me" reports.
 */
function failSignIn(string $email, string $ip): void
{
    test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('login.store'), ['email' => $email, 'password' => 'wrong-password']);
}

beforeEach(function () {
    config([
        'checkin.security.account_failures' => 4,
        'checkin.security.address_failures' => 6,
        'checkin.security.lock_minutes' => 5,
    ]);
});

test('failed sign-ins from anywhere lock the account, even against the right password', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $jane = User::factory()->create(['email' => 'jane@example.org']);

    foreach (['203.0.113.1', '203.0.113.2', '198.51.100.3', '198.51.100.4'] as $ip) {
        failSignIn('jane@example.org', $ip);
    }

    $block = SecurityBlock::query()->where('kind', 'account')->sole();
    expect($block->value)->toBe('jane@example.org')
        ->and($block->level)->toBe(1)
        ->and((int) round(now()->diffInMinutes($block->blocked_until)))->toBe(5);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
        ->post(route('login.store'), ['email' => 'jane@example.org', 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    // The person hears of it with a "this was not me" link, the administrators once.
    Notification::assertSentTo($jane, AccountLocked::class);
    Notification::assertSentToTimes($admin, SecurityAlert::class, 1);
    expect(AccessLog::query()->where('event', AccessEvent::AccountLocked)->sole()->email)->toBe('jane@example.org');

    // Resetting the password stays open: it is the way back in.
    $this->post(route('password.email'), ['email' => 'jane@example.org'])->assertSessionHasNoErrors();

    // Once the lock is over, the right password works again.
    $this->travel(6)->minutes();
    $this->post(route('login.store'), ['email' => 'jane@example.org', 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($jane);
});

test('every new lock within a day lasts twice as long', function () {
    Notification::fake();
    User::factory()->create(['email' => 'jane@example.org']);

    foreach (range(1, 4) as $attempt) {
        failSignIn('jane@example.org', "203.0.113.{$attempt}");
    }
    $this->travel(6)->minutes();
    foreach (range(5, 8) as $attempt) {
        failSignIn('jane@example.org', "203.0.113.{$attempt}");
    }

    $block = SecurityBlock::query()->where('kind', 'account')->sole();
    expect($block->level)->toBe(2)
        ->and((int) round(now()->diffInMinutes($block->blocked_until)))->toBe(10);
});

test('an address that tries many accounts is blocked for all of them, until an administrator lifts it', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $jane = User::factory()->create();

    foreach (range(1, 6) as $attempt) {
        failSignIn("someone{$attempt}@example.org", '203.0.113.66');
    }

    expect(SecurityBlock::query()->where('kind', 'address')->sole()->value)->toBe('203.0.113.66');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.66'])
        ->post(route('login.store'), ['email' => $jane->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    confirmPassword();
    $this->actingAs($admin)->get(route('admin.security'))->assertOk()->assertSee('203.0.113.66');
    Livewire::test('pages::admin.security')->call('lift', SecurityBlock::query()->sole()->id);

    expect(SecurityBlock::query()->active()->count())->toBe(0)
        ->and(AccessLog::query()->where('event', AccessEvent::Unblocked)->sole()->actor_id)->toBe($admin->id);
});

test('wrong codes count like wrong passwords', function () {
    Notification::fake();
    $jane = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);

    $this->post(route('login.store'), ['email' => $jane->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

    foreach (range(1, 4) as $attempt) {
        $this->post(route('two-factor.login.store'), ['code' => '000000']);
    }

    expect(SecurityBlock::query()->where('kind', 'account')->sole()->value)->toBe($jane->email)
        ->and(AccessLog::query()->where('event', AccessEvent::TwoFactorFailed)->count())->toBe(4);
});

test('a sign-in from a new device is announced, not the first one nor a known device', function () {
    Notification::fake();
    $jane = User::factory()->create();

    $signIn = function (string $ip, string $agent) use ($jane): void {
        $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent])
            ->post(route('login.store'), ['email' => $jane->email, 'password' => 'password']);
        $this->post(route('logout'));
    };

    $signIn('203.0.113.10', 'Firefox on Linux');
    $signIn('203.0.113.11', 'Firefox on Linux');
    Notification::assertNothingSent();

    $signIn('198.51.100.7', 'Safari on iPhone');
    Notification::assertSentTo($jane, NewSignIn::class, fn (NewSignIn $notification): bool => $notification->entry->ip_address === '198.51.100.7');
    expect(AccessLog::query()->where('event', AccessEvent::NewDevice)->count())->toBe(1);
});

test('"this was not me" signs the account out everywhere and sends a new password link', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $jane = User::factory()->create();
    $client = Client::factory()->create();
    $token = Token::query()->forceCreate(['id' => 'token-1', 'user_id' => $jane->id, 'client_id' => $client->getKey(), 'scopes' => [], 'revoked' => false, 'expires_at' => now()->addHour()]);
    $entry = AccessLog::record(AccessEvent::NewDevice, $jane);

    $this->get(route('security.report', ['log' => $entry->id]))->assertForbidden();

    $url = $entry->reportUrl();
    $this->get($url)->assertOk()->assertSee('This was not me: secure my account');
    $this->post($url)->assertOk()->assertSee('Your account is safe again');

    expect($entry->fresh()->reported_at)->not->toBeNull()
        ->and($token->fresh()->revoked)->toBeTrue()
        ->and(AccessLog::query()->where('event', AccessEvent::Reported)->count())->toBe(1);
    Notification::assertSentTo($jane, ResetPassword::class);
    Notification::assertSentTo($admin, SecurityAlert::class);

    // A second click does nothing more.
    $this->post($url)->assertOk();
    expect(AccessLog::query()->where('event', AccessEvent::Reported)->count())->toBe(1);
});

test('the security page lists recent activity with "not me"', function () {
    $jane = User::factory()->create();
    $entry = AccessLog::record(AccessEvent::Login, $jane, context: ['method' => 'password']);

    $this->actingAs($jane);
    Livewire::test('pages::settings.security')
        ->assertSee('Recent activity')
        ->call('report', $entry->id)
        ->assertRedirectContains('/security/report/'.$entry->id);
});

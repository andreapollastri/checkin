<?php

use App\Auth\AuthenticationMethods;
use App\Enums\AccessEvent;
use App\Enums\SocialProvider;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\AccountChanged;
use App\Security\AccountSessions;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Passkeys\Passkeys;
use Laravel\Passport\Token;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Livewire\Livewire;

/**
 * An access token and its refresh token, as an application holds them after a sign-in.
 */
function tokenFor(User $user): Token
{
    $client = Client::factory()->create();

    $token = Token::query()->forceCreate([
        'id' => bin2hex(random_bytes(20)),
        'user_id' => $user->id,
        'client_id' => $client->getKey(),
        'scopes' => ['openid'],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    DB::table('oauth_refresh_tokens')->insert(['id' => bin2hex(random_bytes(20)), 'access_token_id' => $token->id, 'revoked' => false, 'expires_at' => now()->addDays(14)]);

    return $token;
}

test('a suspended account does not sign in, even with the right password', function () {
    $user = User::factory()->suspended()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Your account is suspended. Contact an administrator.']);

    $this->assertGuest();
    expect(AccessLog::query()->where('event', AccessEvent::Failed)->sole()->context)->toBe(['reason' => 'suspended'])
        ->and(AccessLog::query()->where('event', AccessEvent::Login)->exists())->toBeFalse();
});

test('a wrong password tells nothing about a suspension', function () {
    $user = User::factory()->suspended()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
});

test('a session of an account that gets suspended ends at its next request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['suspended_at' => now()])->save();

    $this->get(route('dashboard'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('a suspended account does not get past the second step either', function () {
    $user = User::factory()->suspended()->create();
    $user->passkeys()->create(['name' => 'Key', 'credential_id' => 'cred', 'credential' => ['id' => 'cred']]);

    $this->withSession(['login.id' => $user->id])
        ->getJson(route('two-factor.passkey.options'))
        ->assertStatus(409);
});

test('a suspended account does not sign in with Google', function () {
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);

    $user = User::factory()->suspended()->create();
    SocialAccount::query()->create(['user_id' => $user->id, 'provider' => SocialProvider::Google, 'provider_id' => 'g-1', 'email' => $user->email]);

    $identity = (new Laravel\Socialite\Two\User)->setRaw(['email_verified' => true])->map(['id' => 'g-1', 'email' => $user->email, 'name' => $user->name]);
    $driver = Mockery::mock(GoogleProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($identity);
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    $this->get('/auth/google/callback?code=abc&state=xyz')->assertRedirect(route('login'))->assertSessionHas('social.error');
    $this->assertGuest();
});

test('suspending a person signs them out everywhere, at once', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['remember_token' => 'the-old-token']);
    $token = tokenFor($user);

    $this->actingAs($admin);

    Livewire::test('pages::admin.user-form', ['user' => $user])->set('suspended', true)->call('save')->assertHasNoErrors();

    $user->refresh();

    expect($token->fresh()->revoked)->toBeTrue()
        ->and(DB::table('oauth_refresh_tokens')->where('access_token_id', $token->id)->value('revoked'))->toBeTruthy()
        ->and($user->remember_token)->not->toBe('the-old-token')
        ->and($user->sessions_invalidated_at)->not->toBeNull()
        ->and(AccessLog::query()->where('event', AccessEvent::SessionsRevoked)->sole()->context)->toBe(['reason' => 'suspended']);
});

test('a password chosen by an administrator signs the person out and tells them', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $token = tokenFor($user);

    $this->actingAs($admin);

    Livewire::test('pages::admin.user-form', ['user' => $user])->set('password', 'a-brand-new-password')->call('save')->assertHasNoErrors();

    expect($token->fresh()->revoked)->toBeTrue()
        ->and($user->fresh()->sessions_invalidated_at)->not->toBeNull();

    Notification::assertSentTo($user, AccountChanged::class, fn (AccountChanged $notice): bool => $notice->kind === AccountChanged::PASSWORD && $notice->byAdministrator);
});

test('a session older than the last sign-out-everywhere is closed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession([AuthenticationMethods::TIME => now()->subMinutes(10)->getTimestamp()]);
    $this->get(route('dashboard'))->assertOk();

    app(AccountSessions::class)->revoke($user);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a session opened after it goes on', function () {
    $user = User::factory()->create();
    app(AccountSessions::class)->revoke($user);

    $this->travel(1)->minutes();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
    $this->get(route('dashboard'))->assertOk();
});

test('a session does not outlive CHECKIN_SESSION_MAX_HOURS, however busy', function () {
    config(['checkin.security.session_max_hours' => 12]);
    $user = User::factory()->create();

    $this->actingAs($user)->withSession([AuthenticationMethods::TIME => now()->subHours(11)->getTimestamp()]);
    $this->get(route('dashboard'))->assertOk();

    $this->travel(2)->hours();

    $this->get(route('dashboard'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();

    // 0 leaves only the idle time of the session.
    config(['checkin.security.session_max_hours' => 0]);
    $this->actingAs($user)->withSession([AuthenticationMethods::TIME => now()->subDays(3)->getTimestamp()]);
    $this->get(route('dashboard'))->assertOk();
});

test('a session ends when the password changes somewhere else', function () {
    $user = User::factory()->create();

    // This browser signed in with the password as it was.
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->get(route('dashboard'))->assertOk();

    // Somewhere else, the password is changed. (A new request reads the account again: in a test
    // the guard would still hold the one of the request before.)
    $user->forceFill(['password' => 'another-password-entirely'])->save();
    auth()->forgetGuards();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('"remember me" lasts CHECKIN_REMEMBER_DAYS, not four hundred', function () {
    config(['checkin.security.remember_days' => 14]);
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

    $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeLessThanOrEqual(now()->addDays(14)->addMinute()->getTimestamp())
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(13)->getTimestamp());
});

test('a new password from the link signs the account out everywhere', function () {
    Notification::fake();
    $user = User::factory()->create(['last_login_at' => now()->subDay(), 'remember_token' => 'the-old-token']);
    $token = tokenFor($user);

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $this->post(route('password.update'), ['token' => $notification->token, 'email' => $user->email, 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
            ->assertSessionHasNoErrors();

        return true;
    });

    $user->refresh();

    expect($token->fresh()->revoked)->toBeTrue()
        ->and($user->remember_token)->not->toBe('the-old-token')
        ->and($user->sessions_invalidated_at)->not->toBeNull();

    Notification::assertSentTo($user, AccountChanged::class);
});

test('"forgot your password?" answers the same for an address without an account', function () {
    $user = User::factory()->create();

    $known = $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email]);
    $unknown = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.org']);

    $known->assertSessionHasNoErrors()->assertSessionHas('status', trans(Password::RESET_LINK_SENT));
    $unknown->assertSessionHasNoErrors()->assertSessionHas('status', trans(Password::RESET_LINK_SENT));

    expect($unknown->getStatusCode())->toBe($known->getStatusCode())
        ->and($unknown->headers->get('Location'))->toBe($known->headers->get('Location'));
});

test('the forms that send email answer a few times a minute per address', function () {
    foreach (range(1, 6) as $attempt) {
        $this->post(route('password.email'), ['email' => "someone{$attempt}@example.org"])->assertSessionHasNoErrors();
    }

    $this->post(route('password.email'), ['email' => 'someone7@example.org'])->assertSessionHasErrors('email');
    $this->postJson(route('password.email'), ['email' => 'someone8@example.org'])->assertStatus(429);

    // Another address is not held back.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post(route('password.email'), ['email' => 'else@example.org'])->assertSessionHasNoErrors();
});

test('signing in at the keyboard is the confirmation the administration asks for; a remembered session is not', function () {
    $admin = User::factory()->admin()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
    $this->get(route('admin.overview'))->assertOk();

    // Half an hour later the administration asks again.
    $this->travel(31)->minutes();
    $this->get(route('admin.overview'))->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password']);
    $this->get(route('admin.overview'))->assertOk();
});

test('a session that never confirmed the password does not open the administration', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.users.index'))->assertRedirect(route('password.confirm'));

    config(['checkin.security.admin_confirm_minutes' => 30]);
    $this->getJson(route('admin.updates.status'))->assertStatus(423);
});

test('a suspended account does not sign in with a passkey', function () {
    $suspended = User::factory()->suspended()->create();
    $active = User::factory()->create();

    $refused = $suspended->passkeys()->create(['name' => 'Key', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']]);
    $allowed = $active->passkeys()->create(['name' => 'Key', 'credential_id' => 'cred-2', 'credential' => ['id' => 'cred-2']]);

    expect(Passkeys::allowsLogin(request(), $refused))->toBeFalse()
        ->and(Passkeys::allowsLogin(request(), $allowed))->toBeTrue();
});

test('a page of the administration left open stops working for somebody who is no longer an administrator', function () {
    $admin = User::factory()->admin()->create();
    $victim = User::factory()->create();
    confirmPassword();

    // The page is opened while the person is an administrator…
    $html = (string) $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->getContent();

    preg_match('/wire:snapshot="([^"]+)"/', $html, $snapshot);
    preg_match('/data-update-uri="([^"]+)"/', $html, $uri);

    $act = fn () => $this->postJson($uri[1], [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => html_entity_decode($snapshot[1], ENT_QUOTES),
            'updates' => (object) [],
            'calls' => [['path' => '', 'method' => 'confirmDelete', 'params' => [$victim->id]]],
        ]],
    ], ['X-Livewire' => '1']);

    // …and used after they were demoted: Livewire's own address asks for the role again.
    $admin->forceFill(['role' => 'user'])->save();
    auth()->forgetGuards();
    $this->actingAs($admin->fresh());

    $act()->assertForbidden();

    // The same request, from somebody who still is one, goes through.
    $admin->forceFill(['role' => 'admin'])->save();
    auth()->forgetGuards();
    $this->actingAs($admin->fresh());

    $act()->assertOk();
});

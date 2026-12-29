<?php

use App\Enums\AccessEvent;
use App\Mail\SignInCode;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\SecurityBlock;
use App\Models\User;
use App\Notifications\AccountChanged;
use App\Notifications\SecurityAlert;
use App\Security\Posture;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Token;
use Livewire\Livewire;

test('changing the address of an account takes the password, tells the old address and asks the new one to confirm', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ada@example.org']);
    $this->actingAs($user);

    // A session left open is not enough.
    Livewire::test('pages::settings.profile')
        ->set('email', 'Somebody.Else@Example.org')
        ->call('updateProfileInformation')
        ->assertHasErrors('current_password');

    Livewire::test('pages::settings.profile')
        ->set('email', 'somebody.else@example.org')
        ->set('current_password', 'not-the-password')
        ->call('updateProfileInformation')
        ->assertHasErrors('current_password');

    expect($user->fresh()->email)->toBe('ada@example.org');
    Notification::assertNothingSent();

    Livewire::test('pages::settings.profile')
        ->set('email', 'Ada.Lovelace@Example.org')
        ->set('current_password', 'password')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->email)->toBe('ada.lovelace@example.org')
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and(AccessLog::query()->where('event', AccessEvent::EmailChanged)->sole()->context)->toBe(['from' => 'ada@example.org']);

    Notification::assertSentOnDemand(AccountChanged::class, fn (AccountChanged $notice, array $channels, object $notifiable): bool => $notice->kind === AccountChanged::EMAIL
        && $notice->detail === 'ada.lovelace@example.org'
        && array_key_first($notifiable->routes['mail']) === 'ada@example.org');
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('changing the name alone asks for nothing more', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')->set('name', 'Ada Lovelace')->call('updateProfileInformation')->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Ada Lovelace')
        ->and($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(AccessLog::query()->where('event', AccessEvent::ProfileUpdated)->exists())->toBeTrue();
});

test('nobody makes themselves an administrator through a form', function () {
    $user = User::factory()->create();

    $user->fill(['name' => 'Mallory', 'role' => 'admin'])->save();
    expect($user->fresh()->isAdmin())->toBeFalse();

    config(['checkin.registration' => true]);
    $this->post(route('register.store'), ['name' => 'Mallory', 'email' => 'Mallory@Example.org', 'password' => 'password', 'password_confirmation' => 'password', 'role' => 'admin']);

    $registered = User::query()->where('email', 'mallory@example.org')->first();
    expect($registered)->not->toBeNull()->and($registered->isAdmin())->toBeFalse();
});

test('a person downloads what Checkin holds about them, without the secrets', function () {
    $user = User::factory()->withTwoFactor()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.org']);
    $client = Client::factory()->create(['name' => 'Wiki', 'default_roles' => ['member']]);
    $user->passkeys()->create(['name' => 'MacBook', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1', 'publicKey' => 'key-material']]);
    AccessLog::record(AccessEvent::Login, $user, $client);
    AccessLog::record(AccessEvent::Login, User::factory()->create(['email' => 'someone.else@example.org']));

    // It is asked for with the password confirmed.
    $this->actingAs($user)->get(route('profile.export'))->assertRedirect(route('password.confirm'));

    confirmPassword();
    $response = $this->get(route('profile.export'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect((string) $response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('ada-lovelace-checkin-data-');

    $data = $response->json();

    expect($data['account'])->toMatchArray(['subject' => $user->uuid, 'email' => 'ada@example.org', 'role' => 'user'])
        ->and($data['second_factors'])->toMatchArray(['authenticator_app' => true, 'codes_by_email' => false])
        ->and($data['second_factors']['passkeys'][0]['name'])->toBe('MacBook')
        ->and($data['applications'])->toBe([['name' => 'Wiki', 'roles' => ['member']]])
        ->and($data['activity'])->toHaveCount(1)
        ->and($data['activity'][0])->toMatchArray(['event' => 'login', 'application' => 'Wiki']);

    $raw = (string) $response->getContent();

    expect($raw)->not->toContain($user->password)
        ->not->toContain('key-material')
        ->not->toContain('recovery-code-1')
        ->not->toContain('someone.else@example.org')
        ->and(AccessLog::query()->where('event', AccessEvent::DataExported)->sole()->user_id)->toBe($user->id);
});

test('the only administrator cannot delete their own account', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');
    expect($admin->fresh())->not->toBeNull();

    User::factory()->admin()->suspended()->create();
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');

    User::factory()->admin()->create();
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    expect($admin->fresh())->toBeNull();
});

test('a deleted account leaves its tokens revoked, no password link, and one line saying it was deleted', function () {
    $user = User::factory()->create(['email' => 'ada@example.org']);
    $token = tokenForAccount($user);
    DB::table('password_reset_tokens')->insert(['email' => 'ada@example.org', 'token' => 'hash', 'created_at' => now()]);
    $this->actingAs($user);

    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();

    $entry = AccessLog::query()->where('event', AccessEvent::AccountDeleted)->sole();

    expect($token->fresh()->revoked)->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', 'ada@example.org')->exists())->toBeFalse()
        ->and($entry->user_id)->toBeNull()
        ->and($entry->context)->toMatchArray(['by' => 'self'])
        ->and($entry->context['account'])->toStartWith('Deleted account #')
        ->and(AccessLog::query()->where('email', 'ada@example.org')->exists())->toBeFalse();
});

function tokenForAccount(User $user): Token
{
    return Token::query()->forceCreate([
        'id' => bin2hex(random_bytes(20)),
        'user_id' => $user->id,
        'client_id' => Client::factory()->create()->getKey(),
        'scopes' => ['openid'],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);
}

test('an administrator resets the second factors of somebody who lost them', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $user = User::factory()->withTwoFactor()->create(['email_two_factor_at' => now()]);
    $user->passkeys()->create(['name' => 'Lost phone', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']]);
    $this->actingAs($admin);

    Livewire::test('pages::admin.user-form', ['user' => $user])->call('resetSecondFactors')->assertHasNoErrors();

    $user->refresh();

    expect($user->hasSecondFactor())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->sessions_invalidated_at)->not->toBeNull();

    $entry = AccessLog::query()->where('event', AccessEvent::SecondFactorsReset)->sole();
    expect($entry->actor_id)->toBe($admin->id)->and($entry->user_id)->toBe($user->id)->and($entry->context['removed'])->toMatchArray(['app' => true, 'passkeys' => 1, 'email' => true]);

    Notification::assertSentTo($user, AccountChanged::class, fn (AccountChanged $notice): bool => $notice->kind === AccountChanged::SECOND_FACTORS_RESET);

    // Not one's own: that is what Settings → Security is for.
    $admin->forceFill(['email_two_factor_at' => now()])->save();
    Livewire::test('pages::admin.user-form', ['user' => $admin])->call('resetSecondFactors');
    expect($admin->fresh()->usesEmailCodes())->toBeTrue();
});

test('the other administrators hear of a new one', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $user = User::factory()->create(['name' => 'Grace Hopper']);
    $this->actingAs($admin);

    Livewire::test('pages::admin.user-form', ['user' => $user])->set('role', 'admin')->call('save')->assertHasNoErrors();

    expect($user->fresh()->isAdmin())->toBeTrue();
    Notification::assertSentTo($other, SecurityAlert::class, fn (SecurityAlert $alert): bool => str_contains((string) $alert->headline, 'Grace Hopper'));
    Notification::assertNotSentTo($user, SecurityAlert::class);
});

test('the export of the audit log cannot run a formula in a spreadsheet', function () {
    confirmPassword();
    $this->actingAs(User::factory()->admin()->create());

    AccessLog::record(AccessEvent::Failed, email: '=HYPERLINK("https://evil.example","click")');
    $this->withHeader('User-Agent', '@SUM(1+1)*cmd|\' /C calc\'!A0');
    AccessLog::record(AccessEvent::Failed, email: 'plain@example.org', request: Request::create('/', 'GET', server: ['HTTP_USER_AGENT' => '+cmd|\' /C calc\'!A0']));

    $csv = $this->get(route('admin.access-logs.export'))->assertOk()->streamedContent();

    expect($csv)->toContain("\"'=HYPERLINK(")
        ->toContain("'+cmd|")
        ->not->toContain("\n=HYPERLINK")
        ->not->toContain(',=HYPERLINK')
        ->not->toContain(',+cmd');
});

test('the list of people is sorted only by the columns it offers', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::withQueryParams(['sortBy' => 'password'])->test('pages::admin.users')->assertOk()->assertHasNoErrors();
    Livewire::withQueryParams(['sortBy' => 'two_factor_secret; drop table users'])->test('pages::admin.users')->assertOk();

    expect(User::query()->count())->toBe(1);
});

test('what an administrator asks of the updater is in the audit log', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.updates')->call('setChannel', 'beta')->call('toggleAutomatic');

    expect(AccessLog::query()->where('event', AccessEvent::UpdateSettingsChanged)->count())->toBe(2)
        ->and(AccessLog::query()->where('event', AccessEvent::UpdateSettingsChanged)->oldest('id')->first()->context)->toBe(['channel' => 'beta']);
});

test('the configuration is read as an auditor would', function () {
    config(['app.debug' => true, 'checkin.security.require_second_factor' => 'none', 'session.encrypt' => false]);
    $this->app->detectEnvironment(fn () => 'production');
    User::factory()->admin()->create();

    $findings = collect(app(Posture::class)->findings())->keyBy('title');

    expect($findings['Debug mode is on']['level'])->toBe('critical')
        ->and($findings['A second factor is required of nobody']['level'])->toBe('warning')
        ->and($findings['Sessions are not encrypted where they are stored']['level'])->toBe('warning')
        ->and($findings->has('1 administrator(s) without a second factor'))->toBeTrue();

    // A deploy script stops on anything critical.
    $this->artisan('checkin:security-check')->assertFailed();

    config(['app.debug' => false]);
    $this->artisan('checkin:security-check')->assertSuccessful();
    $this->artisan('checkin:security-check', ['--json' => true])->assertSuccessful();
});

test('administrators see the configuration findings on the security page', function () {
    confirmPassword();
    config(['checkin.security.require_second_factor' => 'none']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.security'))
        ->assertOk()
        ->assertSee('Configuration')
        ->assertSee('A second factor is required of nobody')
        // Something to fix is in sight from the start.
        ->assertSee('data-open="1"', false)
        ->assertDontSee('toggle-posture');
});

test('with nothing to fix the notes wait behind a button', function () {
    confirmPassword();
    config(['checkin.security.require_second_factor' => 'admins']);
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $response = $this->actingAs($admin)->get(route('admin.security'))->assertOk();

    // Whatever this environment says, only what is serious opens the list by itself.
    $serious = collect(app(Posture::class)->findings())->where('level', '!=', Posture::NOTE)->isNotEmpty();

    $response->assertSee('data-open="'.($serious ? '1' : '0').'"', false)
        ->assertSee('A second factor is required of administrators only');

    if (! $serious) {
        $response->assertSee('nothing to fix')->assertSee('data-test="toggle-posture"', false);
    }
});

test('accounts that never confirmed their address are deleted when a retention is set', function () {
    $stale = User::factory()->unverified()->create(['created_at' => now()->subDays(40)]);
    $recent = User::factory()->unverified()->create(['created_at' => now()->subDays(2)]);
    $verified = User::factory()->create(['created_at' => now()->subDays(400)]);
    $admin = User::factory()->admin()->unverified()->create(['created_at' => now()->subDays(400)]);
    $active = User::factory()->unverified()->create(['created_at' => now()->subDays(40), 'last_login_at' => now()->subDays(39)]);

    // Kept by default.
    $this->artisan('checkin:prune-accounts')->assertSuccessful();
    expect(User::query()->count())->toBe(5);

    config(['checkin.retention.unverified_days' => 30]);

    $this->artisan('checkin:prune-accounts', ['--dry-run' => true])->expectsOutputToContain('1 accounts would be deleted')->assertSuccessful();
    expect(User::query()->count())->toBe(5);

    $this->artisan('checkin:prune-accounts')->assertSuccessful();

    expect($stale->fresh())->toBeNull()
        ->and($recent->fresh())->not->toBeNull()
        ->and($verified->fresh())->not->toBeNull()
        ->and($admin->fresh())->not->toBeNull()
        ->and($active->fresh())->not->toBeNull()
        ->and(AccessLog::query()->where('event', AccessEvent::AccountDeleted)->sole()->context)->toMatchArray(['by' => 'retention']);
});

test('locks and blocks that ended long ago are forgotten', function () {
    SecurityBlock::query()->create(['kind' => 'account', 'value' => 'old@example.org', 'blocked_until' => now()->subDays(45)]);
    SecurityBlock::query()->create(['kind' => 'address', 'value' => '203.0.113.1', 'blocked_until' => now()->subDays(3)]);

    $this->artisan('model:prune', ['--model' => [SecurityBlock::class]])->assertSuccessful();

    expect(SecurityBlock::query()->pluck('value')->all())->toBe(['203.0.113.1']);
});

test('the code by email is not in the subject of the message', function () {
    $mail = new SignInCode('123456', 10);

    expect($mail->envelope()->subject)->not->toContain('123456');
    $mail->assertSeeInHtml('123456');
});

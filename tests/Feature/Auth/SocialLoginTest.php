<?php

use App\Enums\AccessEvent;
use App\Enums\SocialProvider;
use App\Models\AccessLog;
use App\Models\SocialAccount;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\RedirectResponse;

beforeEach(function () {
    foreach (SocialProvider::cases() as $provider) {
        config([
            "services.{$provider->value}.client_id" => "{$provider->value}-id",
            "services.{$provider->value}.client_secret" => "{$provider->value}-secret",
        ]);
    }
});

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $raw
 */
function socialIdentity(array $attributes = [], array $raw = []): SocialiteUser
{
    return (new SocialiteUser)->setRaw($raw)->map($attributes + [
        'id' => '1234567890',
        'name' => 'Ada Lovelace',
        'nickname' => 'ada',
        'email' => 'ada@example.com',
        'avatar' => 'https://example.com/ada.png',
    ]);
}

function fakeSocialite(SocialiteUser|Throwable $identity): void
{
    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('redirectUrl')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://provider.test/authorize'));

    $identity instanceof Throwable
        ? $provider->shouldReceive('user')->andThrow($identity)
        : $provider->shouldReceive('user')->andReturn($identity);

    Socialite::shouldReceive('driver')->andReturn($provider);
}

function connectIdentity(User $user, SocialProvider $provider, string $id = '1234567890'): SocialAccount
{
    return $user->socialAccounts()->create(['provider' => $provider, 'provider_id' => $id, 'email' => $user->email]);
}

test('the login page shows only the configured providers', function () {
    config(['services.microsoft.client_secret' => null]);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('data-test="social-login-google"', false)
        ->assertSee('data-test="social-login-github"', false)
        ->assertDontSee('data-test="social-login-microsoft"', false);
});

test('the login page draws one separator before the e-mail form, with or without providers', function () {
    expect(substr_count($this->get(route('login'))->assertOk()->getContent(), 'Or continue with email'))->toBe(1);

    foreach (SocialProvider::cases() as $provider) {
        config(["services.{$provider->value}.client_id" => null]);
    }

    expect(substr_count($this->get(route('login'))->assertOk()->getContent(), 'Or continue with email'))->toBe(1);
});

test('without credentials the providers are invisible and unreachable', function () {
    foreach (SocialProvider::cases() as $provider) {
        config(["services.{$provider->value}.client_id" => null]);
    }

    $this->get(route('login'))->assertOk()->assertDontSee('social-login-', false);
    $this->get('/auth/google/redirect')->assertNotFound();
    $this->get('/auth/google/callback')->assertNotFound();
});

test('an unknown provider is not found', function () {
    $this->get('/auth/facebook/redirect')->assertNotFound();
});

test('a guest is sent to the provider', function () {
    fakeSocialite(socialIdentity());

    $this->get(route('social.redirect', 'github'))->assertRedirect('https://provider.test/authorize');
});

test('a connected identity signs the person in', function () {
    $user = User::factory()->create();
    $account = connectIdentity($user, SocialProvider::Google);
    fakeSocialite(socialIdentity(['name' => 'Ada L.']));

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($account->fresh())
        ->last_used_at->not->toBeNull()
        ->name->toBe('Ada L.');

    $login = AccessLog::query()->where('event', AccessEvent::Login)->where('user_id', $user->id)->sole();
    expect($login->context['method'])->toBe('google');
});

test('the person goes back where they were heading, e.g. an application', function () {
    $user = User::factory()->create();
    connectIdentity($user, SocialProvider::GitHub);
    fakeSocialite(socialIdentity());

    $this->withSession(['url.intended' => 'https://checkin.test/oauth/authorize?client_id=abc'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect('https://checkin.test/oauth/authorize?client_id=abc');
});

test('two-factor authentication still applies', function () {
    $user = User::factory()->withTwoFactor()->create();
    connectIdentity($user, SocialProvider::Microsoft);
    fakeSocialite(socialIdentity());

    $this->get(route('social.callback', 'microsoft'))
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id);

    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(AccessLog::query()->where('event', AccessEvent::Login)->sole()->context['method'])->toBe('microsoft');
});

test('an identity connected to nobody does not sign in, nor create an account', function () {
    User::factory()->create(['email' => 'ada@example.com']);
    fakeSocialite(socialIdentity());

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('social.error');

    $this->assertGuest();
    expect(User::query()->count())->toBe(1)
        ->and(SocialAccount::query()->count())->toBe(0);

    $failed = AccessLog::query()->where('event', AccessEvent::Failed)->sole();
    expect($failed->email)->toBe('ada@example.com')
        ->and($failed->context)->toBe(['method' => 'google', 'reason' => 'not_connected']);
});

test('with link by e-mail, a verified Google address connects the matching account', function () {
    config(['checkin.social.link_by_email' => true]);
    $user = User::factory()->create(['email' => 'ada@example.com']);
    fakeSocialite(socialIdentity(['email' => 'Ada@Example.com'], ['email_verified' => true]));

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->socialAccounts()->sole()->provider)->toBe(SocialProvider::Google)
        ->and(AccessLog::query()->where('event', AccessEvent::SocialConnected)->sole()->context)->toBe(['provider' => 'google', 'by' => 'email']);
});

test('link by e-mail ignores unverified Google addresses and every Microsoft address', function (string $provider, array $raw) {
    config(['checkin.social.link_by_email' => true]);
    User::factory()->create(['email' => 'ada@example.com']);
    fakeSocialite(socialIdentity([], $raw));

    $this->get(route('social.callback', $provider))->assertRedirect(route('login'));

    $this->assertGuest();
    expect(SocialAccount::query()->count())->toBe(0);
})->with([
    'unverified Google' => ['google', ['email_verified' => false]],
    'Microsoft' => ['microsoft', []],
]);

test('a person connects a provider from security settings', function () {
    $user = User::factory()->create();
    fakeSocialite(socialIdentity(['email' => 'ada@users.noreply.github.com']));

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('social.link', 'github'))
        ->assertRedirect('https://provider.test/authorize');

    $this->get(route('social.callback', 'github'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('social.status');

    $account = $user->socialAccounts()->sole();
    expect($account->provider)->toBe(SocialProvider::GitHub)
        ->and($account->provider_id)->toBe('1234567890')
        ->and($account->email)->toBe('ada@users.noreply.github.com')
        ->and(AccessLog::query()->where('event', AccessEvent::SocialConnected)->where('user_id', $user->id)->exists())->toBeTrue();
});

test('connecting a provider requires the password to be confirmed', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('social.link', 'github'))
        ->assertRedirect(route('password.confirm'));
});

test('an identity connected to someone else cannot be connected again', function () {
    $owner = User::factory()->create();
    connectIdentity($owner, SocialProvider::GitHub);
    $other = User::factory()->create();
    fakeSocialite(socialIdentity());

    $this->actingAs($other)->withSession(['social.linking' => 'github'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('social.error');

    expect($other->socialAccounts()->count())->toBe(0)
        ->and(SocialAccount::query()->sole()->user_id)->toBe($owner->id);
});

test('a person disconnects a provider', function () {
    $user = User::factory()->create();
    connectIdentity($user, SocialProvider::Google);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test('pages::settings.security')
        ->assertSee('Connected accounts')
        ->call('disconnectSocialAccount', 'google');

    expect($user->socialAccounts()->count())->toBe(0)
        ->and(AccessLog::query()->where('event', AccessEvent::SocialDisconnected)->where('user_id', $user->id)->exists())->toBeTrue();
});

test('an administrator disconnects a provider from a person', function () {
    $user = User::factory()->create();
    $account = connectIdentity($user, SocialProvider::Microsoft);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.user-form', ['user' => $user])
        ->assertSee('Connected accounts')
        ->call('disconnectSocialAccount', $account->id);

    expect($user->socialAccounts()->count())->toBe(0);
});

test('a cancelled or expired round trip returns to the login page', function (array $query, Throwable $failure) {
    fakeSocialite($failure);

    $this->get(route('social.callback', ['provider' => 'google'] + $query))
        ->assertRedirect(route('login'))
        ->assertSessionHas('social.error');

    $this->assertGuest();
})->with([
    'cancelled' => [['error' => 'access_denied'], new RuntimeException('not reached')],
    'expired state' => [[], new InvalidStateException],
]);

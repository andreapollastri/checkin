<?php

use App\Auth\AuthenticationMethods;
use App\Enums\AccessEvent;
use App\Enums\SocialProvider;
use App\Mail\SignInCode;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\RedirectResponse;

function withPasskey(User $user, string $credentialId = 'Y3JlZGVudGlhbC1qYW5l'): User
{
    $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => $credentialId, 'credential' => ['publicKey' => 'x']]);

    return $user;
}

test('a password is followed by a passkey of the same account', function () {
    $jane = withPasskey(User::factory()->create());
    withPasskey(User::factory()->create(), 'Y3JlZGVudGlhbC1qb2hu');

    $this->post(route('login.store'), ['email' => $jane->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->get(route('two-factor.login'))->assertOk()->assertViewHas('methods', ['passkey'])->assertSee('Use a passkey or a security key');

    $options = $this->getJson(route('two-factor.passkey.options'))->assertOk()->json('options');
    expect(array_column($options['allowCredentials'], 'id'))->toBe(['Y3JlZGVudGlhbC1qYW5l']);

    $this->postJson(route('two-factor.passkey'), ['credential' => ['id' => 'bm9wZQ', 'rawId' => 'bm9wZQ', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'e30', 'authenticatorData' => 'AA', 'signature' => 'AA']]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('credential');
    $this->assertGuest();
});

test('the passkey step needs the password first', function () {
    $this->getJson(route('two-factor.passkey.options'))->assertStatus(409);
});

test('codes by email are switched on with a code and then asked after the password', function () {
    Mail::fake();
    $jane = User::factory()->create(['email' => 'jane@example.org']);

    $this->actingAs($jane);
    Livewire::test('pages::settings.security')
        ->call('sendEmailCode')
        ->assertSet('emailCodePending', true)
        ->set('emailCode', '000000')
        ->call('enableEmailCodes')
        ->assertHasErrors('emailCode')
        ->set('emailCode', Mail::sent(SignInCode::class)->last()->code)
        ->call('enableEmailCodes')
        ->assertSet('emailCodesEnabled', true);
    expect($jane->fresh()->usesEmailCodes())->toBeTrue();
    $this->post(route('logout'));

    $this->post(route('login.store'), ['email' => 'jane@example.org', 'password' => 'password'])->assertRedirect(route('email-code.show'));
    $this->get(route('email-code.show'))->assertOk()->assertSee('j•••@example.org');

    $this->post(route('email-code.store'), ['code' => 'nope'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->last()->code])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($jane);

    // The sign-in used two factors: the ID tokens will say so.
    expect(session(AuthenticationMethods::SESSION))->toBe(['pwd', 'otp', 'mfa'])
        ->and(AccessLog::query()->where('event', AccessEvent::EmailCodesEnabled)->count())->toBe(1)
        ->and(AccessLog::query()->where('event', AccessEvent::TwoFactorFailed)->sole()->context)->toBe(['method' => 'email']);
});

test('the authenticator app step offers the code by email too', function () {
    Mail::fake();
    $jane = User::factory()->withTwoFactor()->create(['email' => 'jane@example.org', 'email_two_factor_at' => now()]);

    $this->post(route('login.store'), ['email' => 'jane@example.org', 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->get(route('two-factor.login'))->assertViewHas('methods', ['app', 'email'])->assertSee('Send me a code by email instead');

    $this->post(route('email-code.resend'))->assertRedirect(route('email-code.show'));
    $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->sole()->code])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($jane);
});

test('google, github and microsoft hand over to the same second step', function () {
    Mail::fake();
    config(['services.github.client_id' => 'github-id', 'services.github.client_secret' => 'github-secret']);
    $jane = User::factory()->create(['email_two_factor_at' => now()]);
    $jane->socialAccounts()->create(['provider' => SocialProvider::GitHub, 'provider_id' => '42', 'email' => $jane->email]);

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('redirectUrl')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://provider.test/authorize'));
    $provider->shouldReceive('user')->andReturn((new SocialiteUser)->setRaw([])->map(['id' => '42', 'name' => 'Jane', 'email' => $jane->email]));
    Socialite::shouldReceive('driver')->andReturn($provider);

    $this->get(route('social.callback', 'github'))->assertRedirect(route('email-code.show'));
    $this->assertGuest();

    $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->sole()->code])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($jane);
    expect(session(AuthenticationMethods::SESSION))->toBe(['fed', 'otp', 'mfa']);
});

test('a required second factor keeps the person in Settings until they add one', function () {
    config(['checkin.security.require_second_factor' => 'admins']);
    $admin = User::factory()->admin()->create();
    $client = Client::factory()->create();

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    $this->get('/oauth/authorize?'.http_build_query(['client_id' => $client->getKey(), 'response_type' => 'code']))->assertRedirect(route('security.edit'));
    $this->get(route('admin.overview'))->assertRedirect(route('security.edit'));

    $admin->forceFill(['email_two_factor_at' => now()])->save();
    $this->get(route('dashboard'))->assertOk();

    // The last second factor stays while one is required.
    Livewire::test('pages::settings.security')->call('disableEmailCodes')->assertSet('emailCodesEnabled', true);

    withPasskey($admin);
    Livewire::test('pages::settings.security')->call('disableEmailCodes')->assertSet('emailCodesEnabled', false);

    // People who are not administrators are not concerned.
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
});

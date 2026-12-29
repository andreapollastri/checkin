<?php

use App\Access\EmailDomains;
use App\Access\PortalDomains;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Settings\Settings;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;

function keepAccountsTo(string ...$domains): void
{
    app(Settings::class)->put([EmailDomains::SETTING => $domains]);
}

function authorizeUrlFor(Client $client): string
{
    return '/oauth/authorize?'.http_build_query([
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://app.test/auth/checkin/callback',
        'scope' => 'openid',
        'state' => 'the-state',
        'code_challenge' => test()->pkce()['challenge'],
        'code_challenge_method' => 'S256',
    ]);
}

test('a list is read the way people write it', function () {
    expect(EmailDomains::parse(" Acme.COM, @acme.org\n*.Partners.Example ;acme.com"))->toBe(['acme.com', 'acme.org', '*.partners.example'])
        ->and(EmailDomains::parse('bücher.example'))->toBe(['xn--bcher-kva.example'])
        ->and(EmailDomains::parse(null))->toBe([])
        ->and(EmailDomains::rejected('acme.com, localhost, https://acme.com, a@b.com, *.com, 10.0.0.1, -bad.example, *acme.com'))
        ->toBe(['localhost', 'https://acme.com', 'a@b.com', '*.com', '10.0.0.1', '-bad.example', '*acme.com']);
});

test('a domain is itself and no other; a wildcard is what is under it', function (array $domains, string $email, bool $admitted) {
    expect(EmailDomains::match($domains, $email))->toBe($admitted);
})->with([
    'no list admits everybody' => [[], 'anyone@anywhere.example', true],
    'the domain' => [['acme.com'], 'ada@acme.com', true],
    'whatever the case' => [['acme.com'], 'Ada@ACME.com', true],
    'not a subdomain' => [['acme.com'], 'ada@mail.acme.com', false],
    'not a name that ends the same' => [['acme.com'], 'ada@notacme.com', false],
    'not a name that starts the same' => [['acme.com'], 'ada@acme.com.evil.example', false],
    'the last @ is the one that counts' => [['acme.com'], '"ada@acme.com"@evil.example', false],
    'a subdomain of the wildcard' => [['*.acme.com'], 'ada@mail.acme.com', true],
    'and deeper' => [['*.acme.com'], 'ada@eu.mail.acme.com', true],
    'but not the domain itself' => [['*.acme.com'], 'ada@acme.com', false],
    'nor a name that ends the same' => [['*.acme.com'], 'ada@notacme.com', false],
    'either of two' => [['acme.com', '*.acme.com'], 'ada@acme.com', true],
    'nothing that is not an address' => [['acme.com'], 'acme.com', false],
]);

test('an administrator keeps accounts to some domains, and the others hear of it', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create(['email' => 'ada@acme.com']);
    $other = User::factory()->admin()->create(['email' => 'bob@acme.com']);

    Livewire::actingAs($admin)->test('pages::admin.branding')
        ->set('emailDomains', 'Acme.com, *.acme.com')
        ->call('reviewEmailDomains')
        ->assertHasNoErrors()
        ->assertSet('confirmingEmailDomains', false)
        ->assertSet('emailDomains', 'acme.com, *.acme.com');

    expect(EmailDomains::portal())->toBe(['acme.com', '*.acme.com']);

    $entry = AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->latest('id')->firstOrFail();

    expect($entry->context)->toMatchArray(['changed' => ['email_domains'], 'from' => [], 'to' => ['acme.com', '*.acme.com']])
        ->and($entry->actor_id)->toBe($admin->id);

    Notification::assertSentTo($other, SecurityAlert::class);
    Notification::assertNotSentTo($admin, SecurityAlert::class);
});

test('nobody stores a list that locks an administrator out, themselves first', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@acme.com']);

    $page = Livewire::actingAs($admin)->test('pages::admin.branding');

    $page->set('emailDomains', 'partner.example')->call('reviewEmailDomains')->assertHasErrors('emailDomains')->assertSee('Your own address');

    User::factory()->admin()->create(['email' => 'root@elsewhere.example']);

    $page->set('emailDomains', 'acme.com')->call('reviewEmailDomains')->assertHasErrors('emailDomains')->assertSee('root@elsewhere.example');
    // The last step checks again: the field travels through the browser.
    $page->set('emailDomains', 'acme.com')->call('saveEmailDomains')->assertHasErrors('emailDomains');
    $page->set('emailDomains', 'acme.com, not a domain')->call('reviewEmailDomains')->assertHasErrors('emailDomains')->assertSee('Not a domain');

    expect(EmailDomains::portal())->toBe([]);

    // A suspended administrator is not somebody to wait for.
    User::query()->where('email', 'root@elsewhere.example')->update(['suspended_at' => now()]);
    $page->set('emailDomains', 'acme.com')->call('reviewEmailDomains')->assertHasNoErrors('emailDomains');
});

test('a list that leaves accounts outside says so first, then signs them out everywhere', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@acme.com']);
    $outsider = User::factory()->create(['email' => 'guest@partner.example']);
    $insider = User::factory()->create(['email' => 'bob@acme.com']);
    $token = tokenFor($outsider);

    $page = Livewire::actingAs($admin)->test('pages::admin.branding')
        ->set('emailDomains', 'acme.com')
        ->call('reviewEmailDomains')
        ->assertSet('confirmingEmailDomains', true)
        ->assertSee('guest@partner.example');

    expect(EmailDomains::portal())->toBe([])
        ->and($outsider->fresh()->sessions_invalidated_at)->toBeNull();

    $page->call('saveEmailDomains')->assertSet('confirmingEmailDomains', false)->assertHasNoErrors();

    expect(EmailDomains::portal())->toBe(['acme.com'])
        ->and($outsider->fresh()->sessions_invalidated_at)->not->toBeNull()
        ->and($token->fresh()->revoked)->toBeTrue()
        ->and($insider->fresh()->sessions_invalidated_at)->toBeNull()
        ->and($admin->fresh()->sessions_invalidated_at)->toBeNull()
        ->and(AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->latest('id')->firstOrFail()->context['outside'])->toBe(1);

    // Emptying the field admits everybody again.
    $page->set('emailDomains', '')->call('reviewEmailDomains')->assertHasNoErrors();

    expect(EmailDomains::portal())->toBe([])->and(app(Settings::class)->get(EmailDomains::SETTING))->toBeNull();
});

test('an account outside the list cannot sign in, however it tries', function () {
    $user = User::factory()->create(['email' => 'guest@partner.example']);
    keepAccountsTo('acme.com');

    expect($user->barredFor())->toBe('domain')
        ->and($user->isBarred())->toBeTrue()
        ->and($user->canAccessClient(Client::factory()->create()))->toBeFalse()
        ->and(Passkeys::allowsLogin(request(), $user->passkeys()->create(['name' => 'Key', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']])))->toBeFalse();

    $this->post(route('login.store'), ['email' => 'guest@partner.example', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Your address is not in a domain that may sign in here. Contact an administrator.']);

    $this->assertGuest();

    expect(AccessLog::query()->where('event', AccessEvent::Failed)->where('user_id', $user->id)->latest('id')->firstOrFail()->context['reason'])->toBe('domain');

    // With the wrong password the answer is the one of any other account.
    $this->post(route('login.store'), ['email' => 'guest@partner.example', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

test('a session that was open is closed at its next request', function () {
    $user = User::factory()->create(['email' => 'guest@partner.example']);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    keepAccountsTo('acme.com');

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('administrators and people in the list are not touched', function () {
    keepAccountsTo('acme.com', '*.acme.com');

    foreach (['ada@acme.com', 'bob@eu.acme.com'] as $email) {
        $user = User::factory()->create(['email' => $email]);

        expect($user->barredFor())->toBeNull();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }
});

test('an address outside the list cannot be registered, chosen or invited', function () {
    keepAccountsTo('acme.com');

    if (Features::enabled(Features::registration())) {
        $this->post(route('register.store'), ['name' => 'Guest', 'email' => 'guest@partner.example', 'password' => 'A-long-password-42!', 'password_confirmation' => 'A-long-password-42!'])
            ->assertSessionHasErrors(['email' => 'Addresses at partner.example cannot have an account here.']);
    }

    expect(User::query()->where('email', 'guest@partner.example')->exists())->toBeFalse();

    $user = User::factory()->create(['email' => 'bob@acme.com']);

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->set('email', 'bob@partner.example')
        ->set('current_password', 'password')
        ->call('updateProfileInformation')
        ->assertHasErrors('email');

    expect($user->fresh()->email)->toBe('bob@acme.com');

    $admin = User::factory()->admin()->create(['email' => 'ada@acme.com']);

    Livewire::actingAs($admin)->test('pages::admin.user-form')
        ->set('name', 'Guest')->set('email', 'guest@partner.example')
        ->call('save')
        ->assertHasErrors('email');

    Livewire::actingAs($admin)->test('pages::admin.user-form')
        ->set('name', 'Carol')->set('email', 'carol@acme.com')
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'carol@acme.com')->exists())->toBeTrue();
});

test('somebody already outside can still be renamed, suspended, or given an address inside', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@acme.com']);
    $outsider = User::factory()->create(['email' => 'guest@partner.example']);
    keepAccountsTo('acme.com');

    $this->actingAs($admin);
    confirmPassword();
    $this->get(route('admin.users.index'))->assertOk()->assertSee('Outside the allowed domains');

    Livewire::actingAs($admin)->test('pages::admin.user-form', ['user' => $outsider])
        ->set('name', 'A guest')->set('suspended', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($outsider->fresh()->name)->toBe('A guest')->and($outsider->fresh()->isSuspended())->toBeTrue();

    Livewire::actingAs($admin)->test('pages::admin.user-form', ['user' => $outsider->fresh()])
        ->set('email', 'guest@other.example')
        ->call('save')
        ->assertHasErrors('email');

    Livewire::actingAs($admin)->test('pages::admin.user-form', ['user' => $outsider->fresh()])
        ->set('email', 'guest@acme.com')->set('suspended', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($outsider->fresh()->barredFor())->toBeNull();
});

test('an application is kept to its own domains, on top of who may use it', function () {
    $client = Client::factory()->create(['name' => 'Payroll', 'allowed_email_domains' => ['acme.com']]);
    $inside = User::factory()->create(['email' => 'ada@acme.com']);
    $outside = User::factory()->create(['email' => 'guest@partner.example']);

    expect($inside->canAccessClient($client))->toBeTrue()
        ->and($outside->canAccessClient($client))->toBeFalse()
        ->and($outside->barredFor())->toBeNull();

    $this->actingAs($inside)->get(authorizeUrlFor($client))->assertRedirect();

    $this->actingAs($outside)->get(authorizeUrlFor($client))
        ->assertForbidden()
        ->assertSee('You cannot use Payroll')
        ->assertSee('open only to some e-mail domains');

    expect(AccessLog::query()->where('event', AccessEvent::AppDenied)->where('user_id', $outside->id)->latest('id')->firstOrFail()->context['reason'])->toBe('app_domain');

    // The launcher and the copy of the person's data do not list what they cannot open.
    $this->actingAs($outside)->get(route('dashboard'))->assertOk()->assertDontSee('Payroll');
    $this->actingAs($inside)->get(route('dashboard'))->assertOk()->assertSee('Payroll');
    expect($outside->launchableClients()->pluck('name')->all())->not->toContain('Payroll');
});

test('being assigned is not enough when the address is outside the domains of the application', function () {
    $client = Client::factory()->assignedOnly()->create(['allowed_email_domains' => ['*.acme.com']]);
    $assigned = User::factory()->create(['email' => 'guest@partner.example']);
    $both = User::factory()->create(['email' => 'ada@eu.acme.com']);
    $domainOnly = User::factory()->create(['email' => 'bob@eu.acme.com']);
    $client->users()->attach([$assigned->id, $both->id]);

    expect($assigned->canAccessClient($client))->toBeFalse()
        ->and($both->canAccessClient($client))->toBeTrue()
        ->and($domainOnly->canAccessClient($client))->toBeFalse();
});

test('a refresh token stops working when the application is kept to other domains', function () {
    $user = User::factory()->create(['email' => 'guest@partner.example']);
    $client = Client::factory()->create();

    refreshAfter(fn () => $client->forceFill(['allowed_email_domains' => ['acme.com']])->save(), $client, $user)
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_grant');
});

test('an administrator writes the domains of an application on its page', function () {
    $admin = User::factory()->admin()->create(['email' => 'ada@acme.com']);
    $client = Client::factory()->assignedOnly()->create(['name' => 'Payroll']);
    $guest = User::factory()->create(['email' => 'guest@partner.example']);
    $client->users()->attach($guest);

    $page = Livewire::actingAs($admin)->test('pages::admin.client-form', ['client' => $client]);

    $page->set('emailDomains', 'acme.com, nonsense')->call('save')->assertHasErrors('emailDomains');
    $page->set('emailDomains', 'Acme.com *.acme.com')->assertSee('of the assigned people has an address outside')->call('save')->assertHasNoErrors();

    expect($client->fresh()->emailDomains())->toBe(['acme.com', '*.acme.com'])
        ->and(AccessLog::query()->where('event', AccessEvent::ClientUpdated)->latest('id')->firstOrFail()->context['changes'])->toContain('allowed_email_domains');

    $this->actingAs($admin);
    confirmPassword();
    $this->get(route('admin.clients.index'))->assertOk()->assertSee('2 domains');

    Livewire::actingAs($admin)->test('pages::admin.client-form', ['client' => $client->fresh()])
        ->assertSet('emailDomains', 'acme.com, *.acme.com')
        ->set('emailDomains', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($client->fresh()->allowed_email_domains)->toBeNull()->and($guest->canAccessClient($client->fresh()))->toBeTrue();
});

test('the list is read and written from the server too', function () {
    User::factory()->admin()->create(['email' => 'ada@acme.com']);
    $outsider = User::factory()->create(['email' => 'guest@partner.example']);

    $this->artisan('checkin:email-domains')->expectsOutputToContain('any')->assertSuccessful();
    $this->artisan('checkin:email-domains', ['domains' => ['nonsense']])->assertExitCode(2);
    $this->artisan('checkin:email-domains', ['domains' => ['partner.example']])->expectsOutputToContain('ada@acme.com')->assertFailed();

    expect(EmailDomains::portal())->toBe([]);

    $this->artisan('checkin:email-domains', ['domains' => ['Acme.com']])->expectsOutputToContain('1 account has an address outside')->assertSuccessful();

    expect(EmailDomains::portal())->toBe(['acme.com'])
        ->and($outsider->fresh()->sessions_invalidated_at)->not->toBeNull()
        ->and(AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->latest('id')->firstOrFail()->context)->toMatchArray(['by' => 'console', 'to' => ['acme.com']]);

    // Nobody is made an administrator who could not sign in.
    $this->artisan('checkin:admin', ['email' => 'root@elsewhere.example', '--name' => 'Root', '--password' => 'A-long-password-42!'])->assertFailed();
    expect(User::query()->where('email', 'root@elsewhere.example')->exists())->toBeFalse();

    $this->artisan('checkin:email-domains', ['domains' => ['partner.example'], '--force' => true])->assertSuccessful();
    $this->artisan('checkin:email-domains', ['--clear' => true])->assertSuccessful();

    expect(app(PortalDomains::class)->current())->toBe([]);
});

test('an application is registered with its domains from the server', function () {
    $this->artisan('checkin:client', ['name' => 'Payroll', '--redirect' => ['https://payroll.example.com/auth/checkin/callback'], '--domain' => ['Acme.com', '*.acme.com']])
        ->expectsOutputToContain('acme.com, *.acme.com')
        ->assertSuccessful();

    expect(Client::query()->where('name', 'Payroll')->firstOrFail()->emailDomains())->toBe(['acme.com', '*.acme.com']);

    $this->artisan('checkin:client', ['name' => 'Other', '--redirect' => ['https://other.example.com/auth/checkin/callback'], '--domain' => ['nonsense']])->assertExitCode(2);
});

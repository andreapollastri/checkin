<?php

use App\Branding\Branding;
use App\Branding\Color;
use App\Branding\Font;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use App\Notifications\NewSignIn;
use App\Notifications\SecurityAlert;
use App\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

/**
 * What Checkin would find at the domain: itself, answering with the proof of the check in progress.
 */
function domainAnswersAsThisInstallation(): void
{
    Http::fake(fn () => Http::response(['checkin' => hash('sha256', 'checkin-domain|'.app(Settings::class)->string('brand.domain_token'))]));
}

test('the page shows what is in use and only administrators open it', function () {
    $this->get(route('admin.branding'))->assertOk()->assertSee('Branding')->assertSee('Typeface')->assertSee('Domain');

    $this->actingAs(User::factory()->create())->get(route('admin.branding'))->assertForbidden();
});

test('an administrator chooses the name, the colours and the typeface', function () {
    Livewire::test('pages::admin.branding')
        ->set('name', 'Acme ID')
        ->set('primary', '#2563EB')
        ->set('secondary', '0ea5e9')
        ->set('font', Font::Manrope->value)
        ->set('headline', "One door.\nEvery tool.")
        ->set('caption', 'Sign in once for everything at Acme.')
        ->set('privacyUrl', 'https://acme.example/privacy')
        ->call('save')
        ->assertHasNoErrors();

    $branding = app(Branding::class);

    expect($branding->name())->toBe('Acme ID')
        ->and($branding->primary())->toBe('#2563eb')
        ->and($branding->secondary())->toBe('#0ea5e9')
        ->and($branding->font())->toBe(Font::Manrope)
        ->and($branding->headline())->toBe(['One door.', 'Every tool.'])
        ->and(config('app.name'))->toBe('Acme ID');

    $entry = AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->sole();

    expect($entry->actor_id)->toBe($this->admin->id)
        ->and($entry->context['changed'])->toContain('name', 'primary', 'font');

    auth()->logout();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<title>', false)
        ->assertSee('Log in - Acme ID')
        ->assertSee('--color-accent:#2563eb', false)
        ->assertSee("--font-sans:'Manrope'", false)
        ->assertSee('One door.')
        ->assertSee('Every tool.')
        ->assertSee('Sign in once for everything at Acme.')
        ->assertSee('https://acme.example/privacy')
        ->assertSee('Single sign-on by Checkin');
});

test('with nothing chosen the pages are the ones Checkin ships', function () {
    auth()->logout();

    $branding = app(Branding::class);

    expect($branding->isCustomized())->toBeFalse()
        ->and($branding->css())->toBe('')
        ->and($branding->door())->toBe(['a' => '#db2777', 'b' => '#f472b6', 'c' => '#fbcfe8', 'bg' => '#09090b'])
        ->and($branding->padlock()['body'])->toBe('#ec4899');

    $this->get(route('login'))->assertOk()->assertDontSee('data-brand', false)->assertSee('One account.')->assertSee('Checkin');
});

test('the name follows into the emails', function () {
    app(Settings::class)->put(['brand.name' => 'Acme ID']);
    app(Branding::class)->refresh();

    $entry = AccessLog::record(AccessEvent::Login, $this->admin);

    expect((new NewSignIn($entry))->toMail($this->admin)->subject)->toBe('New sign-in to your Acme ID account')
        ->and(config('mail.from.name'))->toBe('Acme ID');
});

test('what is typed is checked before it is stored', function (string $field, string $value) {
    Livewire::test('pages::admin.branding')->set($field, $value)->call('save')->assertHasErrors($field);

    expect(app(Settings::class)->all())->toBe([]);
})->with([
    'a colour that is not one' => ['primary', 'red; background: url(//evil.test)'],
    'a colour with a script' => ['secondary', '#fff</style><script>alert(1)</script>'],
    'a typeface outside the list' => ['font', "Comic Sans'; } body { display: none"],
    'markup in the name' => ['name', 'Acme <script>alert(1)</script>'],
    'markup in the motto' => ['headline', '<img src=x onerror=alert(1)>'],
    'a link that is not http' => ['privacyUrl', 'javascript:alert(1)'],
]);

test('colours stay readable whatever is chosen', function (string $primary) {
    app(Settings::class)->put(['brand.primary' => $primary]);
    $palette = app(Branding::class)->palette();

    expect(Color::contrast($palette['light']['--color-accent-content'], '#ffffff'))->toBeGreaterThanOrEqual(4.5)
        ->and(Color::contrast($palette['light']['--color-accent'], $palette['light']['--color-accent-foreground']))->toBeGreaterThanOrEqual(3.0)
        ->and(Color::contrast($palette['dark']['--color-accent'], '#171717'))->toBeGreaterThanOrEqual(4.5)
        ->and(Color::contrast($palette['dark']['--color-accent'], $palette['dark']['--color-accent-foreground']))->toBeGreaterThanOrEqual(4.5);
})->with(['#fde047', '#000000', '#ffffff', '#1e3a8a', '#22c55e', '#db2777']);

test('a picture is drawn again, stored privately and served as what it is', function () {
    Storage::fake(Branding::DISK);

    Livewire::test('pages::admin.branding')
        ->set('image', UploadedFile::fake()->image('team.jpg', 1600, 1000))
        ->call('save')
        ->assertHasNoErrors();

    $image = app(Branding::class)->image();

    expect($image)->not->toBeNull()
        ->and($image['path'])->toStartWith('branding/sign-in-')
        ->and(AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->sole()->context['changed'])->toContain('image');

    Storage::disk(Branding::DISK)->assertExists($image['path']);

    auth()->logout();

    $this->get(route('login'))->assertOk()->assertSee('door-art--picture', false)->assertSee('/branding/sign-in/'.$image['hash'], false);

    $this->get('/branding/sign-in/'.$image['hash'])
        ->assertOk()
        ->assertHeader('Content-Type', $image['mime'])
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");

    $this->get('/branding/sign-in/'.str_repeat('0', 32))->assertNotFound();
});

test('a picture is removed', function () {
    Storage::fake(Branding::DISK);

    Livewire::test('pages::admin.branding')->set('image', UploadedFile::fake()->image('team.png', 1200, 800))->call('save');
    $image = app(Branding::class)->image();

    Livewire::test('pages::admin.branding')->call('removeImage');

    expect(app(Branding::class)->image())->toBeNull();
    Storage::disk(Branding::DISK)->assertMissing($image['path']);
});

test('what is not a picture is refused', function (UploadedFile $file) {
    Storage::fake(Branding::DISK);

    // Refused as it arrives: it never becomes the picture, whatever is saved afterwards.
    Livewire::test('pages::admin.branding')->set('image', $file)->assertHasErrors('image')->call('save');

    expect(app(Branding::class)->image())->toBeNull()
        ->and(Storage::disk(Branding::DISK)->allFiles('branding'))->toBe([]);
})->with([
    'an SVG, which can carry scripts' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    'a script named like a picture' => [fn () => UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]);')],
    'a picture too small to be one' => [fn () => UploadedFile::fake()->image('dot.png', 20, 20)],
]);

/**
 * A PNG with nothing in its corners and a disc of colour in the middle, as a logo is.
 */
function transparentLogo(string $name, int $width, int $height): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), intdiv(min($width, $height), 2), intdiv(min($width, $height), 2), (int) imagecolorallocatealpha($image, 37, 99, 235, 0));

    ob_start();
    imagepng($image);

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

test('a logo takes the place of the padlock, transparency kept, and a wordmark that of the name', function () {
    Storage::fake(Branding::DISK);
    app(Settings::class)->put(['brand.name' => 'Acme ID']);

    Livewire::test('pages::admin.branding')
        ->set('logo', transparentLogo('acme.png', 1600, 400))
        ->call('save')
        ->assertHasNoErrors();

    $branding = app(Branding::class);
    $logo = $branding->logoImage();

    // Drawn again into its box, as a PNG: 1600 × 400 becomes 800 × 200.
    expect($logo)->toMatchArray(['mime' => 'image/png', 'width' => 800, 'height' => 200])
        ->and($logo['path'])->toStartWith('branding/logo-')->toEndWith('.png')
        ->and($branding->logoIsWide())->toBeTrue()
        ->and(AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->latest('id')->firstOrFail()->context['changed'])->toContain('logo');

    $stored = imagecreatefromstring((string) Storage::disk(Branding::DISK)->get($logo['path']));

    expect(imagecolorsforindex($stored, imagecolorat($stored, 2, 2))['alpha'])->toBe(127)
        ->and(imagecolorsforindex($stored, imagecolorat($stored, 400, 100)))->toMatchArray(['red' => 37, 'green' => 99, 'blue' => 235, 'alpha' => 0]);

    $this->get('/branding/logo/'.$logo['hash'])
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");

    // Signed in: the header shows the logo, and the wordmark says the name by itself.
    $page = (string) $this->get(route('dashboard'))->assertOk()->getContent();

    expect($page)->toContain('src="/branding/logo/'.$logo['hash'].'"')->toContain('alt="Acme ID"')
        ->not->toContain('viewBox="0 0 32 32"');

    auth()->logout();

    $signIn = (string) $this->get(route('login'))->assertOk()->getContent();

    expect($signIn)->toContain('src="/branding/logo/'.$logo['hash'].'"')
        ->and(preg_match('~<header>.*?</header>~s', $signIn, $header))->toBe(1)
        ->and(strip_tags($header[0]))->not->toContain('Acme ID');
});

test('a compact logo keeps the name beside it, and a second one answers the dark theme', function () {
    Storage::fake(Branding::DISK);
    app(Settings::class)->put(['brand.name' => 'Acme ID']);

    // Alone, a logo for the dark theme is not shown: there is nothing for the light one.
    Livewire::test('pages::admin.branding')->set('logoDark', transparentLogo('white.png', 240, 240))->call('save')->assertHasNoErrors();

    expect(app(Branding::class)->logoDarkUrl())->toBeNull();

    Livewire::test('pages::admin.branding')->set('logo', transparentLogo('mark.png', 240, 240))->call('save')->assertHasNoErrors();

    $branding = app(Branding::class);

    expect($branding->logoIsWide())->toBeFalse()
        ->and($branding->logoImage())->toMatchArray(['width' => 200, 'height' => 200])
        ->and($branding->logoDarkUrl())->toStartWith('/branding/logo-dark/');

    auth()->logout();

    $signIn = (string) $this->get(route('login'))->assertOk()->getContent();
    preg_match('~<header>.*?</header>~s', $signIn, $header);

    expect($header[0])->toContain('dark:hidden')->toContain('hidden object-contain dark:block')
        ->toContain($branding->logoUrl())->toContain($branding->logoDarkUrl())
        ->and(strip_tags($header[0]))->toContain('Acme ID');
});

test('an icon becomes a square and replaces the one of every tab', function () {
    Storage::fake(Branding::DISK);

    $this->get(route('dashboard'))->assertSee('href="/favicon.ico"', false);

    Livewire::test('pages::admin.branding')->set('favicon', transparentLogo('icon.png', 600, 300))->call('save')->assertHasNoErrors();

    $icon = app(Branding::class)->picture('favicon');

    expect($icon)->toMatchArray(['mime' => 'image/png', 'width' => 256, 'height' => 256]);

    // What was beside the picture stays empty: nothing is stretched.
    $stored = imagecreatefromstring((string) Storage::disk(Branding::DISK)->get($icon['path']));

    expect(imagecolorsforindex($stored, imagecolorat($stored, 128, 10))['alpha'])->toBe(127)
        ->and(imagecolorsforindex($stored, imagecolorat($stored, 128, 128))['alpha'])->toBe(0);

    $this->get(route('dashboard'))
        ->assertSee('<link rel="icon" href="/branding/favicon/'.$icon['hash'].'" type="image/png">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/branding/favicon/'.$icon['hash'].'">', false)
        ->assertDontSee('href="/favicon.ico"', false);

    $this->get('/branding/favicon/'.$icon['hash'])->assertOk()->assertHeader('Content-Type', 'image/png');
});

test('a logo leaves with its dark counterpart, and an icon alone', function () {
    Storage::fake(Branding::DISK);

    Livewire::test('pages::admin.branding')
        ->set('logo', transparentLogo('a.png', 400, 100))
        ->set('logoDark', transparentLogo('b.png', 400, 120))
        ->set('favicon', transparentLogo('c.png', 128, 128))
        ->call('save')
        ->assertHasNoErrors();

    $branding = app(Branding::class);
    $paths = [$branding->picture('logo')['path'], $branding->picture('logo-dark')['path'], $branding->picture('favicon')['path']];

    Livewire::test('pages::admin.branding')->call('removePicture', 'logo')->call('removePicture', 'not-a-picture');

    expect($branding->logoImage())->toBeNull()
        ->and($branding->picture('logo-dark'))->toBeNull()
        ->and($branding->picture('favicon'))->not->toBeNull()
        ->and(AccessLog::query()->where('event', AccessEvent::SettingsUpdated)->latest('id')->firstOrFail()->context)->toMatchArray(['changed' => ['logo', 'logo_dark'], 'removed' => true]);

    Storage::disk(Branding::DISK)->assertMissing($paths[0])->assertMissing($paths[1])->assertExists($paths[2]);

    Livewire::test('pages::admin.branding')->call('removePicture', 'favicon');

    expect($branding->favicon())->toBeNull();
    Storage::disk(Branding::DISK)->assertMissing($paths[2]);

    $this->get(route('dashboard'))->assertSee('viewBox="0 0 32 32"', false)->assertSee('href="/favicon.ico"', false);
});

test('a new logo replaces the old file', function () {
    Storage::fake(Branding::DISK);

    Livewire::test('pages::admin.branding')->set('logo', transparentLogo('a.png', 400, 100))->call('save');
    $first = app(Branding::class)->logoImage();

    Livewire::test('pages::admin.branding')->set('logo', transparentLogo('b.png', 300, 100))->call('save');
    $second = app(Branding::class)->logoImage();

    expect($second['hash'])->not->toBe($first['hash']);

    Storage::disk(Branding::DISK)->assertMissing($first['path'])->assertExists($second['path']);
    $this->get('/branding/logo/'.$first['hash'])->assertNotFound();
});

test('what is not a logo or an icon is refused', function (string $field, UploadedFile $file) {
    Storage::fake(Branding::DISK);

    Livewire::test('pages::admin.branding')->set($field, $file)->assertHasErrors($field)->call('save');

    expect(app(Branding::class)->logoImage())->toBeNull()
        ->and(app(Branding::class)->favicon())->toBeNull()
        ->and(Storage::disk(Branding::DISK)->allFiles('branding'))->toBe([]);
})->with([
    'an SVG logo, which can carry scripts' => ['logo', fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    'a page named like a logo' => ['logoDark', fn () => UploadedFile::fake()->createWithContent('logo.png', '<html><script>alert(1)</script></html>')],
    'a logo of a megabyte and more' => ['logo', fn () => UploadedFile::fake()->image('logo.png', 400, 100)->size(1100)],
    'an .ico' => ['favicon', fn () => UploadedFile::fake()->createWithContent('favicon.ico', "\x00\x00\x01\x00\x01\x00\x10\x10".str_repeat("\x00", 64))],
    'an icon of a few pixels' => ['favicon', fn () => UploadedFile::fake()->image('dot.png', 16, 16)],
]);

test('a picture whose file is gone gives way to what Checkin draws', function () {
    Storage::fake(Branding::DISK);

    Livewire::test('pages::admin.branding')
        ->set('logo', transparentLogo('a.png', 400, 100))
        ->set('favicon', transparentLogo('c.png', 128, 128))
        ->set('image', UploadedFile::fake()->image('team.jpg', 1600, 1000))
        ->call('save')
        ->assertHasNoErrors();

    // A database restored without storage/app/private/branding.
    Storage::disk(Branding::DISK)->deleteDirectory('branding');
    app(Branding::class)->refresh();

    expect(app(Branding::class)->logoImage())->toBeNull()
        ->and(app(Branding::class)->favicon())->toBeNull()
        ->and(app(Branding::class)->image())->toBeNull();

    auth()->logout();

    $this->get(route('login'))->assertOk()
        ->assertSee('viewBox="0 0 32 32"', false)
        ->assertSee('href="/favicon.ico"', false)
        ->assertDontSee('/branding/', false);
});

test('only the pictures of the branding have an address', function () {
    $this->get('/branding/logo/'.str_repeat('a', 32))->assertNotFound();
    $this->get('/branding/passwords/'.str_repeat('a', 32))->assertNotFound();
    $this->get('/branding/logo/../../.env')->assertNotFound();
});

test('a domain is used only once Checkin has seen itself answer there', function () {
    Notification::fake();
    domainAnswersAsThisInstallation();

    Livewire::test('pages::admin.branding')
        ->set('domain', 'Login.Acme.example')
        ->call('reviewDomain')
        ->assertSet('confirmingDomain', true)
        ->assertSet('domain', 'login.acme.example')
        ->set('understood', true)
        ->call('useDomain')
        ->assertHasNoErrors()
        ->assertRedirect('https://login.acme.example/login');

    Http::assertSent(fn ($request) => $request->url() === 'https://login.acme.example/.well-known/checkin-domain');

    $branding = app(Branding::class);

    expect($branding->domain())->toBe('login.acme.example')
        ->and($branding->url())->toBe('https://login.acme.example')
        ->and($branding->hosts())->toBe(['checkin.test', 'login.acme.example'])
        ->and(config('passkeys.relying_party_id'))->toBe('login.acme.example')
        ->and(config('passkeys.allowed_origins'))->toBe(['https://login.acme.example'])
        ->and(route('login'))->toBe('https://login.acme.example/login')
        // The token is gone with the check: the endpoint has nothing left to prove.
        ->and(app(Settings::class)->string('brand.domain_token'))->toBeNull();

    $entry = AccessLog::query()->where('event', AccessEvent::DomainChanged)->sole();

    expect($entry->context)->toMatchArray(['from' => 'checkin.test', 'to' => 'login.acme.example'])
        ->and($entry->actor_id)->toBe($this->admin->id);

    Notification::assertSentTo($this->admin, SecurityAlert::class);

    // The issuer the applications read follows.
    $this->getJson('https://login.acme.example/.well-known/openid-configuration')
        ->assertOk()
        ->assertJsonPath('issuer', 'https://login.acme.example')
        ->assertJsonPath('token_endpoint', 'https://login.acme.example/oauth/token');

    // Pages asked at the old address lead to the new one; what the applications call still answers there.
    $this->get('https://checkin.test/login?next=1')->assertRedirect('https://login.acme.example/login?next=1');
    $this->getJson('https://checkin.test/oauth/jwks')->assertOk();
    $this->getJson('https://checkin.test/.well-known/openid-configuration')->assertOk()->assertJsonPath('issuer', 'https://login.acme.example');
});

test('a domain that does not answer as this installation changes nothing', function (callable $fake) {
    $fake();

    Livewire::test('pages::admin.branding')
        ->set('domain', 'login.acme.example')
        ->call('reviewDomain')
        ->set('understood', true)
        ->call('useDomain')
        ->assertHasErrors('domain')
        ->assertNoRedirect();

    expect(app(Branding::class)->domain())->toBeNull()
        ->and(app(Branding::class)->hosts())->toBe(['checkin.test'])
        ->and(AccessLog::query()->where('event', AccessEvent::DomainChanged)->exists())->toBeFalse();
})->with([
    'another server' => [fn () => fn () => Http::fake(fn () => Http::response(['checkin' => 'something else']))],
    'a server that says no' => [fn () => fn () => Http::fake(fn () => Http::response('Not Found', 404))],
    'nothing at all' => [fn () => fn () => Http::fake(fn () => throw new ConnectionException('Could not resolve host'))],
]);

test('what is not a domain is not asked for at all', function (string $domain) {
    Http::fake();

    Livewire::test('pages::admin.branding')->set('domain', $domain)->call('reviewDomain')->assertHasErrors('domain')->assertSet('confirmingDomain', false);

    Http::assertNothingSent();
})->with(['https://login.acme.example', 'login.acme.example/path', '10.0.0.5', 'localhost', 'login acme.example', '*.acme.example', 'checkin.test']);

test('nothing moves until the administrator has read what changes', function () {
    Http::fake();

    Livewire::test('pages::admin.branding')
        ->set('domain', 'login.acme.example')
        ->call('reviewDomain')
        ->call('useDomain')
        ->assertHasErrors('understood');

    Http::assertNothingSent();
    expect(app(Branding::class)->domain())->toBeNull();
});

test('an administrator whose only second factor is a passkey cannot move the domain', function () {
    config(['checkin.security.require_second_factor' => 'admins']);
    Http::fake();

    $this->admin->passkeys()->create(['name' => 'MacBook', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']]);

    Livewire::test('pages::admin.branding')
        ->set('domain', 'login.acme.example')
        ->call('reviewDomain')
        ->set('understood', true)
        ->call('useDomain')
        ->assertHasErrors('understood');

    Http::assertNothingSent();
    expect(app(Branding::class)->domain())->toBeNull();
});

test('the domain goes back to the one of the configuration', function () {
    domainAnswersAsThisInstallation();
    Livewire::test('pages::admin.branding')->set('domain', 'login.acme.example')->call('reviewDomain')->set('understood', true)->call('useDomain');

    Livewire::test('pages::admin.branding')->call('resetDomain')->assertRedirect('https://checkin.test/login');

    expect(app(Branding::class)->domain())->toBeNull()
        ->and(app(Branding::class)->url())->toBe('https://checkin.test')
        ->and(config('passkeys.relying_party_id'))->toBe('checkin.test')
        ->and(AccessLog::query()->where('event', AccessEvent::DomainChanged)->count())->toBe(2);

    // The pages are back at the address of the configuration, and the other name is a stranger again.
    $this->getJson('https://checkin.test/.well-known/openid-configuration')->assertOk()->assertJsonPath('issuer', 'https://checkin.test')->assertJsonPath('jwks_uri', 'https://checkin.test/oauth/jwks');
    $this->get('https://login.acme.example/login')->assertStatus(400);
});

test('the domain is shown, changed and reset from the server', function () {
    $this->artisan('checkin:domain')->expectsOutputToContain('https://checkin.test')->assertSuccessful();

    Http::fake(fn () => Http::response('nope', 500));
    $this->artisan('checkin:domain', ['domain' => 'login.acme.example'])->assertFailed();
    expect(app(Branding::class)->domain())->toBeNull();

    $this->artisan('checkin:domain', ['domain' => 'login.acme.example', '--force' => true])->assertSuccessful();
    expect(app(Branding::class)->domain())->toBe('login.acme.example');

    $this->artisan('checkin:domain', ['--reset' => true])->assertSuccessful();
    expect(app(Branding::class)->domain())->toBeNull();

    $this->artisan('checkin:domain', ['domain' => 'not a domain'])->assertExitCode(2);
});

test('the check endpoint answers only while a check runs', function () {
    $this->getJson('https://checkin.test/.well-known/checkin-domain')->assertNotFound();

    app(Settings::class)->put(['brand.domain_pending' => 'login.acme.example', 'brand.domain_token' => 'token', 'brand.domain_pending_at' => now()->getTimestamp()]);

    $this->getJson('https://login.acme.example/.well-known/checkin-domain')
        ->assertOk()
        ->assertExactJson(['checkin' => hash('sha256', 'checkin-domain|token')]);

    // Left behind by a check that crashed: trusted for two minutes, no longer.
    $this->travel(3)->minutes();
    app(Settings::class)->flush();

    $this->getJson('https://checkin.test/.well-known/checkin-domain')->assertNotFound();
    $this->getJson('https://login.acme.example/.well-known/checkin-domain')->assertStatus(400);
    expect(app(Branding::class)->hosts())->toBe(['checkin.test']);
});

test('a passkey from before a change of domain is pointed out to its owner', function () {
    $this->admin->passkeys()->create(['name' => 'Old key', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']]);

    app(Settings::class)->put(['brand.domain' => 'login.acme.example', 'brand.domain_changed_at' => now()->addMinute()->toIso8601String()]);
    app(Branding::class)->refresh();
    confirmPassword();

    $this->get('https://login.acme.example/settings/security')->assertOk()->assertSee('Some of your passkeys no longer work here')->assertSee('previous address');
});

test('the last step checks the domain again: the field travels through the browser', function (string $domain) {
    Http::fake();

    Livewire::test('pages::admin.branding')
        ->set('domain', $domain)
        ->set('understood', true)
        ->call('useDomain')
        ->assertHasErrors('domain');

    Http::assertNothingSent();
    expect(app(Branding::class)->domain())->toBeNull();
})->with(['localhost', '127.0.0.1', '169.254.169.254', 'internal', 'checkin.test', 'evil.example/x']);

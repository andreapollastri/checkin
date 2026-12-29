<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

test('every page tells the browser what it may do', function () {
    $response = $this->get(route('login'))->assertOk();

    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');

    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'self'")
        ->toContain('upgrade-insecure-requests')
        // Inline scripts run with the nonce of the response, never because inline is allowed.
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]{20,}'/")
        ->and(explode(';', explode('script-src', $policy)[1])[0])->not->toContain("'unsafe-inline'")
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');

    preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $matches);

    // The scripts written into the page carry that nonce: Vite's, Livewire's and Flux's.
    expect(substr_count((string) $response->getContent(), 'nonce="'.$matches[1].'"'))->toBeGreaterThanOrEqual(3);
    expect(preg_match('/<script(?![^>]*\bnonce=)(?![^>]*\bsrc=)[^>]*>/', (string) $response->getContent()))->toBe(0);
});

test('no page may turn text into code', function () {
    $response = $this->get(route('login'))->assertOk();

    // Neither eval() nor new Function(): Livewire runs the build of Alpine that needs neither.
    expect((string) $response->headers->get('Content-Security-Policy'))->not->toContain("'unsafe-eval'")
        ->and((string) $response->getContent())->toMatch('/<script[^>]+src="[^"]*livewire[^"]*csp[^"]*"/');
});

test('the other build of Alpine brings unsafe-eval back, and nothing else', function () {
    config(['livewire.csp_safe' => false]);

    $policy = (string) $this->get(route('login'))->assertOk()->headers->get('Content-Security-Policy');

    expect($policy)->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]{20,}' 'unsafe-eval';/")
        ->and(explode(';', explode('script-src', $policy)[1])[0])->not->toContain("'unsafe-inline'");
});

test('the templates hold nothing the strict policy would refuse', function () {
    $refused = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $source = $file->getContents();

        // Inline scripts and handlers have no place in a template: resources/js/app.js has.
        if (preg_match('/<script(?![^>]*type="application\/ld\+json")|\son[a-z]+="|@js\(|javascript:/i', $source, $found)) {
            $refused[] = $file->getRelativePathname().': '.trim($found[0]);
        }

        preg_match_all('/\s(?:x-[\w:.-]+|@[a-z][\w:.-]*|:[a-z][\w.-]*)="([^"]*)"/', $source, $attributes, PREG_SET_ORDER);

        foreach ($attributes as [$attribute, $expression]) {
            // What Alpine's parser does not read: functions, and objects that carry them.
            if (preg_match('/=>|\bfunction\b|\basync\b|\bawait\b|`|\)\s*\{/', $expression) && ! str_contains($attribute, '{{') && preg_match('/^\s(?:x-|@)/', $attribute)) {
                $refused[] = $file->getRelativePathname().': '.trim(Str::limit($attribute, 80));
            }
        }
    }

    expect($refused)->toBe([]);
});

test('the nonce is new at every response', function () {
    $first = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');
    $second = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

test('the consent screen cannot be framed', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy');
});

test('an answer that is not a page may do nothing', function () {
    $this->getJson('/.well-known/openid-configuration')
        ->assertOk()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('the headers can be left to the web server', function () {
    config(['checkin.security.headers' => false]);

    $response = $this->get(route('login'))->assertOk();

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($response->headers->has('X-Frame-Options'))->toBeFalse();
});

test('a request for a host that is not this installation is refused', function () {
    $this->get('https://evil.example/login')->assertStatus(400);
    $this->get('https://checkin.test.evil.example/forgot-password')->assertStatus(400);
    $this->post('https://evil.example/forgot-password', ['email' => 'jane@example.org'])->assertStatus(400);

    $this->get('https://checkin.test/login')->assertOk();
    $this->get('https://CHECKIN.test/login')->assertOk();
});

test('a password link never carries a host somebody made up', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->post('https://evil.example/forgot-password', ['email' => $user->email])->assertStatus(400);

    Notification::assertNothingSent();
});

test('other names can be trusted on purpose, and the health check answers anywhere', function () {
    config(['checkin.security.trusted_hosts' => ['checkin.internal']]);

    $this->get('https://checkin.internal/login')->assertOk();
    $this->get('https://10.0.0.7/up')->assertOk();
    $this->get('https://10.0.0.7/login')->assertStatus(400);
});

test('security.txt is published when a contact is set', function () {
    $this->get('/.well-known/security.txt')->assertNotFound();

    config(['checkin.security.contact' => 'security@acme.example']);

    $this->get('/.well-known/security.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Contact: mailto:security@acme.example')
        ->assertSee('Expires: ')
        ->assertSee('Canonical: https://checkin.test/.well-known/security.txt');

    config(['checkin.security.contact' => "https://acme.example/report\nContact: mailto:evil@example.org"]);
    $this->get('/.well-known/security.txt')->assertNotFound();
});

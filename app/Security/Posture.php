<?php

namespace App\Security;

use App\Access\EmailDomains;
use App\Branding\Branding;
use App\Models\User;
use App\Oidc\Keys;
use App\Updates\Updater;
use Laravel\Passport\Passport;
use Throwable;

/**
 * How this installation is configured, read as an auditor would: what is wrong ("critical"), what
 * is weaker than it could be ("warning"), and what is merely worth knowing ("note").
 *
 * `php artisan checkin:security-check` prints it (and fails a deploy on anything critical);
 * Administration → Security shows what is not in order.
 */
final class Posture
{
    public const string CRITICAL = 'critical';

    public const string WARNING = 'warning';

    public const string NOTE = 'note';

    public function __construct(private readonly Branding $branding) {}

    /**
     * @return list<array{level: string, title: string, detail: string}>
     */
    public function findings(): array
    {
        $findings = [];
        $add = function (string $level, string $title, string $detail) use (&$findings): void {
            $findings[] = ['level' => $level, 'title' => $title, 'detail' => $detail];
        };

        $production = app()->isProduction();
        $https = str_starts_with($this->branding->url(), 'https://');

        if (config('app.debug')) {
            $add($production ? self::CRITICAL : self::NOTE, 'Debug mode is on', 'APP_DEBUG=true shows the configuration, the queries and the source to anybody who causes an error. Set APP_DEBUG=false.');
        }

        if (! $https) {
            $add($production ? self::CRITICAL : self::WARNING, 'The address is not HTTPS', 'APP_URL must be the public https:// origin: passwords, codes and tokens travel through it, and passkeys do not work without it.');
        }

        if (app()->environment('local', 'testing')) {
            $add(self::NOTE, 'A local environment', 'APP_ENV is "'.app()->environment().'": any password is accepted and any host name answered. Never where people really sign in.');
        }

        if ($https && config('session.secure') === false) {
            $add(self::CRITICAL, 'The session cookie is not Secure', 'SESSION_SECURE_COOKIE=false lets the browser send the session over plain HTTP. Remove it, or set it to true.');
        }

        if (! config('session.encrypt')) {
            $add(self::WARNING, 'Sessions are not encrypted where they are stored', 'SESSION_ENCRYPT=false: whoever reads the sessions table or the session files reads the pending sign-ins. Remove it, or set it to true.');
        }

        if (strtolower((string) config('session.same_site')) === 'none') {
            $add(self::WARNING, 'The session cookie is sent from any site', 'SESSION_SAME_SITE=none: use "lax", which the redirects of single sign-on need and nothing more.');
        }

        if ((int) config('session.lifetime') > 480) {
            $add(self::WARNING, 'Idle sessions last more than eight hours', 'SESSION_LIFETIME is '.(int) config('session.lifetime').' minutes: a browser left open stays signed in that long.');
        }

        if (! config('checkin.security.headers', true) || ! config('checkin.security.csp', true)) {
            $add(self::WARNING, 'Security headers are off', 'CHECKIN_SECURITY_HEADERS or CHECKIN_CSP is false: make sure the web server writes them itself (frames refused, a Content-Security-Policy, HSTS).');
        }

        $policy = (string) config('checkin.security.require_second_factor', 'none');

        if (! in_array($policy, ['admins', 'administrators', 'everyone', 'all'], true)) {
            $add(self::WARNING, 'A second factor is required of nobody', 'CHECKIN_REQUIRE_SECOND_FACTOR=none: set it to "admins" at least, "everyone" where the applications behind hold anything of value.');
        } elseif (in_array($policy, ['admins', 'administrators'], true)) {
            $add(self::NOTE, 'A second factor is required of administrators only', 'CHECKIN_REQUIRE_SECOND_FACTOR=everyone asks it of every person.');
        }

        rescue(function () use ($add): void {
            $exposed = User::query()->where('role', 'admin')->whereNull('suspended_at')->withoutSecondFactor()->count();

            if ($exposed > 0) {
                $add(self::WARNING, $exposed.' administrator(s) without a second factor', 'A password alone guards the keys of every account. They are asked for one at their next sign-in when CHECKIN_REQUIRE_SECOND_FACTOR covers them.');
            }
        }, report: false);

        $domains = rescue(fn (): array => EmailDomains::portal(), [], report: false);

        if (config('checkin.registration') && $domains === []) {
            $add(self::NOTE, 'Anybody may register', 'CHECKIN_REGISTRATION=true: an account still needs a confirmed address, and an application open to "everyone" is open to them. Administration → Branding keeps accounts to your e-mail domains.');
        } elseif (config('checkin.registration')) {
            $add(self::NOTE, 'Anybody with an address at '.EmailDomains::text($domains).' may register', 'CHECKIN_REGISTRATION=true, and accounts are kept to these e-mail domains: an account still needs a confirmed address.');
        }

        if (config('checkin.social.link_by_email')) {
            $add(self::WARNING, 'External identities are connected by e-mail address', 'CHECKIN_SOCIAL_LINK_BY_EMAIL=true: whoever controls the Google or GitHub account with a person\'s address signs in as them. Prefer connecting from Settings → Security.');
        }

        if ($production && in_array(config('mail.default'), ['log', 'array', null], true)) {
            $add(self::WARNING, 'No mail is sent', 'MAIL_MAILER is "'.config('mail.default').'": invitations, password links, codes by email and the security alerts reach nobody.');
        }

        if (! config('checkin.oauth.require_pkce')) {
            $add(self::NOTE, 'PKCE is required of public applications only', 'CHECKIN_REQUIRE_PKCE=true asks a code challenge of every application (OAuth 2.1), once they all send one.');
        }

        if (blank(config('checkin.audit.channel'))) {
            $add(self::NOTE, 'The audit log lives in the database only', 'CHECKIN_AUDIT_LOG_CHANNEL (audit, syslog, stderr…) also hands every entry to a log collector that this server cannot rewrite.');
        }

        if (blank(config('checkin.security.contact'))) {
            $add(self::NOTE, 'Nowhere to report a weakness', 'CHECKIN_SECURITY_CONTACT publishes an address at /.well-known/security.txt (RFC 9116).');
        }

        $this->keys($add);
        $this->updates($add, $production);

        return $findings;
    }

    /**
     * The worst level found, or null when there is nothing to say.
     */
    public function worst(): ?string
    {
        $levels = array_column($this->findings(), 'level');

        foreach ([self::CRITICAL, self::WARNING, self::NOTE] as $level) {
            if (in_array($level, $levels, true)) {
                return $level;
            }
        }

        return null;
    }

    /**
     * The key that signs every ID token: long enough, and readable by the application alone.
     *
     * @param  callable(string, string, string): void  $add
     */
    private function keys(callable $add): void
    {
        try {
            $details = openssl_pkey_get_details(openssl_pkey_get_public(app(Keys::class)->publicKey()) ?: throw new \RuntimeException);
            $bits = is_array($details) ? (int) ($details['bits'] ?? 0) : 0;

            if ($bits < 2048) {
                $add(self::CRITICAL, 'The signing key is too short', "The OAuth key has {$bits} bits: generate a new pair with `php artisan passport:keys --force` (every application signs in again).");
            }
        } catch (Throwable) {
            $add(self::CRITICAL, 'The signing key is missing', 'Run `php artisan passport:keys`, or set PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY.');

            return;
        }

        $path = Passport::keyPath('oauth-private.key');

        if (blank(config('passport.private_key')) && is_file($path) && (fileperms($path) & 0o077) !== 0 && PHP_OS_FAMILY !== 'Windows') {
            $add(self::WARNING, 'The private key is readable by other users of the server', 'chmod 600 '.$path.' — whoever reads it can sign in as anybody, anywhere.');
        }
    }

    /**
     * @param  callable(string, string, string): void  $add
     */
    private function updates(callable $add, bool $production): void
    {
        try {
            $updater = app(Updater::class);

            if (! $updater->managed()) {
                return;
            }

            if ($updater->channel() === 'beta') {
                $add(self::WARNING, 'Updates follow the main branch', 'The beta channel installs every commit before it is a release. Use "stable" on an installation people depend on.');
            }

            if ($updater->automatic()) {
                $add(self::NOTE, 'Updates install themselves every night', 'Security fixes arrive without anybody asking. Where every change must be approved first (change management), turn the nightly update off and update from Administration → Updates.');
            }

            if ($production && ! $updater->schedulerRunning()) {
                $add(self::WARNING, 'The scheduler is not running', 'Add "* * * * * php artisan schedule:run" to the crontab: retention, the sealing and the nightly check of the audit log, and the updates start from it.');
            }
        } catch (Throwable) {
            // The updater has its own page for its own troubles.
        }
    }
}

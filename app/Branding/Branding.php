<?php

namespace App\Branding;

use App\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * How this installation presents itself: its name, the domain it answers at, its colours, its
 * typeface and the picture of the sign-in page. Administrators choose them in Administration →
 * Branding; with nothing chosen, Checkin looks and answers exactly as its configuration says.
 *
 * The domain is more than a look. It is the address in every link Checkin writes, the OpenID
 * Connect issuer the applications trust and the relying party the passkeys are bound to — which
 * is why it changes only after Checkin has seen itself answer there (App\Branding\DomainCheck).
 */
class Branding
{
    public const string DEFAULT_PRIMARY = '#db2777';

    public const string DEFAULT_SECONDARY = '#f472b6';

    public const string DEFAULT_PALE = '#fbcfe8';

    public const string DEFAULT_PANEL = '#09090b';

    /** The disk the picture of the sign-in page is kept on: private, served by BrandImageController. */
    public const string DISK = 'local';

    /**
     * What the configuration said before anything was applied.
     *
     * @var array{name: string, url: string, mail_name: mixed, rp: mixed, origins: mixed}|null
     */
    private ?array $defaults = null;

    /** Whether apply() is the one that forced https on the links. */
    private bool $forcedScheme = false;

    /** @var array<string, bool> whether the file of a picture is where the settings say, asked once per request */
    private array $present = [];

    public function __construct(private readonly Settings $settings) {}

    /*
    |--------------------------------------------------------------------------
    | Name
    |--------------------------------------------------------------------------
    */

    public function name(): string
    {
        return $this->settings->string('brand.name') ?? $this->defaults()['name'];
    }

    /**
     * The name of the configuration (APP_NAME): what an empty field goes back to.
     */
    public function configuredName(): string
    {
        return $this->defaults()['name'];
    }

    public function hasCustomName(): bool
    {
        return $this->settings->string('brand.name') !== null;
    }

    /*
    |--------------------------------------------------------------------------
    | Domain
    |--------------------------------------------------------------------------
    */

    /**
     * The domain an administrator chose and Checkin verified, or null: then APP_URL is the address.
     */
    public function domain(): ?string
    {
        return self::hostname($this->settings->string('brand.domain'));
    }

    /**
     * The domain being verified right now: trusted for the two minutes that takes at most, never
     * used in a link.
     */
    public function pendingDomain(): ?string
    {
        $since = $this->settings->get('brand.domain_pending_at');

        if (! is_int($since) || $since < now()->subSeconds(DomainCheck::SECONDS)->getTimestamp()) {
            return null;
        }

        return self::hostname($this->settings->string('brand.domain_pending'));
    }

    public function domainChangedAt(): ?Carbon
    {
        $at = $this->settings->string('brand.domain_changed_at');

        try {
            return $at === null ? null : Carbon::parse($at);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The public address of this installation, without a trailing slash: the root of every link and
     * the OpenID Connect issuer.
     */
    public function url(): string
    {
        return ($domain = $this->domain()) !== null ? 'https://'.$domain : rtrim($this->defaults()['url'], '/');
    }

    /**
     * The address of the configuration (APP_URL): it keeps answering whatever the domain chosen.
     */
    public function configuredUrl(): string
    {
        return rtrim($this->defaults()['url'], '/');
    }

    public function host(): string
    {
        return (string) parse_url($this->url(), PHP_URL_HOST);
    }

    /**
     * Every host this installation answers at: the one of APP_URL, the chosen domain, the one being
     * verified and those of CHECKIN_TRUSTED_HOSTS. Requests for any other name are refused.
     *
     * @return list<string>
     */
    public function hosts(): array
    {
        $extra = array_map(fn (mixed $host): ?string => self::hostname(is_string($host) ? $host : null), (array) config('checkin.security.trusted_hosts', []));

        return array_values(array_unique(array_filter([
            self::hostname((string) parse_url($this->configuredUrl(), PHP_URL_HOST)),
            $this->domain(),
            $this->pendingDomain(),
            ...$extra,
        ])));
    }

    /**
     * A host name as it is compared and stored — lower case, no port, no trailing dot — or null
     * when it is not a plain DNS name (an address, a path, a wildcard, something with spaces).
     */
    public static function hostname(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $host = Str::lower(rtrim(trim($value), '.'));

        if ($host === '' || strlen($host) > 253 || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        return preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host) === 1 ? $host : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Colours
    |--------------------------------------------------------------------------
    */

    public function primary(): string
    {
        return Color::normalize($this->settings->get('brand.primary')) ?? self::DEFAULT_PRIMARY;
    }

    /**
     * The second colour of the sign-in panel: chosen, or a lighter tint of the first.
     */
    public function secondary(): string
    {
        return Color::normalize($this->settings->get('brand.secondary'))
            ?? ($this->primary() === self::DEFAULT_PRIMARY ? self::DEFAULT_SECONDARY : Color::mix($this->primary(), '#ffffff', 0.35));
    }

    public function panel(): string
    {
        return Color::normalize($this->settings->get('brand.panel')) ?? self::DEFAULT_PANEL;
    }

    public function hasCustomColors(): bool
    {
        return Color::normalize($this->settings->get('brand.primary')) !== null
            || Color::normalize($this->settings->get('brand.secondary')) !== null
            || Color::normalize($this->settings->get('brand.panel')) !== null;
    }

    /**
     * The three colours of the picture drawn on the sign-in panel.
     *
     * @return array{a: string, b: string, c: string, bg: string}
     */
    public function door(): array
    {
        return [
            'a' => $this->primary(),
            'b' => $this->secondary(),
            'c' => $this->secondary() === self::DEFAULT_SECONDARY ? self::DEFAULT_PALE : Color::mix($this->secondary(), '#ffffff', 0.6),
            'bg' => $this->panel(),
        ];
    }

    /**
     * The colours of the padlock — the logo until one is uploaded (logoImage()): Checkin's pinks,
     * or the same drawing in the brand colours.
     *
     * @return array{ground: string, body: string, cheek: string, badge: string}
     */
    public function padlock(): array
    {
        if (! $this->hasCustomColors()) {
            return ['ground' => '#1f0a16', 'body' => '#ec4899', 'cheek' => '#f9a8d4', 'badge' => '#fbcfe8'];
        }

        $primary = $this->primary();

        return [
            'ground' => Color::mix($primary, '#000000', 0.86),
            'body' => Color::readable($primary, Color::mix($primary, '#000000', 0.86), '#ffffff', 3.0),
            'cheek' => Color::mix($primary, '#ffffff', 0.55),
            'badge' => Color::mix($primary, '#ffffff', 0.78),
        ];
    }

    /**
     * The shades the interface needs, light and dark, each one checked for contrast: a brand colour
     * too pale for white text gets dark text, one too dark for the dark theme is lightened there.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function palette(): array
    {
        $primary = $this->primary();
        $accentDark = Color::readable(Color::mix($primary, '#ffffff', 0.35), '#171717', '#ffffff');

        return [
            'light' => [
                '--color-accent' => $primary,
                '--color-accent-content' => Color::readable(Color::mix($primary, '#000000', 0.12), '#ffffff', '#000000'),
                '--color-accent-foreground' => Color::foreground($primary),
            ],
            'dark' => [
                '--color-accent' => $accentDark,
                '--color-accent-content' => Color::readable(Color::mix($primary, '#ffffff', 0.6), '#171717', '#ffffff'),
                '--color-accent-foreground' => Color::contrast($accentDark, '#ffffff') >= 4.5 ? '#ffffff' : Color::mix($primary, '#000000', 0.88),
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Typeface
    |--------------------------------------------------------------------------
    */

    public function font(): Font
    {
        return Font::tryFrom((string) $this->settings->string('brand.font')) ?? Font::DEFAULT;
    }

    /*
    |--------------------------------------------------------------------------
    | The sign-in page
    |--------------------------------------------------------------------------
    */

    /**
     * The picture of the sign-in panel, when one was uploaded.
     *
     * @return array{path: string, mime: string, hash: string, width: int, height: int}|null
     */
    public function image(): ?array
    {
        return $this->picture(BrandImage::SIGN_IN);
    }

    /**
     * Its address carries the hash of the file: browsers keep it for a year and a new picture is a new address.
     */
    public function imageUrl(): ?string
    {
        return $this->pictureUrl(BrandImage::SIGN_IN);
    }

    /*
    |--------------------------------------------------------------------------
    | Pictures: the logo, the icon, the sign-in page
    |--------------------------------------------------------------------------
    */

    /**
     * A picture uploaded in Administration → Branding (App\Branding\BrandImage), when there is one.
     *
     * @return array{path: string, mime: string, hash: string, width: int, height: int}|null
     */
    public function picture(string $kind): ?array
    {
        $picture = BrandImage::isKind($kind) ? $this->settings->get(BrandImage::setting($kind)) : null;

        if (! is_array($picture) || ! is_string($picture['path'] ?? null) || ! is_string($picture['hash'] ?? null)) {
            return null;
        }

        if (! is_string($picture['mime'] ?? null) || ! in_array($picture['mime'], BrandImage::MIMES, true)) {
            return null;
        }

        // A file that is gone — a database restored without its folder — is no picture: the page
        // goes back to what Checkin draws by itself instead of showing a hole.
        $this->present[$picture['path']] ??= (bool) rescue(fn (): bool => Storage::disk(self::DISK)->exists($picture['path']), false, report: false);

        if (! $this->present[$picture['path']]) {
            return null;
        }

        return [
            'path' => $picture['path'],
            'mime' => $picture['mime'],
            'hash' => $picture['hash'],
            'width' => max(0, (int) ($picture['width'] ?? 0)),
            'height' => max(0, (int) ($picture['height'] ?? 0)),
        ];
    }

    /**
     * Where a picture is served: a path of this installation that carries the hash of the file.
     */
    public function pictureUrl(string $kind): ?string
    {
        return ($picture = $this->picture($kind)) === null ? null : route('branding.image', ['kind' => $kind, 'hash' => $picture['hash']], false);
    }

    /**
     * The logo that takes the place of the padlock, when one was uploaded.
     *
     * @return array{path: string, mime: string, hash: string, width: int, height: int}|null
     */
    public function logoImage(): ?array
    {
        return $this->picture(BrandImage::LOGO);
    }

    public function logoUrl(): ?string
    {
        return $this->pictureUrl(BrandImage::LOGO);
    }

    /**
     * The logo for the dark theme: only beside a logo — alone it would have no light counterpart.
     */
    public function logoDarkUrl(): ?string
    {
        return $this->logoImage() === null ? null : $this->pictureUrl(BrandImage::LOGO_DARK);
    }

    /**
     * A logo much wider than tall is a wordmark: it already says the name, so none is written beside it.
     */
    public function logoIsWide(): bool
    {
        $logo = $this->logoImage();

        return $logo !== null && $logo['height'] > 0 && $logo['width'] >= BrandImage::WIDE * $logo['height'];
    }

    /**
     * The icon of the browser tab, when one was uploaded.
     *
     * @return array{url: string, type: string}|null
     */
    public function favicon(): ?array
    {
        $icon = $this->picture(BrandImage::FAVICON);

        return $icon === null ? null : ['url' => (string) $this->pictureUrl(BrandImage::FAVICON), 'type' => $icon['mime']];
    }

    /**
     * The motto of the sign-in panel: a first line, and a second one in the brand colours.
     *
     * @return array{string, string|null}
     */
    public function headline(): array
    {
        $headline = $this->settings->string('brand.headline');

        if ($headline === null) {
            return [__('One account.'), __('Every app.')];
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $headline) ?: []), fn (string $line): bool => $line !== ''));

        return [$lines[0] ?? $headline, isset($lines[1]) ? implode(' ', array_slice($lines, 1)) : null];
    }

    public function caption(): string
    {
        return $this->settings->string('brand.caption')
            ?? __('Sign in once, with a passkey, and open every app of the family you may use.');
    }

    public function privacyUrl(): ?string
    {
        return self::link($this->settings->string('brand.privacy_url'));
    }

    public function termsUrl(): ?string
    {
        return self::link($this->settings->string('brand.terms_url'));
    }

    /**
     * An http(s) address, or nothing: what is stored is checked again before it becomes a link.
     */
    public static function link(?string $url): ?string
    {
        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(Str::lower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }

    /*
    |--------------------------------------------------------------------------
    | The style sheet
    |--------------------------------------------------------------------------
    */

    /**
     * Whether the pages need anything beyond the built style sheet.
     */
    public function isCustomized(): bool
    {
        return $this->hasCustomColors() || $this->font() !== Font::DEFAULT;
    }

    /**
     * The custom properties that carry the brand into the built style sheet. Every value is a colour
     * this class computed or a font stack from App\Branding\Font: nothing typed by a person reaches CSS.
     */
    public function css(): string
    {
        $rules = [];
        $root = [];

        if ($this->font() !== Font::DEFAULT) {
            $root['--font-sans'] = $this->font()->stack();
        }

        if ($this->hasCustomColors()) {
            $palette = $this->palette();
            $door = $this->door();
            $root += $palette['light'];

            $rules[] = '.dark{'.self::declarations($palette['dark']).'}';
            $rules[] = '.door-art{'.self::declarations([
                '--door-a' => $door['a'],
                '--door-b' => $door['b'],
                '--door-c' => $door['c'],
                '--door-bg' => $door['bg'],
            ]).'}';
        }

        if ($root !== []) {
            array_unshift($rules, ':root{'.self::declarations($root).'}');
        }

        return implode('', $rules);
    }

    /**
     * @param  array<string, string>  $properties
     */
    private static function declarations(array $properties): string
    {
        return implode(';', array_map(fn (string $name, string $value): string => $name.':'.$value, array_keys($properties), $properties));
    }

    /*
    |--------------------------------------------------------------------------
    | Applying it
    |--------------------------------------------------------------------------
    */

    /**
     * Carries the name and the domain into the configuration the rest of the application reads:
     * the name of the pages and of the emails, the root of the links, the relying party of the
     * passkeys. Safe to call any number of times.
     */
    public function apply(): void
    {
        $defaults = $this->defaults();
        $name = $this->name();

        config(['app.name' => $name]);

        // "From: Checkin" follows the name, unless the mailer was given a name of its own.
        if ($defaults['mail_name'] === $defaults['name']) {
            config(['mail.from.name' => $name]);
        }

        if (($domain = $this->domain()) === null) {
            config([
                'app.url' => $defaults['url'],
                'passkeys.relying_party_id' => $defaults['rp'],
                'passkeys.allowed_origins' => $defaults['origins'],
            ]);
            URL::forceRootUrl(null);

            if ($this->forcedScheme) {
                URL::forceScheme(null);
                $this->forcedScheme = false;
            }

            return;
        }

        config([
            'app.url' => 'https://'.$domain,
            'passkeys.relying_party_id' => $domain,
            'passkeys.allowed_origins' => ['https://'.$domain],
        ]);

        URL::forceRootUrl('https://'.$domain);
        URL::forceScheme('https');
        $this->forcedScheme = true;
    }

    /**
     * @return array{name: string, url: string, mail_name: mixed, rp: mixed, origins: mixed}
     */
    private function defaults(): array
    {
        return $this->defaults ??= [
            'name' => (string) config('app.name', 'Checkin'),
            'url' => (string) config('app.url'),
            'mail_name' => config('mail.from.name'),
            'rp' => config('passkeys.relying_party_id'),
            'origins' => config('passkeys.allowed_origins'),
        ];
    }

    /**
     * Forgets what was read, after a change.
     */
    public function refresh(): void
    {
        $this->present = [];
        $this->settings->flush();
        $this->apply();
    }
}

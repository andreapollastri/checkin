<?php

namespace App\Models;

use App\Access\EmailDomains;
use App\Enums\ClientAccess;
use App\Oidc\IdTokenBuilder;
use Database\Factories\ClientFactory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Laravel\Passport\Client as PassportClient;
use Laravel\Passport\Scope;

/**
 * An application that signs people in through Checkin (an OAuth 2.0 / OpenID Connect client).
 *
 * @property string $id
 * @property string $name
 * @property string|null $slug
 * @property string|null $description
 * @property string|null $launch_url the URL opened from the dashboard; a product of the family: its /auth/sso/checkin; with the client package: the app's /auth/checkin/redirect
 * @property bool $trusted first-party: no consent screen
 * @property ClientAccess $access
 * @property int $sort
 * @property list<string>|null $default_roles the `roles` claim of everyone who has no roles of their own here
 * @property list<string>|null $allowed_email_domains only addresses in these domains sign in; null: any (App\Access\EmailDomains)
 * @property list<string> $redirect_uris
 * @property list<string> $grant_types
 * @property bool $revoked
 */
class Client extends PassportClient
{
    protected static function newFactory(): ClientFactory
    {
        return ClientFactory::new();
    }

    protected static function booted(): void
    {
        static::creating(function (Client $client): void {
            $client->slug ??= Str::slug($client->name);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'trusted' => 'boolean',
            'access' => ClientAccess::class,
            'sort' => 'integer',
            'default_roles' => 'array',
            'allowed_email_domains' => 'array',
        ]);
    }

    /**
     * People explicitly allowed to use the application.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_user')->withPivot('roles')->withTimestamps();
    }

    /**
     * @return HasMany<AccessLog, $this>
     */
    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class);
    }

    public function isOpenToEveryone(): bool
    {
        return $this->access === ClientAccess::Everyone;
    }

    /**
     * The e-mail domains the application is kept to; none: every address.
     *
     * @return list<string>
     */
    public function emailDomains(): array
    {
        return EmailDomains::parse($this->allowed_email_domains);
    }

    /**
     * Is the address in one of the domains of the application? It comes on top of "everyone" and
     * "assigned people": an assigned person with an address outside does not come in.
     */
    public function admitsEmail(?string $email): bool
    {
        return EmailDomains::match($this->allowed_email_domains, $email);
    }

    /**
     * The name this server has in a product of the family. It is part of the callback the product
     * uses, `/auth/sso/{name}/callback`, so its .env must repeat the one registered here.
     */
    public function ssoProviderName(): string
    {
        foreach ($this->redirect_uris as $uri) {
            if (preg_match('~/auth/sso/([^/]+)/callback$~', $uri, $matches) === 1) {
                return $matches[1];
            }
        }

        return 'checkin';
    }

    /**
     * The .env of a product of the family (Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter, Studio).
     */
    public function productEnvironment(string $plainSecret): string
    {
        return implode("\n", [
            'SSO_OIDC_SLUG='.$this->ssoProviderName(),
            'SSO_OIDC_NAME=Checkin',
            'SSO_OIDC_ISSUER='.IdTokenBuilder::issuer(),
            'SSO_OIDC_CLIENT_ID='.$this->getKey(),
            'SSO_OIDC_CLIENT_SECRET='.$plainSecret,
            'SSO_OIDC_SCOPES="openid profile email roles"',
            'SSO_OIDC_ROLE_CLAIM=roles',
        ]);
    }

    /**
     * The .env of any other Laravel application, with andreapollastri/checkin-client.
     */
    public function packageEnvironment(string $plainSecret): string
    {
        return implode("\n", [
            'CHECKIN_URL='.IdTokenBuilder::issuer(),
            'CHECKIN_CLIENT_ID='.$this->getKey(),
            'CHECKIN_CLIENT_SECRET='.$plainSecret,
        ]);
    }

    /**
     * First-party applications skip the consent screen.
     *
     * @param  Scope[]  $scopes
     */
    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return $this->trusted;
    }

    /**
     * The origins (scheme + host + port) of the registered redirect URIs.
     *
     * @return list<string>
     */
    public function allowedOrigins(): array
    {
        return array_values(collect($this->redirect_uris)
            ->map(fn (string $uri): ?string => self::originOf($uri))
            ->filter()
            ->unique()
            ->all());
    }

    /**
     * May the browser be sent to this URL after signing out?
     */
    public function allowsPostLogoutRedirect(string $url): bool
    {
        $origin = self::originOf($url);

        return $origin !== null && in_array($origin, $this->allowedOrigins(), true);
    }

    public static function originOf(string $url): ?string
    {
        $parts = parse_url($url);

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));
    }
}

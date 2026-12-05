# Integrating applications

## The products of the family (built-in single sign-on)

Boogle, Hackly, IndieStats, Johnny, Newsletter and Studio speak OpenID Connect natively: no package to install.

1. On Checkin, **Register application** with the redirect URI the product shows (*{product}/auth/sso/checkin/callback*, the name of the provider in the product) and, for the launcher, its sign-in page as launch URL. Copy the client id and the secret.
2. In the product, **Single sign-on → Add provider → Checkin**: issuer = Checkin's URL (`https://checkin.example.com`), client id and secret, scopes `openid profile email roles`.
3. **Roles**: *Role claim* `roles`, then one rule per value — for example `admin → Administrator`, `member → Member` (Boogle), `pm → PM`, `client → Client` (Studio). Give each person their roles on Checkin (Applications → Roles), or default roles to everyone. Turn on *Keep roles in sync* to apply them at every sign-in (the last administrator of the product is never demoted).
4. Leave *Ask for the second factor of the product* off: Checkin already asked for one (`amr` contains `mfa`). With *Single sign-on only*, passwords stay for the product's administrators.

The same settings fit the `.env` of every product: `SSO_OIDC_ISSUER`, `SSO_OIDC_CLIENT_ID`, `SSO_OIDC_CLIENT_SECRET`, `SSO_OIDC_SCOPES="openid profile email roles"`, `SSO_OIDC_ROLE_CLAIM=roles`, `SSO_OIDC_ROLE_MAP="admin=admin,member=member"`.

## Other Laravel apps (the client package)

```bash
composer require andreapollastri/checkin-client
php artisan checkin:install && php artisan migrate
```

```dotenv
CHECKIN_URL=https://checkin.example.com
CHECKIN_CLIENT_ID=…
CHECKIN_CLIENT_SECRET=…
```

Register the app on Checkin with redirect URI `{app}/auth/checkin/callback` and launch URL `{app}/auth/checkin/redirect`. Then add the button. Package documentation: [checkin-client README](https://github.com/andreapollastri/checkin-client#readme).

### Studio (Fortify + Livewire + Flux)

`resources/views/pages/auth/login.blade.php`, after the password form:

```blade
@if (\Checkin\Facade::isEnabled())
    <flux:button :href="route('checkin.redirect')" variant="outline" icon="key" class="w-full">
        {{ \Checkin\Facade::label() }}
    </flux:button>
@endif
```

Studio is invite-only on its own; with Checkin, the invitation is the assignment on the Checkin side (`access = assigned`). New people get Studio's default role (`dev`). Set `CHECKIN_AUTO_CREATE_USERS=false` in Studio if you prefer to create them by hand first.

### Hackly (Filament 5)

`app/Providers/Filament/AdminPanelProvider.php`:

```php
use Checkin\Filament\CheckinPlugin;

->login()
->plugin(CheckinPlugin::make())
```

Hackly's `User` uses UUID primary keys and Filament's own MFA; both are fine. Sign-ins through Checkin bypass Filament's MFA challenge (the second factor was verified by Checkin).

### Boogle (custom login + Google2FA)

`resources/views/auth/login.blade.php`, after the form:

```blade
@if (\Checkin\Facade::isEnabled())
    <x-checkin-button class="inline-flex w-full items-center justify-center rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50" />
@endif
@error('checkin') <p class="mt-3 text-xs text-red-600">{{ $message }}</p> @enderror
```

Boogle's `twofactor` middleware expects `session('auth.2fa.passed')`; the listener `App\Listeners\MarkCheckinLoginAsTwoFactorPassed` sets it on `Checkin\Events\LoggedIn` (auto-discovered).

### IndieStats (Fortify + Bootstrap)

`resources/views/auth/login.blade.php`, after the form:

```blade
@if (\Checkin\Facade::isEnabled())
    <x-checkin-button class="btn btn-outline-secondary w-100 d-flex align-items-center justify-content-center" />
@endif
```

New people get IndieStats' default role (`base`); promote them to `admin` in IndieStats as needed.

### Any other Filament project

Same as Hackly: `->plugin(CheckinPlugin::make())`. Options: `->label()`, `->before()`, `->color()`, `->icon()`, `->divider(false)`.

## Local development

`php artisan db:seed` on Checkin registers Studio, Hackly, Boogle and IndieStats with fixed credentials and these callback origins: `https://{app}.test`, `http://{app}.test`, `http://localhost`, `http://localhost:8000`, `http://127.0.0.1:8000`, `http://127.0.0.1:8765`. Paste the printed `SSO_OIDC_*` lines (or, with the package, `CHECKIN_*`) in each project's `.env` with `CHECKIN_URL=https://checkin.test`, then `php artisan checkin:status` in the project.

Checkin itself must run over HTTPS (`herd secure checkin`) for passkeys; the applications may stay on HTTP locally.

## Third-party OpenID Connect clients

Any client that supports discovery works. Typical settings:

| Setting | Value |
| :--- | :--- |
| Issuer / discovery URL | `https://checkin.example.com` / `https://checkin.example.com/.well-known/openid-configuration` |
| Client id / secret | from the admin panel |
| Scopes | `openid profile email` (and `roles` for the roles claim) |
| Redirect URI | the one the tool documents, registered exactly on Checkin |
| Username claim | `preferred_username` or `email`; user id claim `sub` |
| PKCE | S256 |

Examples: Grafana (`[auth.generic_oauth]`, `auth_url`/`token_url`/`api_url` from discovery), Portainer (OAuth → Custom), Gitea/Forgejo (OpenID Connect), Nextcloud (user_oidc), Proxmox (OpenID Connect realm), Outline, MinIO. Mark these applications *untrusted* if you want people to see the consent screen the first time.

## Switching an app from the path repository to the published package

Local projects point `composer.json` to `../checkin-client` (`repositories` → `path`). Once the package is on Packagist (or reachable as a VCS repository), remove the `repositories` entry and require a version: `composer require andreapollastri/checkin-client:^1.0`.

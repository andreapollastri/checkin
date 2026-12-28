# Integrating applications

## The products of the family (built-in single sign-on)

Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter and Studio speak OpenID Connect natively: no package to install. Each one is written out, ready to copy, in [Examples](examples.md).

1. On Checkin, **Register application** with the redirect URI the product shows (*{product}/auth/sso/checkin/callback*, the name of the provider in the product) and, for the launcher, the launch URL *{product}/auth/sso/checkin*. Copy the client id and the secret.
2. In the product, **Single sign-on → Add provider → Checkin**: issuer = Checkin's URL (`https://checkin.example.com`), client id and secret, scopes `openid profile email roles`.
3. **Roles**: *Role claim* `roles`, then one rule per value — for example `admin → Administrator`, `member → Member` (Boogle), `pm → PM`, `client → Client` (Studio). Give each person their roles on Checkin (Applications → Roles), or default roles to everyone. Turn on *Keep roles in sync* to apply them at every sign-in (the last administrator of the product is never demoted).
   Hackly has no roles — whoever signs in administers it —: set it to *Assigned people only* on Checkin and assign the people who may. The roles of every product and their map: [Roles](../README.md#roles).
4. Leave *Ask for the second factor of the product* off: Checkin already asked for one (`amr` contains `mfa`). With *Single sign-on only*, passwords stay for the product's administrators.

The same settings fit the `.env` of every product. Checkin prints the first seven when it registers the application:

```dotenv
SSO_OIDC_SLUG=checkin
SSO_OIDC_NAME=Checkin
SSO_OIDC_ISSUER=https://checkin.example.com
SSO_OIDC_CLIENT_ID=…
SSO_OIDC_CLIENT_SECRET=…
SSO_OIDC_SCOPES="openid profile email roles"
SSO_OIDC_ROLE_CLAIM=roles
SSO_OIDC_ROLE_MAP="admin=admin,member=member"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

`SSO_OIDC_SLUG` is part of the callback: without it the product uses `sso`, sends people to `/auth/sso/sso/callback`, and Checkin refuses an address it does not know.

## Other Laravel apps (the client package)

For a Laravel application that has no single sign-on of its own the companion package adds the button, the callback and the account linking:

```bash
composer require andreapollastri/checkin-client
php artisan checkin:install && php artisan migrate
```

```dotenv
CHECKIN_URL=https://checkin.example.com
CHECKIN_CLIENT_ID=…
CHECKIN_CLIENT_SECRET=…
# only to use the roles: CHECKIN_SCOPES="openid profile email roles"
```

Register the app on Checkin with redirect URI `{app}/auth/checkin/callback` and launch URL `{app}/auth/checkin/redirect`. Then add the button to the sign-in page:

```blade
@if (\Checkin\Facade::isEnabled())
    <x-checkin-button class="…your button classes…" />
@endif
@error('checkin') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
```

Step by step, with Inertia and React, the roles and the pages that ask for the password again: [A Laravel application](examples.md#a-laravel-application).

A Filament panel takes the plugin instead: `->plugin(\Checkin\Filament\CheckinPlugin::make())`, with `->label()`, `->before()`, `->color()`, `->icon()`, `->divider(false)`. Sign-ins through Checkin skip the application's own second factor (Checkin verified one); listen to `Checkin\Events\LoggedIn` if the application keeps its own flag. People return to the panel, or to its sign-in page with the reason when something goes wrong. New people get the application's default role; `CHECKIN_AUTO_CREATE_USERS=false` makes the package sign in only the people who already have an account. Package documentation: [checkin-client README](https://github.com/andreapollastri/checkin-client#readme).

## Local development

`php artisan db:seed` on Checkin registers Studio, Hackly, Boogle, IndieStats, Newsletter, Johnny and Hub with fixed credentials, the launch URL `https://{app}.test/auth/sso/checkin`, and these callback origins: `https://{app}.test`, `http://{app}.test`, `http://localhost`, `http://localhost:8000`, `http://127.0.0.1:8000`, `http://127.0.0.1:8765`. Paste the printed `SSO_OIDC_*` lines in each product's `.env` with `SSO_OIDC_ISSUER=https://checkin.test` (an application with the package: `CHECKIN_*` with `CHECKIN_URL=https://checkin.test`, then `php artisan checkin:status` in it).

Checkin itself must run over HTTPS (`herd secure checkin`) for passkeys; the applications may stay on HTTP locally.

## Third-party OpenID Connect clients

Any client that supports discovery works. Typical settings:

| Setting | Value |
| :--- | :--- |
| Issuer / discovery URL | `https://checkin.example.com` / `https://checkin.example.com/.well-known/openid-configuration` |
| Client id / secret | from the admin panel |
| Endpoints, when the tool does not read discovery | `/oauth/authorize`, `/oauth/token`, `/oauth/userinfo`, `/oauth/jwks` |
| Scopes | `openid profile email` (and `roles` for the roles claim) |
| Redirect URI | the one the tool documents, registered exactly on Checkin |
| Username claim | `preferred_username` or `email`; user id claim `sub` |
| PKCE | S256 |

[Grafana](examples.md#grafana) is written out in the examples. The same values go in Portainer (OAuth → Custom), Gitea/Forgejo (OpenID Connect), Nextcloud (user_oidc), Proxmox (OpenID Connect realm), Outline, MinIO. Mark these applications *untrusted* if you want people to see the consent screen the first time.

## From a repository entry to the published package

An application that took the package from a folder (`path`) or from GitHub (`vcs`) has a `repositories` entry in its `composer.json`. Remove it and take the package from Packagist:

```bash
composer config --unset repositories.checkin-client
composer require andreapollastri/checkin-client:^1.0
```

The name after `repositories.` is the one in your `composer.json`; an entry without a name is removed by hand. `CHECKIN_URL` has no default any more: set it.

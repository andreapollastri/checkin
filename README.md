<p align="center"><img src="public/favicon.svg" width="96" alt="Checkin"></p>

# Checkin

[![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9)](https://livewire.laravel.com/)
[![License](https://img.shields.io/badge/License-MIT-005f73)](LICENSE)

> **One account for every application.** A self-hosted identity portal: passkeys, security keys, authenticator apps and codes by email in front, OpenID Connect behind. Documentation and screenshots: **[checkin.web.ap.it](https://checkin.web.ap.it/)**.

Checkin is a Laravel 13 application that acts as an **OpenID Connect provider** (on top of Laravel Passport) with a **launcher** for people and an **administration** area for administrators, all in one Livewire + Flux interface. It keeps itself up to date like the other applications of the family. The products of the family (Boogle, Hackly, IndieStats, Johnny, Newsletter, Studio) sign in with it out of the box — *Single sign-on → Add provider → Checkin* — and receive the roles of each person; any other application uses a standard OpenID Connect client or the companion package [`andreapollastri/checkin-client`](https://github.com/andreapollastri/checkin-client).

---

## Contents

- [What you get](#what-you-get)
- [Architecture](#architecture)
- [Requirements](#requirements)
- [Local setup](#local-setup)
- [Registering an application](#registering-an-application)
- [Who can sign in where](#who-can-sign-in-where)
- [Roles](#roles)
- [OpenID Connect endpoints](#openid-connect-endpoints)
- [Administration](#administration)
- [Updates](#updates)
- [Artisan commands](#artisan-commands)
- [Configuration](#configuration)
- [Production](#production)
- [Testing](#testing)
- [Documentation](#documentation)
- [License](#license)

---

## What you get

| Area | Details |
| :--- | :--- |
| **Sign-in** | E-mail + password, **passkeys / security keys** (WebAuthn: Touch ID, Face ID, iCloud Keychain, YubiKey…) with or without the password, password reset, e-mail verification, password confirmation for sensitive actions — all via Laravel Fortify |
| **Second factor** | After the password: the **authenticator app** (QR code, recovery codes), a **passkey or security key** of the same account, or a **code by email**. Required of the administrators by default (`CHECKIN_REQUIRE_SECOND_FACTOR`: `none`, `admins`, `everyone`) |
| **Brute force** | Per-minute rate limits, plus locks per account (from anywhere) and per address that double at every new lock; Administration → Security lists and lifts them |
| **Sessions** | Idle and absolute lifetimes, a bounded "remember me", closed when the password changes; a suspension signs the account out everywhere at once — browsers and the tokens of every application |
| **Hardened by default** | A Content-Security-Policy with a nonce, frames refused, HSTS, host-only cookies; requests for a host that is not the installation's are refused; the administration asks for the password again — see [docs/security.md](docs/security.md) |
| **Notifications** | Emails for sign-ins from new devices and for locked accounts, with a **"This was not me"** link that signs the account out everywhere and sends a new-password link; alerts to the administrators |
| **Google, GitHub, Microsoft** | Optional, per provider (Laravel Socialite): sign in with a connected external account instead of the password; never creates accounts, the second factor still asked — see [docs/social-login.md](docs/social-login.md) |
| **Single sign-on** | OAuth 2.0 Authorization Code with **PKCE** and **OpenID Connect**: discovery, RS256 ID tokens with `nonce`/`at_hash` and the real `amr`/`acr`/`auth_time` of the sign-in, JWKS, UserInfo, RP-initiated logout |
| **Roles** | Per application: default roles and each person's roles, sent in the `roles` claim (scope `roles`) for the application to map onto its own |
| **Access control** | Each application is *open to everyone* or *restricted to assigned people*, and can be kept to your **e-mail domains**; so can the whole installation; people can be suspended; first-party ("trusted") apps skip the consent screen |
| **Launcher** | `/dashboard` lists the applications a person may open and nudges them to add a second factor |
| **Administration** | `/admin`, in the same sidebar: people (roles, invitations, 2FA/passkey status, suspension, assignments), applications (credentials, redirect URIs, access, roles), audit log, security, overview, updates |
| **Audit log** | Every sign-in, failure, lock, second-factor change, token issued, access denied, and every change an administrator made (by whom); filters and CSV export. **Tamper-evident**: each entry chained to the one before, checked every night, and forwarded to a log collector if you name one |
| **Branding** | Administration → Branding: your name, your logo and icon, colours, typeface (served by your installation), the picture and the words of the sign-in page, your privacy notice — the domain it all answers at, verified before it is used, and the e-mail domains that may have an account — see [docs/branding.md](docs/branding.md) |
| **GDPR** | Retention for the audit log, locks and unverified accounts; shortened addresses; pseudonyms for deleted accounts; *Download my data* for every person; no third party in a page |
| **Compliance** | The controls and the evidence an auditor asks of an identity system — GDPR, NIS2, SOC 2, ISO/IEC 27001 — mapped in [docs/compliance.md](docs/compliance.md), with what stays with you |
| **Updates** | Self-updating from the GitHub releases (stable) or `main` (beta), nightly or on demand, with database backup and rollback — the same updater as Boogle, Hackly and IndieStats |

![The launcher: the applications a person may open, one click each](docs/img/shots/dashboard-1080.webp)

---

## Architecture

```
                      ┌─────────────────────────── Checkin (this app) ───────────────────────────┐
                      │                                                                           │
  Browser ──────────▶ │  Fortify ── login / passkeys / 2FA ── session (web guard)                 │
                      │      │                                                                    │
                      │      ▼                                                                    │
  App ◀── code ────── │  /oauth/authorize ── EnsureUserMayUseClient ── Passport AuthorizationCtl  │
  App ──── code ────▶ │  /oauth/token ──── App\Oidc\AuthCodeGrant (nonce) ── IdTokenResponse      │
  App ◀── tokens ──── │                     access_token (Passport JWT) + id_token (RS256)        │
  App ──── bearer ──▶ │  /oauth/userinfo ── auth:api (Passport guard) ── Claims                   │
  App ─────────────▶  │  /.well-known/openid-configuration · /oauth/jwks · /oauth/logout          │
                      │                                                                           │
                      │  Livewire /admin ── People · Applications · Audit log · Security · Updates│
                      └───────────────────────────────────────────────────────────────────────────┘
```

- **`app/Oidc/`** — the OpenID Connect layer over Passport: a nonce-aware authorization code grant, the ID token response, claims, keys (JWKS/kid from Passport's RSA key).
- **`app/Http/Controllers/Oidc/`** — discovery, JWKS, UserInfo and end-session endpoints.
- **`app/Http/Middleware/EnsureUserMayUseClient`** — the access check on `/oauth/authorize`.
- **`routes/oauth.php`** — Passport's routes, declared by hand (`Passport::ignoreRoutes()`) so the middleware can sit on them; loaded without the `web` group.
- **`app/Models/Client`** — Passport's client plus `slug`, `description`, `launch_url`, `trusted`, `access`, `sort` and the people assigned.
- **`resources/views/pages/admin/`** — the administration pages (Livewire 4 single-file components, Flux UI).
- **`app/Updates/`** — the self-updater (`app:update`).

Read [docs/architecture.md](docs/architecture.md) for the full picture and the reasons behind the choices (why OIDC and not SAML, why Passport, how the nonce travels).

---

## Requirements

- PHP 8.6 (8.4.1 or newer) with `openssl`
- A database (SQLite is fine locally; MySQL/PostgreSQL in production)
- Node 20.19+ or 22.12+ to build the assets
- **HTTPS**, even locally: WebAuthn (passkeys and security keys) only works in a secure context. With Laravel Herd: `herd secure checkin`.

---

## Local setup

```bash
git clone … checkin && cd checkin
composer install
cp .env.example .env            # then set CHECKIN_ADMIN_EMAIL / CHECKIN_ADMIN_PASSWORD
php artisan key:generate
php artisan passport:keys       # RSA key pair in storage/ (git-ignored)
php artisan migrate
php artisan db:seed             # first administrator + the local applications (non-production only)
npm install && npm run build
herd secure checkin             # https://checkin.test
```

Sign in at `https://checkin.test/login`, open **Security** and add a passkey (or a security key) and/or TOTP, then find **Administration** in the sidebar.

`db:seed` registers the local products of the family — **Studio, Hackly, Boogle, IndieStats, Newsletter, Johnny, Hub** — with fixed client ids and secrets for `*.test`, `localhost` and `127.0.0.1` callbacks (`/auth/sso/checkin/callback` and the package's `/auth/checkin/callback`), assigns them to the administrator with the role `admin` (everyone else gets the product's default role: `dev` in Studio, `member` in Boogle and Hub, `base` in IndieStats, `editor` in Newsletter, `user` in Johnny), and prints the `SSO_OIDC_*` lines to paste in each product's `.env` — client id, secret and role map — with `SSO_OIDC_ISSUER=https://checkin.test`. Re-running the seeder is safe.

---

## Registering an application

From **Administration → Applications → Register application** or the command line:

```bash
php artisan checkin:client "Boogle" \
    --redirect=https://boogle.example.com/auth/sso/checkin/callback \
    --launch=https://boogle.example.com/auth/sso/checkin \
    --everyone        # optional: otherwise only assigned people may sign in
```

Both print the client id and the secret (shown once, stored hashed), with the lines to paste in the `.env` of the application. Then:

- **A product of the family** (Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter, Studio) has single sign-on built in: *Single sign-on → Add provider → Checkin*, with Checkin's URL as issuer, the client id and secret, the scopes `openid profile email roles` and the role claim `roles` — or the printed `SSO_OIDC_*` lines in its `.env`, `SSO_OIDC_SLUG=checkin` included: it is what makes the callback `/auth/sso/checkin/callback`.
- **Another Laravel application** takes the companion package — `composer require andreapollastri/checkin-client`, `php artisan checkin:install` — and `<x-checkin-button />` in its login view, or `CheckinPlugin::make()` in its Filament panel, with `CHECKIN_URL`, `CHECKIN_CLIENT_ID` and `CHECKIN_CLIENT_SECRET`.
- **Any other OpenID Connect client** (Grafana, Portainer, Gitea, Nextcloud…) uses the discovery URL `https://checkin.example.com/.well-known/openid-configuration`.

Step by step, with the roles: [docs/integration.md](docs/integration.md). Ready to copy, product by product — Boogle, Studio, Hub, Grafana and the others: [docs/examples.md](docs/examples.md).

![Administration → Applications: every application, who may sign in, and its people](docs/img/shots/admin-applications-1080.webp)

**Redirect URIs** must match exactly (scheme, host, port, path). The **launch URL** is what the launcher opens, and signs the person straight in: for a product of the family its `/auth/sso/checkin` (the name of the provider in the product), with the client package the app's `/auth/checkin/redirect`.

---

## Who can sign in where

| Setting | Effect |
| :--- | :--- |
| Application **access = Everyone** | Any active Checkin account signs in |
| Application **access = Assigned people only** | Only the people listed on the application (or on the person's page) |
| Application **trusted** | No consent screen (first-party). Untrusted apps ask once, then remember |
| Application **disabled** | Nobody; the app receives `invalid_client` |
| Person **suspended** | Nobody signs in with that account, anywhere, from that moment: its sessions end, and the tokens of every application are revoked |
| Person with an **unconfirmed e-mail** | Signs in to Checkin, but to no application until the address is confirmed: nobody is handed an address that may be somebody else's |
| Person **role = Administrator** | Access to `/admin` |

A refused person sees a friendly "You cannot use X" page (logged as *App access denied*) with a way back to the app, which receives the standard `error=access_denied` redirect.

![The consent screen of an untrusted application: what it will know, asked once](docs/img/shots/consent-1080.webp)

---

## Roles

Checkin does not decide what a person may do inside an application: it tells the application which roles the person has there, and the application maps them onto its own.

1. **On Checkin** — *Administration → Applications →* the application *→ Roles*: the **default roles** (for everyone without roles of their own there) and the **roles of each person**, comma separated (`admin`, or `pm, billing`).
2. **In the tokens** — an application that asks for the `roles` scope finds them in the `roles` claim of the ID token and of UserInfo: `"roles": ["admin"]`.
![An application on Checkin: who can sign in, its default roles and the roles of each person](docs/img/shots/admin-application-1080.webp)

3. **In the application** — a product of the family: *Single sign-on → Checkin → Role claim* `roles`, one rule per value, a default role for everyone else, and *Keep roles in sync* to apply them at every sign-in (the last administrator is never demoted). Or in its `.env`: `SSO_OIDC_ROLE_CLAIM=roles`, `SSO_OIDC_ROLE_MAP="admin=admin,member=member"`, `SSO_OIDC_SYNC_ROLES=true`. An application with the client package reads `$identity->roles()` ([an example](docs/examples.md#the-roles)). Any other client maps a claim onto its roles its own way (Grafana: `role_attribute_path = contains(roles[*], 'admin') && 'Admin' || 'Viewer'`).

| Product | Its roles | Role map |
| :--- | :--- | :--- |
| Studio | `admin`, `pm`, `dev`, `client` | `admin=admin,pm=pm,dev=dev,client=client` |
| Boogle | `admin`, `member` | `admin=admin,member=member` |
| IndieStats | `admin`, `base` (only the sites assigned) | `admin=admin,base=base` |
| Newsletter | `Administrator`, `Manager`, `Editor`, `Analyst`, with the capital letter | `admin=Administrator,manager=Manager,editor=Editor,analyst=Analyst` |
| Johnny | `admin`, `user` | `admin=admin,user=user` |
| Hub | `admin` (the server and its people), `member`; the roles in the projects are given in Hub | `admin=admin,member=member` |
| Hackly | none: whoever signs in administers | — (use *Assigned people only* on Checkin) |

---

## OpenID Connect endpoints

| Endpoint | Path |
| :--- | :--- |
| Discovery | `GET /.well-known/openid-configuration` |
| Authorization | `GET /oauth/authorize` (`response_type=code`, PKCE `S256` only, `nonce` supported; the answer carries `iss`) |
| Token | `POST /oauth/token` (`authorization_code`, `refresh_token`, `client_credentials`; `client_secret_post`, `client_secret_basic` or public + PKCE) |
| UserInfo | `GET|POST /oauth/userinfo` (Bearer access token with `openid` scope) |
| JWKS | `GET /oauth/jwks` |
| End session | `GET|POST /oauth/logout` (`id_token_hint`, `client_id`, `post_logout_redirect_uri`, `state`) |

Scopes and claims:

| Scope | Claims |
| :--- | :--- |
| `openid` | `sub` (the person's UUID, stable for life) |
| `profile` | `name`, `preferred_username`, `updated_at` |
| `email` | `email`, `email_verified` |
| `roles` | `roles`: the person's roles in that application, or its default roles |

ID tokens are signed with Passport's RSA private key (`RS256`, `kid` = RFC 7638 thumbprint) and carry `iss`, `aud`, `iat`, `exp`, `auth_time`, `nonce`, `at_hash`, and the `amr` (`pwd`, `otp`, `hwk`, `fed`, `mfa`) and `acr` of the sign-in really made — an application can ask for a second factor. Access tokens last 1 hour, refresh tokens 14 days. Full reference: [docs/oidc.md](docs/oidc.md).

---

## Administration

Administrators (`role = admin`) get an **Administration** group in the sidebar; there is no separate login or UI. Everything is Livewire + Flux, like the rest of Checkin. Opening it asks for the password — or a passkey — again when it was last confirmed more than half an hour ago.

- **Overview** — people, applications, sign-ins (7 days), failures (24 h), people without a second factor, latest activity, update available.
- **People** — search and filters, create (with a password, or leave it empty to e-mail an invitation link), edit role/username, mark the e-mail verified, suspend (signed out everywhere, at once), assign applications, second factors (app, passkeys, codes by email) and last sign-in, reset the second factors of somebody who lost them, resend a password link, delete.
- **Applications** — register, edit redirect URIs, trusted/disabled flags, access mode and assigned people, the e-mail domains it is kept to, default roles and each person's roles, copy the client id, regenerate the secret (shown once, with the `.env` lines to paste).
- **Audit log** — sign-ins, failures, locks, second factors, tokens issued and every change an administrator made; filter by kind, event, person, application; CSV export.
- **Security** — the configuration read as an auditor would (what to fix, and how), accounts locked and addresses blocked right now (with *Unlock*), failed attempts by address, sign-ins reported as *not me*.
- **Branding** — name, logo and icon, colours, typeface, the picture and the words of the sign-in page, privacy notice and terms, the domain, and the e-mail domains that may have an account ([docs/branding.md](docs/branding.md)).

![The sign-in page of an organisation: its logo, its colours, its picture and its words beside the form](docs/img/shots/login-branded-1080.webp)
- **Updates** — see below.

---

## Updates

Checkin keeps itself up to date like Boogle, Hackly and IndieStats (`app/Updates` is the same code). Administrators find **Updates** in the sidebar: the installed release, the newest one, **Check now**, **Update to …** and **Force update**, the channel and the nightly update.

- **Channels**: *Stable* installs the release tags (`1.2.3`; `v1.2.3` and `1.2` are accepted too) and nothing in between; *Beta* follows the head of `main`.
- **Never backwards**: a build is installed only when it contains the installed one.
- **Every night** at `APP_UPDATE_TIME` (04:00 by default) while automatic updates are on; an update asked for on the page starts within a minute (`app:update pending` runs every minute). Both run from the scheduler: `* * * * * php artisan schedule:run` is required.
- **Safe**: each update backs up the database, installs the build, runs `composer install --no-dev`, builds the assets when the release does not carry `public/build`, migrates, rebuilds the caches, restarts the queue workers and checks that Checkin boots. If a step fails, the previous code and the database come back. The log of the last run is on the page and in `storage/app/updates/update.log`.
- Works for a git checkout (updated in place, maintenance mode for a moment) and for a `releases/` + `current` + `shared/` deploy (Cipi, Deployer: a new release is built next to the running one, then `current` switches).
- Off in local environments (`APP_UPDATES=false` or `APP_ENV` not `production`): update with git.

```bash
php artisan app:update status          # what the last check and the last run said (JSON)
php artisan app:update check           # what the channel would install
php artisan app:update apply [--force] # update now (--auto: only while automatic updates are on)
php artisan app:update channel stable  # or beta
php artisan app:update auto off        # or on
```

The `VERSION` file at the root is the installed version and must match the release tag.

---

## Artisan commands

| Command | Role |
| :--- | :--- |
| `checkin:admin {email?} [--name] [--password]` | Create an administrator or promote an existing person (also lifts a suspension) |
| `checkin:client {name?} --redirect=… [--launch=…] [--everyone] [--untrusted] [--domain=…] [--description=…]` | Register an application and print its credentials; `--domain` keeps it to e-mail domains |
| `checkin:domain {domain?} [--reset] [--force]` | Show the address of the installation, move it to a domain (verified first) or back to `APP_URL` |
| `checkin:email-domains {domains?*} [--clear] [--force]` | Show the e-mail domains that may have an account, keep accounts to a list (`example.com`, `*.example.com`) or admit every address again |
| `checkin:security-check [--json]` | Read the configuration as an auditor would; exit code 1 on anything critical — for a deploy script |
| `checkin:audit [verify\|seal] [--alert] [--json]` | Seal the audit log and check that no entry was changed, added or removed (nightly, with an email to the administrators) |
| `checkin:prune-accounts [--dry-run]` | Delete the accounts that never confirmed their address within `CHECKIN_UNVERIFIED_RETENTION_DAYS` (nightly) |
| `passport:keys` | Generate the RSA key pair (first install) |
| `app:update …` | Self-update (see [Updates](#updates)) |
| `passport:purge` | Remove revoked and expired tokens and codes (scheduled daily) |
| `db:seed` | First administrator from `.env` + local applications (never in production) |

---

## Configuration

| Variable | Default | Role |
| :--- | :--- | :--- |
| `APP_URL` | `https://checkin.test` | Also the OIDC **issuer** and the passkey relying-party id: must be the public HTTPS origin |
| `CHECKIN_REGISTRATION` | `false` | Allow self-registration from the login page (invite-only otherwise) |
| `CHECKIN_ADMIN_NAME/EMAIL/PASSWORD` | — | First administrator, created by `db:seed` |
| `APP_UPDATES`, `APP_UPDATE_CHANNEL`, `APP_UPDATE_AUTO`, `APP_UPDATE_TIME`, `APP_UPDATE_BACKUP`, `APP_UPDATE_COMPOSER` | on in production, `stable`, on, `04:00`, on, from `PATH` | The self-updater |
| `GOOGLE_CLIENT_ID/SECRET`, `GITHUB_CLIENT_ID/SECRET`, `MICROSOFT_CLIENT_ID/SECRET`, `MICROSOFT_TENANT` | —, `common` | Enable sign-in with that provider when both id and secret are set ([docs/social-login.md](docs/social-login.md)) |
| `CHECKIN_SOCIAL_LINK_BY_EMAIL` | `false` | Connect a Google/GitHub identity to the account with the same verified e-mail on first sign-in |
| `PASSKEYS_USER_HANDLE_SECRET` | `APP_KEY` | Set explicitly before rotating `APP_KEY`, or every passkey stops matching |
| `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY` | files in `storage/` | Keys via environment instead of files |
| `MAIL_*` | — | Invitations, password resets, e-mail verification, codes by email and security emails need a working mailer |
| `CHECKIN_REQUIRE_SECOND_FACTOR` | `admins` | `none`, `admins` or `everyone`: who must set up a second factor before anything else |
| `CHECKIN_LOCK_WINDOW_MINUTES`, `CHECKIN_LOCK_ACCOUNT_FAILURES`, `CHECKIN_LOCK_ADDRESS_FAILURES`, `CHECKIN_LOCK_MINUTES`, `CHECKIN_LOCK_MAX_MINUTES` | 15, 8, 25, 5, 1440 | Brute force: failures before an account or an address is locked, and for how long (doubling) |
| `CHECKIN_NOTIFY_NEW_DEVICE`, `CHECKIN_NOTIFY_LOCKED_ACCOUNT`, `CHECKIN_ALERT_ADMINISTRATORS` | `true` | The security emails |
| `CHECKIN_AUDIT_RETENTION_DAYS`, `CHECKIN_AUDIT_MASK_IP`, `CHECKIN_AUDIT_STORE_USER_AGENT` | 365, `false`, `true` | Audit log and GDPR |
| `CHECKIN_AUDIT_LOG_CHANNEL` | — | Also write every audit entry, as a line of JSON, to this log channel: `audit` (daily files), `syslog`, `stderr`… for a log collector |
| `CHECKIN_UNVERIFIED_RETENTION_DAYS`, `CHECKIN_BLOCK_RETENTION_DAYS` | 0 (kept), 30 | Days before an account that never confirmed its address is deleted; days an ended lock is remembered |
| `CHECKIN_REMEMBER_DAYS`, `CHECKIN_SESSION_MAX_HOURS`, `CHECKIN_ADMIN_CONFIRM_MINUTES` | 30, 12, 30 | How long "remember me" lasts; the longest life of a session (0: idle time only); when the administration asks for the password again (0: never) |
| `CHECKIN_TRUSTED_PROXIES`, `CHECKIN_TRUSTED_HOSTS` | — | The addresses of the reverse proxy in front (comma separated, CIDR, `*`); other host names to answer at besides `APP_URL` and the domain of Branding |
| `CHECKIN_SECURITY_HEADERS`, `CHECKIN_CSP`, `CHECKIN_HSTS_MAX_AGE` | `true`, `true`, 31536000 | The security headers and the Content-Security-Policy of every response |
| `CHECKIN_CSP_SAFE` | `true` | Livewire's build of Alpine that evaluates nothing from text, so the policy has no `unsafe-eval`. `false` only for templates of your own that need the other build |
| `CHECKIN_REQUIRE_PKCE`, `CHECKIN_ACCESS_TOKEN_MINUTES`, `CHECKIN_REFRESH_TOKEN_DAYS` | `false`, 60, 14 | PKCE for every application (OAuth 2.1); token lifetimes |
| `CHECKIN_SECURITY_CONTACT` | — | Where to report a weakness: published at `/.well-known/security.txt` |

The name, the logo and the icon, the colours, the typeface, the picture of the sign-in page, the domain and the allowed e-mail domains are not in `.env`: administrators choose them in **Administration → Branding**. Scopes live in `App\Providers\AppServiceProvider::configurePassport()`; Fortify features in `config/fortify.php`.

---

## Production

1. Serve the app over HTTPS at its own host (say `https://checkin.example.com`), `APP_URL=https://checkin.example.com`, `APP_ENV=production`, `APP_DEBUG=false`. Behind a reverse proxy or a load balancer: `CHECKIN_TRUSTED_PROXIES`.
2. `php artisan passport:keys` once; back the keys up (they sign every ID token; losing them logs everybody out, leaking them lets anyone forge identities).
3. `php artisan migrate --force`, then `php artisan checkin:admin you@ap.it` and add a passkey immediately.
4. `php artisan checkin:client …` for each application; paste the lines it prints in the `.env` of the application.
5. Add the cron entry for the scheduler (`passport:purge`, `model:prune` for the audit log and the updater run from it); configure the mailer; keep `storage/` out of git and out of the web root.
6. Hardening: rate limits (`login`, `two-factor`, `passkeys`, `oauth-token`) are in the providers, brute-force locks in `CHECKIN_LOCK_*`; keep `CHECKIN_REQUIRE_SECOND_FACTOR=admins` (or `everyone`). The security headers, the cookie rules and the host check are on by default.
7. `php artisan checkin:security-check` as the last step of every deploy: it reads the configuration as an auditor would and fails on anything critical.

Details and a checklist: [docs/deployment.md](docs/deployment.md).

---

## Testing

```bash
composer test     # pint --test, phpstan, pest
```

The Pest suite covers the Fortify flows (starter kit), the full authorization code flow (PKCE, nonce, ID token verification against the JWKS, `at_hash`, UserInfo), consent approve/deny, access control (open/assigned/suspended/disabled/unconfirmed), RP-initiated logout, the launcher, every administration page (people and applications CRUD, filters, secrets, roles, audit log, security, overview, branding, updates), the second factors (app, passkey, codes by email), brute-force locks, the security emails and *not me* reports, the audit log and its chain (an entry changed, removed or forged is found), sessions (suspension, sign-out everywhere, lifetimes), the security headers and the host check (the policy has no `unsafe-eval`, and every template is read for what it would refuse), branding — logo, icon, pictures, the change of domain —, the allowed e-mail domains of the installation and of each application, personal data export and erasure, and the Artisan commands. Keys are generated in memory per test process.

---

## Documentation

- [docs/architecture.md](docs/architecture.md) — components, decisions, how a sign-in travels
- [docs/oidc.md](docs/oidc.md) — endpoint and claim reference, token formats, errors
- [docs/social-login.md](docs/social-login.md) — optional sign-in with Google, GitHub and Microsoft: setup, rules, whether to enable it
- [docs/integration.md](docs/integration.md) — the products of the family, other Laravel apps and Filament panels, any OIDC client
- [docs/examples.md](docs/examples.md) — ready to copy: Boogle, Studio, IndieStats, Newsletter, Johnny, Hackly, Hub, a Laravel application, a Filament panel, Grafana
- [docs/administration.md](docs/administration.md) — day-to-day: people, applications, roles, audit log, security
- [docs/deployment.md](docs/deployment.md) — going live
- [docs/security.md](docs/security.md) — the controls in place: sign-in, sessions, the browser, single sign-on, the audit log, personal data, and the known limits
- [docs/branding.md](docs/branding.md) — name, logo and icon, colours, typeface, the sign-in page, moving to another domain, and the e-mail domains that may have an account
- [docs/compliance.md](docs/compliance.md) — GDPR, NIS2, SOC 2 and ISO/IEC 27001: the controls, the evidence, and what stays with you
- [SECURITY.md](SECURITY.md) — reporting a weakness
- [tools/docs-site/README.md](tools/docs-site/README.md) — how [checkin.web.ap.it](https://checkin.web.ap.it/) is built from this README and `docs/`

---

## License

MIT © [Andrea Pollastri](https://andreapollastri.net)

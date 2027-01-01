# Changelog

All notable changes to Checkin. Versions follow the release tags; the updater installs them on the stable channel.

## 1.2.1 — 2027-01-01

A security update of one package, and a version number that tells the truth.

### Security

- **`spomky-labs/cbor-php` 3.5.2**: it reads what a passkey sends at sign-in, and the version before had a known vulnerability (the advisory is public).

### Fixed

- **The version of 1.2.0 said 1.1.0**: the file `VERSION` had stayed behind. It now says the release you have.

### PHP 8.6

- Checkin runs on PHP 8.6, the one the documentation now suggests. 8.4.1 or newer still works, so an update never stops on the PHP you have. The tests run on 8.4 and 8.6.

## 1.2.0 — 2026-12-29

Your sign-in page, with your name and your logo on it, your e-mail domains at the door — and a security pass over everything behind it.

### Upgrading

- **Everyone signs in once more**: the session cookie has a new name and sessions are encrypted where they are stored.
- **Checkin answers only at the host of `APP_URL`.** If the installation is also reached by another name (`www.`, an internal one a monitor asks for), add it to `CHECKIN_TRUSTED_HOSTS`. Behind a reverse proxy or a load balancer, list its addresses in `CHECKIN_TRUSTED_PROXIES`.
- **People whose e-mail is not confirmed sign in to no application** until they confirm it. Tick *E-mail verified* on their page when you vouch for the address.
- **PKCE is S256 only**: an application that sends `code_challenge_method=plain`, or a challenge with no method, is refused.
- The administration asks for the password again after half an hour (`CHECKIN_ADMIN_CONFIRM_MINUTES`).
- **Templates of your own** with Alpine expressions longer than a property, a call or a comparison need `CHECKIN_CSP_SAFE=false`, or their code moved to `resources/js/app.js`: the Content-Security-Policy no longer allows `unsafe-eval`.
- Details: [Deployment](https://checkin.web.ap.it/docs/deployment/).

### Security

- **Livewire 4.4.14**: the releases from 4.3.2 to 4.4.13 allow remote code execution through paginated components ([GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p), critical). The administration paginates.
- **A suspended account could still sign in to Checkin, and its sessions and tokens stayed valid.** It is now refused at every door — password, passkey, Google, GitHub or Microsoft, the second step — and a suspension signs the account out everywhere at once: browsers, "remember me", and the access and refresh tokens of every application.
- **An e-mail address nobody confirmed was handed to the applications.** Somebody could change the address of their account to another person's — or register with it, where registration is open — and sign in to an application that recognises people by their e-mail. An unconfirmed address now gets no authorization code, no refreshed token and no answer from UserInfo.
- **Changing the e-mail address takes the password**, tells the old address and sends the confirmation link to the new one: a session left open is no longer enough to take an account.
- **Changing the password did not close the other sessions**, though the page said so: the check that ends them was not installed. It is, on every page; a password chosen by an administrator or from *Forgot your password?* also revokes the tokens of every application.
- **A page of the administration left open kept working** for somebody demoted or suspended in the meantime. Every action asks for the role again.
- **The role could be mass-assigned.** No form did it, but the model allowed it: it is now given only by an administrator or by `checkin:admin`.
- **Security headers on every response**: frames refused (the consent screen could be laid under another site's buttons), a Content-Security-Policy with a nonce and **neither `unsafe-inline` nor `unsafe-eval` for scripts**, HSTS, `nosniff`, a referrer that stays home, and pages that browsers do not keep. Livewire runs the build of Alpine that evaluates nothing from text, and what the pages do in the browser moved from the templates to `resources/js/app.js`.
- **Requests for a host that is not the installation's are refused**: a forged `Host` header could end up in the link of a password email.
- **Sessions**: the cookie is host-only (`__Host-`) and always `Secure`; sessions are encrypted where they are stored, end after `CHECKIN_SESSION_MAX_HOURS` (12) however busy, and "remember me" lasts `CHECKIN_REMEMBER_DAYS` (30) instead of four hundred.
- **The administration asks for the password or a passkey again** when it was last confirmed more than half an hour ago.
- **PKCE `plain` is refused** — the library accepted it, and assumed it when no method was given — and `CHECKIN_REQUIRE_PKCE` asks a code challenge of every application. The answer to the application names the issuer (`iss`, RFC 9207).
- **Redirect URIs must be HTTPS**, one exact address: no wildcard, no fragment, no credentials; `http` only for `localhost`, `127.0.0.1` and `*.test`.
- **"Forgot your password?" answers the same** for an address with an account and one without, and the forms that send email accept a few requests a minute per address.
- **The CSV of the audit log** writes as text any cell a spreadsheet would run as a formula: a browser's name and a typed address are chosen by whoever tried to sign in.
- **The code by email** is no longer in the subject of the message.
- UserInfo refuses a person suspended or taken off the application, even with a token that has not expired.
- The other administrators are told of a new administrator; the last one cannot delete their own account.

### Added

- **[Branding](https://checkin.web.ap.it/docs/branding/)** — *Administration → Branding*: the name, the colours (one is enough: the shades of both themes are derived and checked for contrast), the typeface (eleven, all served by your installation, or the one of the device), the picture and the words of the sign-in page, the links to your privacy notice and terms.
- **Your logo and your icon**: a logo in place of the padlock on every page — a wordmark also takes the place of the name —, a second one for the dark theme, and the icon of the browser tab. JPEG, PNG or WebP by content (no SVG, no ICO), drawn again before they are stored, transparency kept, and served by your installation.
- **[Allowed e-mail domains](https://checkin.web.ap.it/docs/branding/#allowed-e-mail-domains)**, for the installation and for each application (`example.com`, `*.example.com`). For the installation: an address outside the list cannot be registered, invited or chosen, and an account that has one cannot sign in by any door; saving a list says who it leaves outside, signs them out everywhere, tells the other administrators and never locks one of them out. For an application: on top of *Everyone* or *Assigned people only*, at the authorize endpoint, on refresh, at UserInfo and on the launcher. From the server: `php artisan checkin:email-domains`, `checkin:client --domain=`.
- **The domain**, from the same page or `php artisan checkin:domain`: the address in every link, the issuer the applications trust and the name passkeys are bound to. It changes only after Checkin has seen itself answer there over HTTPS; every administrator is told; `--reset` goes back.
- **A tamper-evident audit log**: every entry carries a keyed digest and is chained to the one before. `php artisan checkin:audit` checks it — every night, with an email to the administrators when an entry was changed, added or removed — and `CHECKIN_AUDIT_LOG_CHANNEL` hands each entry to a log collector as it is written.
- **`php artisan checkin:security-check`**, and the same list on *Administration → Security*: the configuration read as an auditor would, with what to change — in sight when something has to be fixed, behind *Show notes* when nothing has. Exit code 1 on anything critical, for a deploy script.
- **Download my data** (*Settings → Profile*): everything the installation holds about a person, as a file, without the secrets (GDPR art. 15 and 20).
- **Reset second factors** on a person's page, for somebody who lost their phone or their key: logged, signed out everywhere, told to the person.
- **Retention**: locks and blocks that ended are forgotten after 30 days, expired password links every night, and accounts that never confirmed their address after `CHECKIN_UNVERIFIED_RETENTION_DAYS` when set.
- In the audit log: branding and domain changes, updates asked for and their settings, password and e-mail changes, data exports, accounts deleted by their owner, sign-outs everywhere, second factors reset, password links sent.
- `/.well-known/security.txt` with `CHECKIN_SECURITY_CONTACT`; [SECURITY.md](SECURITY.md) to report a weakness in Checkin.
- **[Compliance](https://checkin.web.ap.it/docs/compliance/)**: the controls and the evidence an auditor asks of an identity system — GDPR, NIS2, SOC 2, ISO/IEC 27001 — and what stays with the organisation.
- Dependencies are checked against known advisories at every push, and Dependabot follows the PHP and JavaScript packages too.

### Changed

- **[Hub](https://checkin.web.ap.it/docs/examples/#hub) has single sign-on of its own**, with the preset for Checkin, like the other products of the family: its example is the command and the lines of `.env`, without the client package. The seeder registers it for local development.
- What was the example of Hub with the client package is now in [A Laravel application](https://checkin.web.ap.it/docs/examples/#a-laravel-application): Inertia and React, the roles, and the pages that ask for the password again.
- The examples install the client package by its version: `andreapollastri/checkin-client` 1.0 is on Packagist, and `dev-main` is no longer needed.

## 1.1.0 — 2026-12-28

Your products, connected: an example for each one, and the lines to paste printed by Checkin.

### Security

- **Refresh tokens follow the access of the person.** An application could renew its tokens for up to 14 days after the person was suspended, taken off its list, or the application restricted to others. The renewal is now refused with `invalid_grant`.
- **Dependencies updated**: 88 known advisories in the PHP packages, one critical and 30 high, some in the library that verifies passkeys, and 10 in the packages that build the interface. None is left.

### Added

- [Examples](https://checkin.web.ap.it/docs/examples/): Boogle, Studio, IndieStats, Newsletter, Johnny, Hackly, Hub, a Laravel application, a Filament panel and Grafana, each with the command, the lines of `.env` and the roles, and what to look at when a sign-in fails.
- `checkin:client`, the page of an application and the local seeder print the whole block for the `.env` of a product, `SSO_OIDC_SLUG=checkin` and the role claim included, beside the one for the client package.

### Fixed

- The lines Checkin printed for a product left `SSO_OIDC_SLUG` out: the product then used another callback, and Checkin refused the sign-in.
- The roles of Newsletter (`Administrator`, `Manager`, `Editor`, `Analyst`, with the capital letter) and Johnny (`admin`, `user`) in the seeder and in the docs: the ones written before were not recognised.
- `service_documentation` in the discovery document leads to the reference of the endpoints, not to a page that is not there.

### Changed

- **PHP 8.4.1 or newer.** `composer.json` said 8.3, but the locked packages already asked for 8.4.1: an installation on 8.3 stopped halfway. To build the interface, Node 20.19+ or 22.12+.
- The interface is built with plain Vite 8.

## 1.0.0 — 2026-12-05

The first release: one account for every application, a self-hosted identity portal with OpenID Connect behind it.

### Sign-in

- **Email and password, passkeys and security keys** (Touch ID, Face ID, iCloud Keychain, YubiKey…) with or without the password, password reset, email verification and password confirmation before sensitive changes.
- **Second factor** after the password: the authenticator app (QR code, recovery codes), a passkey or security key of the same account, or a code by email. Required of administrators by default.
- **Google, GitHub and Microsoft** (optional, per provider): sign in with a connected external account instead of the password; they never create accounts, and the second factor is still asked.
- **Brute force**: per-minute rate limits, plus locks per account and per address that double at every new lock; *Administration → Security* lists and lifts them.
- **Notifications**: emails for sign-ins from new devices and for locked accounts, with a *This was not me* link that signs the account out everywhere and sends a new-password link; alerts to the administrators.
- **The sign-in page of the family**: the form on one side and, from 1024px, a dark panel in Checkin's pink with the motto *One account. Every app.* It fits the window at any size — a 13" laptop included — and keeps still when the system asks for reduced motion.

### Single sign-on

- **OpenID Connect provider** on Laravel Passport: Authorization Code with PKCE, discovery, RS256 ID tokens with `nonce`, `at_hash` and the real `amr`, `acr` and `auth_time` of the sign-in, JWKS, UserInfo and RP-initiated logout.
- **Roles per application**: default roles and each person's roles, sent in the `roles` claim (scope `roles`) for the application to map onto its own — Boogle, Studio, Hackly, IndieStats, Newsletter and Johnny read it.
- **Access control**: each application is open to everyone or restricted to the people assigned; people can be suspended; trusted first-party applications skip the consent screen.
- **Launcher** at `/dashboard`: the applications a person may open, one click each, and a nudge to add a second factor.

### Administration

- **People** (roles, invitations, second factors, suspension, assignments), **applications** (credentials, redirect URIs, access, roles, launch addresses), **security**, an **overview** and **updates**, in the same sidebar.
- **Audit log**: every sign-in, failure, lock, second-factor change, token issued, access denied, and every change an administrator made; filters and CSV export. GDPR: retention, shortened addresses, pseudonymised deleted accounts.
- **Updates** from the GitHub releases (stable) or `main` (beta), nightly or on demand, with a database backup and rollback — the same updater as Boogle, Hackly and IndieStats.

### Docs

- [checkin.web.ap.it](https://checkin.web.ap.it/): what Checkin does, with real screenshots and the family of products in the footer; the README covers setup, registering an application, roles, the endpoints, updates and production.

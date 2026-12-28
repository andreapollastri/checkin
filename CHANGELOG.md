# Changelog

All notable changes to Checkin. Versions follow the release tags; the updater installs them on the stable channel.

## Unreleased

### Changed

- **[Hub](https://checkin.web.ap.it/docs/examples/#hub) has single sign-on of its own**, with the preset for Checkin, like the other products of the family: its example is the command and the lines of `.env`, without the client package. The seeder registers it for local development.
- What was the example of Hub with the client package is now in [A Laravel application](https://checkin.web.ap.it/docs/examples/#a-laravel-application): Inertia and React, the roles, and the pages that ask for the password again.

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
